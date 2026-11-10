<?php
defined('C5_EXECUTE') or die('Access Denied.');

/**
 * OTP entry page shown after login (single page: /two_factor_verify)
 */
class TwoFactorVerifyController extends Controller {

	public $helpers = array('form');
	protected $error;
	protected $supportsPageCache = false;

	public function on_start() {
		$this->error = Loader::helper('validation/error');

		if (!EmailTwoFactor::getPending()) {
			// no login is waiting for an OTP
			if (User::isLoggedIn()) {
				$this->redirect('/');
			}
			$this->redirect('/login');
		}

		// an IP that was banned (by this package or by failed logins) cannot keep trying codes
		if (EmailTwoFactor::isIpBanned()) {
			EmailTwoFactor::markBanned();
		}

		header('Cache-Control: no-store, no-cache, must-revalidate');
		header('Pragma: no-cache');
	}

	public function view() {
		// view variables are set in on_before_render()
	}

	public function on_before_render() {
		$p = EmailTwoFactor::getPending();
		if (!$p) {
			$this->redirect('/login');
		}
		$html = Loader::helper('html');
		$this->addHeaderItem($html->css('two_factor_verify.css', 'email_two_factor'));
		$this->addFooterItem($html->javascript('two_factor_verify.js', 'email_two_factor'));
		$this->set('maskedEmail', EmailTwoFactor::maskedEmail($p['uID']));
		$this->set('codeLength', max(4, min(8, intval(EmailTwoFactor::setting('code_length')))));
		$this->set('expireMinutes', max(1, intval(EmailTwoFactor::setting('expire_minutes'))));
		$this->set('attemptsLeft', EmailTwoFactor::attemptsLeft());
		$this->set('resendWait', EmailTwoFactor::resendWait());
		$this->set('locked', !empty($p['locked']));
		$this->set('lockedMessage', !empty($p['banned'])
			? Loader::helper('validation/ip')->getErrorMessage()
			: t('Too many incorrect attempts. Please sign in again.'));
		$this->set('sendFailed', !empty($p['sendFailed']));
		$this->set('emailsDisabled', defined('ENABLE_EMAILS') && !ENABLE_EMAILS);
		$this->set('token', Loader::helper('validation/token'));

		if (!empty($_SESSION['etf_flash'])) {
			$this->set('message', $_SESSION['etf_flash']);
			unset($_SESSION['etf_flash']);
		}
		if ($this->error->has()) {
			$this->set('error', $this->error);
		}
	}

	/** POST: verify the code */
	public function verify() {
		if (!$this->isPost()) {
			$this->redirect('/two_factor_verify');
		}
		$token = Loader::helper('validation/token');
		if (!$token->validate('etf_verify')) {
			$this->error->add($token->getErrorMessage());
			return;
		}

		$result = EmailTwoFactor::checkCode($this->post('otp'));
		switch ($result) {
			case 'ok':
				$url = EmailTwoFactor::completeLogin();
				if ($url) {
					header('Location: ' . $url);
					exit;
				}
				$this->redirect('/login');
				break;
			case 'expired':
				$this->error->add(t('This code has expired. Please click "Resend code".'));
				break;
			case 'locked':
			case 'banned':
				// no error added here: the view shows its own "locked" notice
				break;
			case 'none':
				$this->redirect('/login');
				break;
			default:
				$this->error->add(t('Incorrect code (%s attempts left).', EmailTwoFactor::attemptsLeft()));
				break;
		}
	}

	/** POST: request a new code */
	public function resend() {
		if (!$this->isPost()) {
			$this->redirect('/two_factor_verify');
		}
		$token = Loader::helper('validation/token');
		if (!$token->validate('etf_resend')) {
			$this->error->add($token->getErrorMessage());
			return;
		}
		$wait = EmailTwoFactor::resendWait();
		if ($wait > 0) {
			$this->error->add(t('Please wait %s more seconds before requesting a new code.', $wait));
			return;
		}
		if (EmailTwoFactor::sendCode()) {
			$_SESSION['etf_flash'] = t('A new code has been sent to your email.');
		} else {
			$p = EmailTwoFactor::getPending();
			if ($p && !empty($p['locked'])) {
				return; // the view shows its own "locked" notice
			}
			$this->error->add(t('Unable to send a new code right now. Please try again later.'));
			return;
		}
		$this->redirect('/two_factor_verify');
	}

	/** POST: cancel and go back to the login page */
	public function cancel() {
		$p = EmailTwoFactor::getPending();
		if ($p) {
			EmailTwoFactor::log('challenge_cancelled', $p['uID']);
		}
		EmailTwoFactor::clearPending();
		$this->redirect('/login');
	}
}
