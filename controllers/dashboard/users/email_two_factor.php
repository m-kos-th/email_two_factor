<?php
defined('C5_EXECUTE') or die('Access Denied.');

/**
 * Dashboard > Users > Email Two-Factor (OTP)
 * Settings, and per-user selection of who must use an OTP at login
 */
class DashboardUsersEmailTwoFactorController extends DashboardBaseController {

	public $helpers = array('form');

	protected $denied = false;

	public function on_start() {
		parent::on_start();
		// only the Super Admin (user #1 / superuser) may manage these settings
		$u = new User();
		$this->denied = !($u->isLoggedIn() && $u->isSuperUser());
		$this->set('denied', $this->denied);
		Loader::model('user_list');
	}

	public function view($status = null) {
		if ($this->denied) {
			return; // the view only shows a notice
		}
		switch ($status) {
			case 'settings_saved':
				$this->set('message', t('Settings saved.'));
				break;
			case 'users_saved':
				$this->set('message', t('User selection saved.'));
				break;
			case 'test_sent':
				$this->set('message', t('A test email has been sent to your address (check your inbox and spam folder).'));
				break;
		}

		$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
		$only = (isset($_GET['only']) && $_GET['only'] == '1') ? 1 : 0;

		$ul = new UserList();
		$ul->sortBy('uName', 'asc');
		$ul->setItemsPerPage(25);
		if ($q !== '') {
			$ul->filterByKeywords($q);
		}
		if ($only) {
			$ids = EmailTwoFactor::getEnabledUserIDs();
			if (count($ids) > 0) {
				$ul->filter(false, 'u.uID in (' . implode(',', array_map('intval', $ids)) . ')');
			} else {
				$ul->filter(false, '1 = 0');
			}
		}
		$users = $ul->getPage();

		$extra = array();
		if ($q !== '') {
			$extra['q'] = $q;
		}
		if ($only) {
			$extra['only'] = 1;
		}

		$this->set('ul', $ul);
		$this->set('users', $users);
		$this->set('pagingVars', $extra);
		$this->set('q', $q);
		$this->set('only', $only);
		$this->set('enabledIDs', EmailTwoFactor::getEnabledUserIDs());
		$this->set('settings', array(
			'enabled'        => intval(EmailTwoFactor::setting('enabled')),
			'code_length'    => intval(EmailTwoFactor::setting('code_length')),
			'expire_minutes' => intval(EmailTwoFactor::setting('expire_minutes')),
			'max_attempts'   => intval(EmailTwoFactor::setting('max_attempts')),
			'resend_seconds' => intval(EmailTwoFactor::setting('resend_seconds')),
			'notify_on_lock' => intval(EmailTwoFactor::setting('notify_on_lock')),
			'count_ip_ban'   => intval(EmailTwoFactor::setting('count_ip_ban'))
		));
		$this->set('coreIpBanEnabled', intval(Config::get('IP_BAN_LOCK_IP_ENABLE')) == 1);
		$this->set('globallyDisabledByConstant', defined('EMAIL_TWO_FACTOR_DISABLED') && EMAIL_TWO_FACTOR_DISABLED);
		$this->set('emailsDisabled', defined('ENABLE_EMAILS') && !ENABLE_EMAILS);
		$u = new User();
		$this->set('currentUID', $u->getUserID());
	}

	public function save_settings() {
		if ($this->denied) {
			$this->view();
			return;
		}
		if (!$this->isPost()) {
			$this->redirect('/dashboard/users/email_two_factor');
		}
		if (!$this->token->validate('etf_save_settings')) {
			$this->error->add($this->token->getErrorMessage());
			$this->view();
			return;
		}
		$pkg = EmailTwoFactor::getPackage();
		$clamp = function ($v, $min, $max) {
			return max($min, min($max, intval($v)));
		};

		$pkg->saveConfig('enabled', $this->post('enabled') ? 1 : 0);
		$pkg->saveConfig('code_length', $clamp($this->post('code_length'), 4, 8));
		$pkg->saveConfig('expire_minutes', $clamp($this->post('expire_minutes'), 1, 60));
		$pkg->saveConfig('max_attempts', $clamp($this->post('max_attempts'), 1, 10));
		$pkg->saveConfig('resend_seconds', $clamp($this->post('resend_seconds'), 10, 600));
		$pkg->saveConfig('notify_on_lock', $this->post('notify_on_lock') ? 1 : 0);
		$pkg->saveConfig('count_ip_ban', $this->post('count_ip_ban') ? 1 : 0);

		$me = new User();
		EmailTwoFactor::log('settings_saved', $me->getUserID());

		$this->redirect('/dashboard/users/email_two_factor', 'settings_saved');
	}

	public function save_users() {
		if ($this->denied) {
			$this->view();
			return;
		}
		if (!$this->isPost()) {
			$this->redirect('/dashboard/users/email_two_factor');
		}
		if (!$this->token->validate('etf_save_users')) {
			$this->error->add($this->token->getErrorMessage());
			$this->view();
			return;
		}
		$shown = $this->post('shown');
		$enabled = $this->post('enabled');
		$shown = is_array($shown) ? array_map('intval', $shown) : array();
		$enabled = is_array($enabled) ? array_map('intval', $enabled) : array();

		$me = new User();
		$myID = intval($me->getUserID());

		foreach ($shown as $uID) {
			$on = in_array($uID, $enabled);
			EmailTwoFactor::setUserEnabled($uID, $on, $myID);
			if ($on && $uID === $myID) {
				// An admin enabled 2FA for themselves: the current session counts as verified (the OTP is asked at the next login)
				EmailTwoFactor::markVerified($myID);
			}
		}
		$this->redirect('/dashboard/users/email_two_factor', 'users_saved');
	}

	public function send_test() {
		if ($this->denied) {
			$this->view();
			return;
		}
		if (!$this->isPost()) {
			$this->redirect('/dashboard/users/email_two_factor');
		}
		if (!$this->token->validate('etf_send_test')) {
			$this->error->add($this->token->getErrorMessage());
			$this->view();
			return;
		}
		$u = new User();
		$ui = UserInfo::getByID($u->getUserID());
		if (defined('ENABLE_EMAILS') && !ENABLE_EMAILS) {
			$this->error->add(t('ENABLE_EMAILS is turned off, so emails cannot be sent.'));
			$this->view();
			return;
		}
		if (is_object($ui)) {
			EmailTwoFactor::sendMail($ui, '123456', max(1, intval(EmailTwoFactor::setting('expire_minutes'))), true);
		}
		$this->redirect('/dashboard/users/email_two_factor', 'test_sent');
	}
}
