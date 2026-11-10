<?php
defined('C5_EXECUTE') or die('Access Denied.');

/**
 * Email Two-Factor (OTP) - core logic
 *
 * Flow overview:
 *  1) The user logs in through the normal form -> core fires the on_user_login event
 *  2) onUserLogin(): if 2FA is enabled for the user -> strip the authenticated session, keep a
 *     "pending OTP" state, email the code and redirect to /two_factor_verify
 *  3) The verify page checks the code and only then performs the real login (User::loginByUserID)
 *  4) gate(): on every page, a user who needs 2FA but has not passed it (e.g. logged in through the
 *     Remember me cookie) is forced into the same flow
 *
 * Note: written for PHP 5.3+ (no PHP 7 syntax or functions).
 */
class EmailTwoFactor {

	const PKG_HANDLE  = 'email_two_factor';
	const SESSION_KEY = 'etf';
	const VERIFIED_KEY = 'etf_verified';
	const PENDING_TTL = 1800; // max lifetime of the "pending OTP" state (seconds)

	protected static $pkg = null;
	protected static $userCache = array();

	/* ---------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------- */

	public static function getPackage() {
		if (self::$pkg === null) {
			self::$pkg = Package::getByHandle(self::PKG_HANDLE);
		}
		return self::$pkg;
	}

	public static function defaults() {
		return array(
			'enabled'        => 1,
			'code_length'    => 6,
			'expire_minutes' => 10,
			'max_attempts'   => 5,
			'resend_seconds' => 60,
			'notify_on_lock' => 1,
			'count_ip_ban'   => 1
		);
	}

	public static function setting($key) {
		$defaults = self::defaults();
		$pkg = self::getPackage();
		$val = is_object($pkg) ? $pkg->config($key) : null;
		if ($val === null || $val === false || $val === '') {
			return isset($defaults[$key]) ? $defaults[$key] : null;
		}
		// out-of-range numeric values (e.g. a stray 0) fall back to the default
		$ranges = self::ranges();
		if (isset($ranges[$key]) && isset($defaults[$key])) {
			$n = intval($val);
			if ($n < $ranges[$key][0] || $n > $ranges[$key][1]) {
				return $defaults[$key];
			}
			return $n;
		}
		return $val;
	}

	public static function ranges() {
		return array(
			'code_length'    => array(4, 8),
			'expire_minutes' => array(1, 60),
			'max_attempts'   => array(1, 10),
			'resend_seconds' => array(10, 600)
		);
	}

	/** Emergency switch: add define('EMAIL_TWO_FACTOR_DISABLED', true); to config/site.php */
	public static function isGloballyEnabled() {
		if (defined('EMAIL_TWO_FACTOR_DISABLED') && EMAIL_TWO_FACTOR_DISABLED) {
			return false;
		}
		return (bool) self::setting('enabled');
	}

	public static function isEnabledForUser($uID) {
		$uID = intval($uID);
		if ($uID < 1) {
			return false;
		}
		if (!isset(self::$userCache[$uID])) {
			$db = Loader::db();
			$r = $db->GetOne('select uID from EmailTwoFactorUsers where uID = ?', array($uID));
			self::$userCache[$uID] = ($r > 0);
		}
		return self::$userCache[$uID];
	}

	public static function isRequiredFor($uID) {
		return self::isGloballyEnabled() && self::isEnabledForUser($uID);
	}

	public static function setUserEnabled($uID, $enabled, $byUID = 0) {
		$uID = intval($uID);
		if ($uID < 1) {
			return;
		}
		$db = Loader::db();
		$was = self::isEnabledForUser($uID);
		if ($enabled) {
			if (!$was) {
				$db->Execute('insert into EmailTwoFactorUsers (uID, dateEnabled, enabledBy) values (?, ?, ?)', array($uID, time(), intval($byUID)));
				self::log('user_enabled', $uID, 'by uID=' . intval($byUID));
			}
		} else {
			$db->Execute('delete from EmailTwoFactorUsers where uID = ?', array($uID));
			if ($was) {
				self::log('user_disabled', $uID, 'by uID=' . intval($byUID));
			}
		}
		unset(self::$userCache[$uID]);
	}

	public static function getEnabledUserIDs() {
		$db = Loader::db();
		$ids = $db->GetCol('select uID from EmailTwoFactorUsers');
		return is_array($ids) ? $ids : array();
	}

	/* ---------------------------------------------------------------
	 * Event handlers
	 * ------------------------------------------------------------- */

	/**
	 * on_user_login: fired by LoginController::finishLogin() after the password was accepted
	 */
	public static function onUserLogin($loginController = null) {
		if (!User::isLoggedIn()) {
			return;
		}
		$uID = intval($_SESSION['uID']);
		if (!self::isRequiredFor($uID)) {
			return;
		}
		if (self::isVerified($uID)) {
			return;
		}

		$remember = (isset($_POST['uMaintainLogin']) && $_POST['uMaintainLogin']) ? 1 : 0;
		$rcID = isset($_POST['rcID']) ? (string) $_POST['rcID'] : '';

		// finishLogin() has already set the Remember me cookie before this event -> revoke it for now
		// (it is set again after the OTP is verified if the user ticked Remember me)
		self::revokeForeverCookieJustSet($uID);

		self::startChallenge($uID, $remember, $rcID, 'login form');

		$url = self::verifyUrl();
		if (isset($_REQUEST['format']) && $_REQUEST['format'] == 'JSON') {
			$json = Loader::helper('json');
			echo $json->encode(array(
				'success' => 1,
				'twoFactor' => 1,
				'msg' => t('Please enter the OTP that was sent to your email.'),
				'redirectURL' => $url
			));
			die;
		}
		header('Location: ' . $url);
		exit;
	}

	/**
	 * on_start (fired on every page render): catches users who were logged in by another route
	 * (e.g. the Remember me cookie) without passing the OTP
	 */
	public static function gate($view = null) {
		if (!User::isLoggedIn()) {
			return;
		}
		$uID = intval($_SESSION['uID']);
		if (!self::isRequiredFor($uID) || self::isVerified($uID)) {
			return;
		}
		self::revokeAllForeverCookies($uID);
		self::startChallenge($uID, 0, '', 'gate (login without OTP, e.g. Remember me cookie)');
		header('Location: ' . self::verifyUrl());
		exit;
	}

	/* ---------------------------------------------------------------
	 * Challenge (pending OTP state)
	 * ------------------------------------------------------------- */

	public static function verifyUrl() {
		return BASE_URL . View::url('/two_factor_verify');
	}

	/** Marks this session as verified (used when an admin enables 2FA for their own account in the Dashboard) */
	public static function markVerified($uID) {
		$_SESSION[self::VERIFIED_KEY] = intval($uID);
	}

	public static function isVerified($uID) {
		return isset($_SESSION[self::VERIFIED_KEY]) && intval($_SESSION[self::VERIFIED_KEY]) === intval($uID);
	}

	/** Removes the login state from the session without destroying it (so the pending OTP state survives) */
	protected static function stripLoginSession() {
		$keys = array(
			'uID', 'uName', 'superUser', 'uBlockTypesSet', 'uGroups', 'uTimezone',
			'uDefaultLanguage', 'uLastOnline', 'uOnlineCheck', 'accessEntities',
			'accessEntitiesUpdated', 'dashboardMenus', 'ccmQuickNavRecentPages',
			self::VERIFIED_KEY
		);
		foreach ($keys as $k) {
			unset($_SESSION[$k]);
		}
	}

	public static function startChallenge($uID, $remember = 0, $rcID = '', $source = '') {
		self::stripLoginSession();
		self::log('challenge_started', $uID, $source !== '' ? 'via ' . $source : '');
		$_SESSION[self::SESSION_KEY] = array(
			'uID'         => intval($uID),
			'remember'    => $remember ? 1 : 0,
			'rcID'        => $rcID,
			'created'     => time(),
			'codeHash'    => '',
			'salt'        => '',
			'codeExpires' => 0,
			'attempts'    => 0,
			'lastSent'    => 0,
			'sentCount'   => 0,
			'locked'      => 0,
			'sendFailed'  => 0
		);
		self::sendCode(true);
	}

	/** Returns the pending-OTP state array, or false if there is none / it has expired */
	public static function getPending() {
		if (empty($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
			return false;
		}
		$p = $_SESSION[self::SESSION_KEY];
		if (empty($p['uID']) || (time() - intval($p['created'])) > self::PENDING_TTL) {
			self::clearPending();
			return false;
		}
		return $p;
	}

	public static function clearPending() {
		unset($_SESSION[self::SESSION_KEY]);
	}

	public static function maskedEmail($uID) {
		$ui = UserInfo::getByID($uID);
		if (!is_object($ui)) {
			return '';
		}
		$email = $ui->getUserEmail();
		$at = strpos($email, '@');
		if ($at === false) {
			return $email;
		}
		$name = substr($email, 0, $at);
		$domain = substr($email, $at);
		$keep = (strlen($name) > 2) ? 2 : 1;
		return substr($name, 0, $keep) . str_repeat('*', max(2, strlen($name) - $keep)) . $domain;
	}

	/** Seconds left before a new code may be requested */
	public static function resendWait() {
		$p = self::getPending();
		if (!$p) {
			return 0;
		}
		$wait = intval(self::setting('resend_seconds')) - (time() - intval($p['lastSent']));
		return ($wait > 0) ? $wait : 0;
	}

	/**
	 * Generates a new code and emails it
	 * @param bool $force true = skip the cooldown check (used when a challenge starts)
	 * @return bool whether the email was handed off
	 */
	public static function sendCode($force = false) {
		$p = self::getPending();
		if (!$p) {
			return false;
		}
		if (!$force && ($p['locked'] || self::resendWait() > 0)) {
			return false; // locked after too many wrong attempts; the user must log in again
		}
		if (!$force && intval($p['sentCount']) >= 10) {
			return false; // cap the number of resends per login
		}

		$ui = UserInfo::getByID($p['uID']);
		if (!is_object($ui) || !$ui->isActive()) {
			self::clearPending();
			return false;
		}
		if (defined('ENABLE_EMAILS') && !ENABLE_EMAILS) {
			$_SESSION[self::SESSION_KEY]['sendFailed'] = 1;
			self::log('code_send_failed', $p['uID'], 'ENABLE_EMAILS is off');
			return false;
		}

		$length = max(4, min(8, intval(self::setting('code_length'))));
		$code = self::generateCode($length);
		$salt = self::randomToken();
		$expireMinutes = max(1, intval(self::setting('expire_minutes')));

		$_SESSION[self::SESSION_KEY]['salt'] = $salt;
		$_SESSION[self::SESSION_KEY]['codeHash'] = self::hashCode($code, $salt, $p['uID']);
		$_SESSION[self::SESSION_KEY]['codeExpires'] = time() + ($expireMinutes * 60);
		$_SESSION[self::SESSION_KEY]['attempts'] = 0;
		$_SESSION[self::SESSION_KEY]['lastSent'] = time();
		$_SESSION[self::SESSION_KEY]['sentCount'] = intval($p['sentCount']) + 1;
		$_SESSION[self::SESSION_KEY]['locked'] = 0;
		$_SESSION[self::SESSION_KEY]['sendFailed'] = 0;

		$sent = self::sendMail($ui, $code, $expireMinutes);
		self::log($sent ? (intval($p['sentCount']) > 0 ? 'code_resent' : 'code_sent') : 'code_send_failed', $p['uID'], 'expires in ' . $expireMinutes . ' min');
		return $sent;
	}

	/** Sends the OTP email (also used by the test-email button in the Dashboard) */
	public static function sendMail($ui, $code, $expireMinutes, $isTest = false) {
		try {
			$mh = Loader::helper('mail');
			$uName = $ui->getUserName();
			$mh->addParameter('uName', $uName);
			$mh->addParameter('code', $code);
			$mh->addParameter('expireMinutes', $expireMinutes);
			$mh->addParameter('ip', isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '-');
			$mh->addParameter('isTest', $isTest ? 1 : 0);
			$mh->addParameter('siteName', defined('SITE') ? SITE : 'Website');
			$mh->to($ui->getUserEmail());
			$mh->load('email_two_factor_code', self::PKG_HANDLE);
			$mh->sendMail();
			return true;
		} catch (Exception $e) {
			self::log('mail_exception', $ui->getUserID(), $e->getMessage()); // never log the code itself
			if (!empty($_SESSION[self::SESSION_KEY])) {
				$_SESSION[self::SESSION_KEY]['sendFailed'] = 1;
			}
			return false;
		}
	}

	/**
	 * Checks the code the user entered
	 * @return string ok | invalid | expired | locked | none
	 */
	public static function checkCode($input) {
		$p = self::getPending();
		if (!$p) {
			return 'none';
		}
		if ($p['locked'] || empty($p['codeHash'])) {
			return $p['locked'] ? 'locked' : 'expired';
		}
		if (time() > intval($p['codeExpires'])) {
			self::log('code_expired', $p['uID']);
			return 'expired';
		}

		$input = preg_replace('/[^0-9]/', '', (string) $input);
		$_SESSION[self::SESSION_KEY]['attempts'] = intval($p['attempts']) + 1;

		$expected = $p['codeHash'];
		$given = self::hashCode($input, $p['salt'], $p['uID']);
		if ($input !== '' && self::safeEquals($expected, $given)) {
			return 'ok';
		}

		// wrong code
		$attempts = $_SESSION[self::SESSION_KEY]['attempts'];
		$max = intval(self::setting('max_attempts'));
		self::log('code_incorrect', $p['uID'], 'attempt ' . $attempts . '/' . $max);

		$result = 'invalid';
		if ($attempts >= $max) {
			$_SESSION[self::SESSION_KEY]['locked'] = 1;
			$_SESSION[self::SESSION_KEY]['codeHash'] = ''; // destroy the old code
			self::log('code_locked', $p['uID'], 'too many wrong codes');
			if (self::setting('notify_on_lock')) {
				self::sendLockedAlert($p['uID'], $attempts);
			}
			$result = 'locked';
		}

		// feed the failure into the site-wide IP ban (Dashboard > System & Settings > Permissions & Access > Banned IP Addresses)
		if (self::setting('count_ip_ban') && self::registerIpFailure()) {
			self::markBanned();
			return 'banned';
		}
		return $result;
	}

	/* ---------------------------------------------------------------
	 * IP ban, lock alert, audit log
	 * ------------------------------------------------------------- */

	/** Counts a failed code as a failed login for this IP. Returns true if the IP is now banned. */
	protected static function registerIpFailure() {
		$ip = Loader::helper('validation/ip');
		$ip->logSignupRequest();
		if ($ip->signupRequestThreshholdReached()) {
			$ip->createIPBan();
			self::log('ip_banned', 0, 'IP ban threshold reached');
		}
		return !$ip->check();
	}

	public static function isIpBanned() {
		return !Loader::helper('validation/ip')->check();
	}

	/** Puts a pending login into the "locked because the IP is banned" state */
	public static function markBanned() {
		if (!empty($_SESSION[self::SESSION_KEY]) && is_array($_SESSION[self::SESSION_KEY])) {
			$_SESSION[self::SESSION_KEY]['locked'] = 1;
			$_SESSION[self::SESSION_KEY]['banned'] = 1;
			$_SESSION[self::SESSION_KEY]['codeHash'] = '';
		}
	}

	/** Emails the account owner that the OTP step was locked after too many wrong codes */
	protected static function sendLockedAlert($uID, $attempts) {
		$ui = UserInfo::getByID($uID);
		if (!is_object($ui)) {
			return;
		}
		try {
			$mh = Loader::helper('mail');
			$mh->addParameter('uName', $ui->getUserName());
			$mh->addParameter('attempts', intval($attempts));
			$mh->addParameter('ip', self::requestIP());
			$mh->addParameter('userAgent', isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 200) : '-');
			$mh->addParameter('time', date('Y-m-d H:i:s T'));
			$mh->addParameter('siteName', defined('SITE') ? SITE : 'Website');
			$mh->to($ui->getUserEmail());
			$mh->load('email_two_factor_locked', self::PKG_HANDLE);
			$mh->sendMail();
			self::log('lock_alert_sent', $uID);
		} catch (Exception $e) {
			self::log('lock_alert_failed', $uID, $e->getMessage());
		}
	}

	protected static function requestIP() {
		return Loader::helper('validation/ip')->getRequestIP();
	}

	/**
	 * Audit log entry (Dashboard > Reports > Logs, type "Email Two Factor").
	 * Never pass the OTP itself here.
	 */
	public static function log($event, $uID = 0, $detail = '') {
		try {
			$user = '';
			if ($uID) {
				$ui = UserInfo::getByID($uID);
				if (is_object($ui)) {
					$user = $ui->getUserName();
				}
			}
			$line = $event . ' | uID=' . intval($uID) . ' user=' . $user . ' ip=' . self::requestIP();
			if ($detail !== '') {
				$line .= ' | ' . $detail;
			}
			$line = str_replace(array("\r", "\n"), ' ', $line);
			$l = new Log(self::PKG_HANDLE, false, false);
			$l->write($line);
		} catch (Exception $e) {
			// logging must never break the login flow
		}
	}

	public static function attemptsLeft() {
		$p = self::getPending();
		if (!$p) {
			return 0;
		}
		return max(0, intval(self::setting('max_attempts')) - intval($p['attempts']));
	}

	/**
	 * After a correct code: performs the real login and returns the URL to redirect to
	 * @return string|false
	 */
	public static function completeLogin() {
		$p = self::getPending();
		if (!$p) {
			return false;
		}
		$uID = intval($p['uID']);
		$ui = UserInfo::getByID($uID);
		if (!is_object($ui) || !$ui->isActive()) {
			self::clearPending();
			return false;
		}

		self::clearPending();
		User::loginByUserID($uID); // regenerates the session and sets the login session vars
		self::log('login_completed', $uID);
		$_SESSION[self::VERIFIED_KEY] = $uID;

		$u = new User();
		if ($p['remember']) {
			$u->setUserForeverCookie();
		}
		if ($u->config('NEWSFLOW_LAST_VIEWED') == 'FIRSTRUN') {
			$u->saveConfig('NEWSFLOW_LAST_VIEWED', 0);
		}

		return self::redirectTarget($p['rcID']);
	}

	/** Post-login redirect logic, mirroring core's LoginController::finishLogin() */
	protected static function redirectTarget($rcID) {
		$nh = Loader::helper('validation/numbers');
		if ($nh->integer($rcID) && intval($rcID) > 0) {
			$rc = Page::getByID($rcID);
			if (is_object($rc) && !$rc->isError()) {
				return Loader::helper('navigation')->getLinkToCollection($rc, true);
			}
		} elseif (strlen($rcID)) {
			$path = '/' . trim($rcID, '/');
			$c = Page::getByPath($path);
			if (is_object($c) && !$c->isError()) {
				return BASE_URL . DIR_REL . '/' . DISPATCHER_FILENAME . $path;
			}
		}

		$dash = Page::getByPath('/dashboard', 'RECENT');
		$dbp = new Permissions($dash);
		if ($dbp->canRead() && intval(Config::get('LOGIN_ADMIN_TO_DASHBOARD'))) {
			return BASE_URL . View::url('/dashboard');
		}

		$mode = Config::get('LOGIN_REDIRECT');
		$cid = intval(Config::get('LOGIN_REDIRECT_CID'));
		if ($mode == 'PROFILE' && defined('ENABLE_USER_PROFILES') && ENABLE_USER_PROFILES) {
			return BASE_URL . View::url('/profile/', $_SESSION['uID']);
		}
		if ($mode == 'CUSTOM' && $cid > 0) {
			$t = Page::getByID($cid);
			if (intval($t->cID) > 0) {
				return BASE_URL . View::url($t->getCollectionPath());
			}
		}
		return BASE_URL . DIR_REL . '/';
	}

	/* ---------------------------------------------------------------
	 * Remember-me cookie
	 * ------------------------------------------------------------- */

	protected static function expireForeverCookie() {
		setcookie('ccmUserHash', '', 315532800, DIR_REL . '/',
			(defined('SESSION_COOKIE_PARAM_DOMAIN') ? SESSION_COOKIE_PARAM_DOMAIN : ''),
			(defined('SESSION_COOKIE_PARAM_SECURE') ? SESSION_COOKIE_PARAM_SECURE : false),
			(defined('SESSION_COOKIE_PARAM_HTTPONLY') ? SESSION_COOKIE_PARAM_HTTPONLY : false));
		unset($_COOKIE['ccmUserHash']);
	}

	/** Removes the Remember me cookie that was just set in this request (reads the hash from the pending headers) */
	protected static function revokeForeverCookieJustSet($uID) {
		$db = Loader::db();
		$hash = false;
		if (function_exists('headers_list')) {
			foreach (headers_list() as $h) {
				if (preg_match('/^Set-Cookie:\s*ccmUserHash=([^;]+)/i', $h, $m) && $m[1] !== '' && $m[1] !== 'deleted') {
					$hash = urldecode($m[1]);
				}
			}
		}
		if ($hash) {
			$db->Execute('delete from UserValidationHashes where uID = ? and uHash = ? and type = ?', array($uID, $hash, UVTYPE_LOGIN_FOREVER));
		}
		self::expireForeverCookie();
	}

	/** 2FA users cannot skip the OTP via Remember me -> delete the cookie and the token this browser holds */
	protected static function revokeAllForeverCookies($uID) {
		if (!empty($_COOKIE['ccmUserHash'])) {
			$db = Loader::db();
			$db->Execute('delete from UserValidationHashes where uID = ? and uHash = ? and type = ?', array($uID, $_COOKIE['ccmUserHash'], UVTYPE_LOGIN_FOREVER));
		}
		self::expireForeverCookie();
	}

	/* ---------------------------------------------------------------
	 * Crypto helpers (PHP 5.3+ compatible)
	 * ------------------------------------------------------------- */

	protected static function randomBytes($n) {
		if (function_exists('openssl_random_pseudo_bytes')) {
			$strong = false;
			$b = openssl_random_pseudo_bytes($n, $strong);
			if ($b !== false && strlen($b) === $n && $strong) {
				return $b;
			}
		}
		if (function_exists('mcrypt_create_iv') && defined('MCRYPT_DEV_URANDOM')) {
			$b = @mcrypt_create_iv($n, MCRYPT_DEV_URANDOM);
			if ($b !== false && strlen($b) === $n) {
				return $b;
			}
		}
		$b = '';
		for ($i = 0; $i < $n; $i++) {
			$b .= chr(mt_rand(0, 255));
		}
		return $b;
	}

	protected static function randomToken() {
		return bin2hex(self::randomBytes(16));
	}

	protected static function generateCode($length) {
		$code = '';
		while (strlen($code) < $length) {
			$bytes = self::randomBytes(1);
			$n = ord($bytes);
			if ($n < 250) { // rejection sampling to avoid modulo bias
				$code .= ($n % 10);
			}
		}
		return $code;
	}

	protected static function hashCode($code, $salt, $uID) {
		return hash_hmac('sha256', (string) $code, $salt . '|' . intval($uID));
	}

	protected static function safeEquals($a, $b) {
		if (function_exists('hash_equals')) {
			return hash_equals($a, $b);
		}
		if (strlen($a) !== strlen($b)) {
			return false;
		}
		$r = 0;
		for ($i = 0; $i < strlen($a); $i++) {
			$r |= ord($a[$i]) ^ ord($b[$i]);
		}
		return $r === 0;
	}
}
