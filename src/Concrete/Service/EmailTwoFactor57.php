<?php

namespace Concrete\Package\EmailTwoFactor\Service;

defined('C5_EXECUTE') or die('Access Denied.');

use Concrete\Core\Application\Application;
use Concrete\Core\Authentication\AuthenticationType;
use Concrete\Core\Config\Repository\Liaison;
use Concrete\Core\Http\Request;
use Concrete\Core\Logging\Logger;
use Concrete\Core\Support\Facade\Application as ApplicationFacade;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfo;
use Exception;
use Page;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Email Two-Factor (OTP) - core logic for concrete5 5.7.x (verified against 5.7.5.13)
 *
 * Same flow and the same public methods as the 8.x service (EmailTwoFactor.php), adapted to the 5.7 core:
 *  - no ResponseFactory, LoggerFactory, PostLoginLocation or SessionValidator::hasActiveSession()
 *  - IP ban uses the 'ip' service (IPService) instead of 'failed_login'
 *  - the post-login redirect is delegated to the core Login controller (chooseRedirect)
 *
 * Written for PHP 5.3+ (concrete5 5.7 itself runs on PHP 5.3.3+): no ::class, finally, random_bytes(),
 * hash_equals() or short array syntax.
 *
 * Flow overview:
 *  1) The user passes the normal login form -> core fires the on_user_login event
 *  2) onUserLogin(): if 2FA is enabled for the user -> clear the authenticated session, keep a
 *     "pending OTP" state, email the code and redirect to /two_factor_verify
 *  3) The verify page checks the code and only then performs the real login (User::loginByUserID)
 *  4) gate(): on every rendered page, a user who needs 2FA but has not passed it (e.g. logged in through
 *     the "Remember me" cookie) is forced into the same flow
 */
class EmailTwoFactor57
{
    const PKG_HANDLE = 'email_two_factor';
    const SESSION_KEY = 'etf';
    const VERIFIED_KEY = 'etf_verified';
    const FLASH_KEY = 'etf_flash';
    const LOG_CHANNEL = 'email_two_factor';
    const PENDING_TTL = 1800; // max lifetime of the "pending OTP" state (seconds)

    /** @var Application */
    protected $app;

    /** @var array */
    protected $userCache = array();

    /** @var bool true while completeLogin() performs the real login (prevents the login event from starting a new challenge) */
    protected static $completing = false;

    /** @var self|null */
    protected static $instance = null;

    /** @var Liaison|null */
    protected $config;

    /** @var Logger|null */
    protected $logger;

    public function __construct($app)
    {
        $this->app = $app;
    }

    /** Shared instance (the 5.7 container is not asked to auto-wire the constructor) */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self(ApplicationFacade::getFacadeApplication());
        }

        return self::$instance;
    }

    /* ---------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------- */

    public function defaults()
    {
        return array(
            'enabled' => 1,
            'code_length' => 6,
            'expire_minutes' => 10,
            'max_attempts' => 5,
            'resend_seconds' => 60,
            'notify_on_lock' => 1,
            'count_ip_ban' => 1,
        );
    }

    /** @return Liaison */
    public function getConfig()
    {
        if ($this->config === null) {
            $this->config = new Liaison($this->app->make('config/database'), self::PKG_HANDLE);
        }

        return $this->config;
    }

    public function setting($key)
    {
        $defaults = $this->defaults();
        $val = $this->rawSetting($key);
        if ($val === null || $val === false || $val === '') {
            return isset($defaults[$key]) ? $defaults[$key] : null;
        }
        // out-of-range numeric values (e.g. a stray 0) fall back to the default
        $ranges = array(
            'code_length' => array(4, 8),
            'expire_minutes' => array(1, 60),
            'max_attempts' => array(1, 10),
            'resend_seconds' => array(10, 600),
        );
        if (isset($ranges[$key]) && isset($defaults[$key])) {
            $n = (int) $val;
            if ($n < $ranges[$key][0] || $n > $ranges[$key][1]) {
                return $defaults[$key];
            }

            return $n;
        }

        return $val;
    }

    /**
     * Config keys must be 'group.item' (stored as email_two_factor::settings.item).
     * A bare key such as 'enabled' is parsed as a group with no item and is never persisted.
     */
    protected function configKey($key)
    {
        return 'settings.' . $key;
    }

    /** Stored value as is (null when never saved) */
    public function rawSetting($key)
    {
        return $this->getConfig()->get($this->configKey($key));
    }

    public function saveSetting($key, $value)
    {
        $this->getConfig()->save($this->configKey($key), $value);
    }

    /** Emergency switch: add define('EMAIL_TWO_FACTOR_DISABLED', true); to application/bootstrap/app.php or similar */
    public function isGloballyEnabled()
    {
        if (defined('EMAIL_TWO_FACTOR_DISABLED') && EMAIL_TWO_FACTOR_DISABLED) {
            return false;
        }

        return (bool) $this->setting('enabled');
    }

    public function isDisabledByConstant()
    {
        return defined('EMAIL_TWO_FACTOR_DISABLED') && EMAIL_TWO_FACTOR_DISABLED;
    }

    public function emailsEnabled()
    {
        return (bool) $this->app->make('config')->get('concrete.email.enabled');
    }

    public function isEnabledForUser($uID)
    {
        $uID = (int) $uID;
        if ($uID < 1) {
            return false;
        }
        if (!isset($this->userCache[$uID])) {
            $r = $this->db()->fetchColumn('select uID from EmailTwoFactorUsers where uID = ?', array($uID));
            $this->userCache[$uID] = ($r > 0);
        }

        return $this->userCache[$uID];
    }

    public function isRequiredFor($uID)
    {
        return $this->isGloballyEnabled() && $this->isEnabledForUser($uID);
    }

    public function setUserEnabled($uID, $enabled, $byUID = 0)
    {
        $uID = (int) $uID;
        if ($uID < 1) {
            return;
        }
        $db = $this->db();
        $was = $this->isEnabledForUser($uID);
        if ($enabled) {
            if (!$was) {
                $db->insert('EmailTwoFactorUsers', array('uID' => $uID, 'dateEnabled' => time(), 'enabledBy' => (int) $byUID));
                $this->log('user_enabled', $uID, 'by uID=' . (int) $byUID);
            }
        } else {
            $db->delete('EmailTwoFactorUsers', array('uID' => $uID));
            if ($was) {
                $this->log('user_disabled', $uID, 'by uID=' . (int) $byUID);
            }
        }
        unset($this->userCache[$uID]);
    }

    public function getEnabledUserIDs()
    {
        $ids = $this->db()->executeQuery('select uID from EmailTwoFactorUsers')->fetchAll(\PDO::FETCH_COLUMN);

        return is_array($ids) ? array_map('intval', $ids) : array();
    }

    /* ---------------------------------------------------------------
     * Event handlers
     * ------------------------------------------------------------- */

    /**
     * on_user_login: fired by the core Login controller after the credentials were accepted
     * (and after the "Remember me" cookie, if requested, was already set).
     *
     * @param \Concrete\Core\User\Event\User $event
     */
    public function onUserLogin($event)
    {
        $u = (is_object($event) && method_exists($event, 'getUserObject')) ? $event->getUserObject() : null;
        if (!is_object($u)) {
            return;
        }
        if (self::$completing) {
            return;
        }
        $uID = (int) $u->getUserID();
        try {
            if ($uID < 1 || !$this->isRequiredFor($uID) || $this->isVerified($uID)) {
                return;
            }
        } catch (Exception $e) {
            // e.g. the EmailTwoFactorUsers table is missing: do not break the login
            $this->log('login_check_failed', $uID, $e->getMessage());

            return;
        }

        $remember = Request::getInstance()->request->get('uMaintainLogin') ? 1 : 0;

        $this->startChallenge($uID, $remember, 'login form');
        $this->redirectToVerify();
    }

    /**
     * on_start (fired whenever a View is rendered): catches users who were logged in by another route
     * (e.g. the Remember me cookie) without passing the OTP.
     */
    public function gate()
    {
        // never start a session for anonymous visitors: 5.7 has no hasActiveSession(), so look for the session cookie
        $sessionName = $this->app->make('config')->get('concrete.session.name');
        if (!Request::getInstance()->cookies->has($sessionName)) {
            return;
        }
        if (self::$completing) {
            return;
        }
        $session = $this->session();
        $uID = (int) $session->get('uID');
        if ($uID < 1) {
            return;
        }
        try {
            if (!$this->isRequiredFor($uID) || $this->isVerified($uID)) {
                return;
            }
        } catch (Exception $e) {
            // e.g. the EmailTwoFactorUsers table is missing: do not break every page of a logged-in user
            $this->log('gate_check_failed', $uID, $e->getMessage());

            return;
        }
        $this->startChallenge($uID, 0, 'gate (login without OTP, e.g. Remember me cookie)');
        $this->redirectToVerify();
    }

    protected function redirectToVerify()
    {
        $response = new RedirectResponse($this->verifyUrl(), 302);
        $response->send();
        exit;
    }

    /* ---------------------------------------------------------------
     * Challenge (pending OTP state)
     * ------------------------------------------------------------- */

    public function verifyUrl()
    {
        return (string) $this->app->make('url/manager')->resolve(array('/two_factor_verify'));
    }

    /** Marks this session as verified (used when an admin enables 2FA for their own account in the Dashboard) */
    public function markVerified($uID)
    {
        $this->session()->set(self::VERIFIED_KEY, (int) $uID);
    }

    public function isVerified($uID)
    {
        return (int) $this->session()->get(self::VERIFIED_KEY) === (int) $uID && (int) $uID > 0;
    }

    public function startChallenge($uID, $remember = 0, $source = '')
    {
        $session = $this->session();
        // the post-login destination (5.7 keeps it in 'rUri' / 'rcID'); it is restored after a correct code
        $postLogin = array(
            'rUri' => $session->get('rUri'),
            'rcID' => $session->get('rcID'),
        );

        // Log the user out of the session (drops the session data, the "Remember me" cookie and its token)
        $user = new User();
        $user->logout(false);

        $this->log('challenge_started', $uID, $source !== '' ? 'via ' . $source : '');

        $session->remove(self::VERIFIED_KEY); // a new login must pass the OTP again
        $session->set(self::SESSION_KEY, array(
            'uID' => (int) $uID,
            'remember' => $remember ? 1 : 0,
            'postLogin' => $postLogin,
            'created' => time(),
            'codeHash' => '',
            'salt' => '',
            'codeExpires' => 0,
            'attempts' => 0,
            'lastSent' => 0,
            'sentCount' => 0,
            'locked' => 0,
            'sendFailed' => 0,
        ));
        $this->sendCode(true);
    }

    /** Returns the pending-OTP state array, or false if there is none / it has expired */
    public function getPending()
    {
        $p = $this->session()->get(self::SESSION_KEY);
        if (empty($p) || !is_array($p)) {
            return false;
        }
        if (empty($p['uID']) || (time() - (int) $p['created']) > self::PENDING_TTL) {
            $this->clearPending();

            return false;
        }

        return $p;
    }

    protected function updatePending(array $changes)
    {
        $p = $this->session()->get(self::SESSION_KEY);
        if (is_array($p)) {
            $this->session()->set(self::SESSION_KEY, array_merge($p, $changes));
        }
    }

    public function clearPending()
    {
        $this->session()->remove(self::SESSION_KEY);
    }

    public function setFlash($message)
    {
        $this->session()->set(self::FLASH_KEY, (string) $message);
    }

    public function pullFlash()
    {
        $session = $this->session();
        $m = $session->get(self::FLASH_KEY);
        $session->remove(self::FLASH_KEY);

        return $m;
    }

    public function maskedEmail($uID)
    {
        $ui = UserInfo::getByID($uID);
        if (!is_object($ui)) {
            return '';
        }
        $email = (string) $ui->getUserEmail();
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
    public function resendWait()
    {
        $p = $this->getPending();
        if (!$p) {
            return 0;
        }
        $wait = (int) $this->setting('resend_seconds') - (time() - (int) $p['lastSent']);

        return ($wait > 0) ? $wait : 0;
    }

    /**
     * Generates a new code and emails it
     *
     * @param bool $force true = skip the cooldown check (used when a challenge starts)
     *
     * @return bool whether the email was handed off
     */
    public function sendCode($force = false)
    {
        $p = $this->getPending();
        if (!$p) {
            return false;
        }
        if (!$force && ($p['locked'] || $this->resendWait() > 0)) {
            return false; // locked after too many wrong attempts; the user must log in again
        }
        if (!$force && (int) $p['sentCount'] >= 10) {
            return false; // cap the number of resends per login
        }

        $ui = UserInfo::getByID($p['uID']);
        if (!is_object($ui) || !$ui->isActive()) {
            $this->clearPending();

            return false;
        }
        if (!$this->emailsEnabled()) {
            $this->updatePending(array('sendFailed' => 1));
            $this->log('code_send_failed', $p['uID'], 'emails are disabled (concrete.email.enabled)');

            return false;
        }

        $length = max(4, min(8, (int) $this->setting('code_length')));
        try {
            $code = $this->generateCode($length);
            $salt = $this->randomToken();
        } catch (Exception $e) {
            // no secure random source: fail closed (never fall back to a weak generator)
            $this->updatePending(array('sendFailed' => 1));
            $this->log('code_send_failed', $p['uID'], 'no secure random source: ' . $e->getMessage());

            return false;
        }
        $expireMinutes = max(1, (int) $this->setting('expire_minutes'));

        $this->updatePending(array(
            'salt' => $salt,
            'codeHash' => $this->hashCode($code, $salt, $p['uID']),
            'codeExpires' => time() + ($expireMinutes * 60),
            'attempts' => 0,
            'lastSent' => time(),
            'sentCount' => (int) $p['sentCount'] + 1,
            'locked' => 0,
            'sendFailed' => 0,
        ));

        $sent = $this->sendMail($ui, $code, $expireMinutes);
        $this->log(
            $sent ? ((int) $p['sentCount'] > 0 ? 'code_resent' : 'code_sent') : 'code_send_failed',
            $p['uID'],
            'expires in ' . $expireMinutes . ' min'
        );

        return $sent;
    }

    public function siteName()
    {
        try {
            $name = $this->app->make('config')->get('concrete.site');
            if ($name !== '' && $name !== null && is_string($name)) {
                return $name;
            }
        } catch (Exception $e) {
            // fall through
        }

        return 'Website';
    }

    /** Sends the OTP email (also used by the test-email button in the Dashboard) */
    public function sendMail($ui, $code, $expireMinutes, $isTest = false)
    {
        try {
            $mh = $this->app->make('mail');
            $mh->addParameter('uName', $ui->getUserName());
            $mh->addParameter('code', $code);
            $mh->addParameter('expireMinutes', $expireMinutes);
            $mh->addParameter('ip', $this->requestIP());
            $mh->addParameter('isTest', $isTest ? 1 : 0);
            $mh->addParameter('siteName', $this->siteName());
            $mh->to($ui->getUserEmail());
            $mh->load('email_two_factor_code', self::PKG_HANDLE);
            $mh->sendMail();

            return true;
        } catch (Exception $e) {
            $this->log('mail_exception', $ui->getUserID(), $e->getMessage()); // never log the code itself
            if ($this->session()->has(self::SESSION_KEY)) {
                $this->updatePending(array('sendFailed' => 1));
            }

            return false;
        }
    }

    /**
     * Checks the code the user entered
     *
     * @return string ok | invalid | expired | locked | banned | none
     */
    public function checkCode($input)
    {
        $p = $this->getPending();
        if (!$p) {
            return 'none';
        }
        if ($p['locked'] || empty($p['codeHash'])) {
            return $p['locked'] ? 'locked' : 'expired';
        }
        if (time() > (int) $p['codeExpires']) {
            $this->log('code_expired', $p['uID']);

            return 'expired';
        }

        $input = preg_replace('/[^0-9]/', '', (string) $input);
        $attempts = (int) $p['attempts'] + 1;
        $this->updatePending(array('attempts' => $attempts));

        $given = $this->hashCode($input, $p['salt'], $p['uID']);
        if ($input !== '' && $this->safeEquals($p['codeHash'], $given)) {
            return 'ok';
        }

        // wrong code
        $max = (int) $this->setting('max_attempts');
        $this->log('code_incorrect', $p['uID'], 'attempt ' . $attempts . '/' . $max);

        $result = 'invalid';
        if ($attempts >= $max) {
            $this->updatePending(array('locked' => 1, 'codeHash' => '')); // destroy the old code
            $this->log('code_locked', $p['uID'], 'too many wrong codes');
            if ($this->setting('notify_on_lock')) {
                $this->sendLockedAlert($p['uID'], $attempts);
            }
            $result = 'locked';
        }

        // feed the failure into the site-wide IP ban (Dashboard > System & Settings > Permissions & Access > Banned IP Addresses)
        if ($this->setting('count_ip_ban') && $this->registerIpFailure()) {
            $this->markBanned();

            return 'banned';
        }

        return $result;
    }

    /* ---------------------------------------------------------------
     * IP ban, lock alert, audit log
     * ------------------------------------------------------------- */

    /** @return \Concrete\Core\Permission\IPService */
    public function failedLoginService()
    {
        return $this->app->make('ip');
    }

    public function isIpBanEnabled()
    {
        try {
            return (int) $this->app->make('config')->get('concrete.security.ban.ip.enabled') === 1;
        } catch (Exception $e) {
            return false;
        }
    }

    /** Counts a failed code as a failed login for this IP. Returns true if the IP is now banned. */
    protected function registerIpFailure()
    {
        $service = $this->failedLoginService();
        // the core service does nothing unless concrete.security.ban.ip.enabled is on
        $service->logSignupRequest();
        if ($service->signupRequestThreshholdReached()) {
            $service->createIPBan();
            $this->log('ip_banned', 0, 'IP ban threshold reached');
        }

        return (bool) $service->isBanned();
    }

    public function isIpBanned()
    {
        return (bool) $this->failedLoginService()->isBanned();
    }

    public function ipBanMessage()
    {
        return (string) $this->failedLoginService()->getErrorMessage();
    }

    /** Puts a pending login into the "locked because the IP is banned" state */
    public function markBanned()
    {
        $this->updatePending(array('locked' => 1, 'banned' => 1, 'codeHash' => ''));
    }

    /** Emails the account owner that the OTP step was locked after too many wrong codes */
    protected function sendLockedAlert($uID, $attempts)
    {
        $ui = UserInfo::getByID($uID);
        if (!is_object($ui)) {
            return;
        }
        try {
            $mh = $this->app->make('mail');
            $mh->addParameter('uName', $ui->getUserName());
            $mh->addParameter('attempts', (int) $attempts);
            $mh->addParameter('ip', $this->requestIP());
            $request = Request::getInstance();
            $mh->addParameter('userAgent', substr((string) $request->server->get('HTTP_USER_AGENT', '-'), 0, 200));
            $mh->addParameter('time', date('Y-m-d H:i:s T'));
            $mh->addParameter('siteName', $this->siteName());
            $mh->to($ui->getUserEmail());
            $mh->load('email_two_factor_locked', self::PKG_HANDLE);
            $mh->sendMail();
            $this->log('lock_alert_sent', $uID);
        } catch (Exception $e) {
            $this->log('lock_alert_failed', $uID, $e->getMessage());
        }
    }

    public function requestIP()
    {
        try {
            $ip = Request::getInstance()->getClientIp();

            return $ip ? (string) $ip : '-';
        } catch (Exception $e) {
            return '-';
        }
    }

    /**
     * Audit log entry (Dashboard > Reports > Logs, channel "email_two_factor").
     * Never pass the OTP itself here.
     */
    public function log($event, $uID = 0, $detail = '')
    {
        try {
            $user = '';
            if ($uID) {
                $ui = UserInfo::getByID($uID);
                if (is_object($ui)) {
                    $user = $ui->getUserName();
                }
            }
            $line = $event . ' | uID=' . (int) $uID . ' user=' . $user . ' ip=' . $this->requestIP();
            if ($detail !== '') {
                $line .= ' | ' . $detail;
            }
            $line = str_replace(array("\r", "\n"), ' ', $line);
            if ($this->logger === null) {
                $this->logger = new Logger(self::LOG_CHANNEL);
            }
            $this->logger->notice($line);
        } catch (Exception $e) {
            // logging must never break the login flow
        }
    }

    public function attemptsLeft()
    {
        $p = $this->getPending();
        if (!$p) {
            return 0;
        }

        return max(0, (int) $this->setting('max_attempts') - (int) $p['attempts']);
    }

    /**
     * After a correct code: performs the real login, then hands over to the core Login controller,
     * which applies the normal post-login redirect rules (original page, Dashboard, profile...).
     * On success this sends the redirect and ends the request, so it only returns when something failed.
     *
     * @return string|false
     */
    public function completeLogin()
    {
        $p = $this->getPending();
        if (!$p) {
            return false;
        }
        $uID = (int) $p['uID'];
        $ui = UserInfo::getByID($uID);
        if (!is_object($ui) || !$ui->isActive()) {
            $this->clearPending();

            return false;
        }

        $this->clearPending();
        self::$completing = true;
        try {
            $u = User::loginByUserID($uID); // sets the login session vars
        } catch (Exception $e) {
            self::$completing = false;
            throw $e;
        }
        self::$completing = false;
        if (!is_object($u)) {
            return false;
        }
        $this->log('login_completed', $uID);
        $session = $this->session();
        $session->set(self::VERIFIED_KEY, $uID);

        // restore the post-login destination that was saved before the session was cleared
        if (!empty($p['postLogin']) && is_array($p['postLogin'])) {
            foreach (array('rUri', 'rcID') as $k) {
                if (!empty($p['postLogin'][$k])) {
                    $session->set($k, $p['postLogin'][$k]);
                }
            }
        }

        $authType = AuthenticationType::getByHandle('concrete');
        if ($authType) {
            $u->setLastAuthType($authType);
            if (!empty($p['remember'])) {
                $u->setAuthTypeCookie('concrete');
            }
        }

        $this->redirectAfterLogin();

        return false;
    }

    /** Runs the core post-login redirect (same rules as a normal login) and ends the request */
    protected function redirectAfterLogin()
    {
        try {
            $login = new \Concrete\Controller\SinglePage\Login(Page::getByPath('/login'));
            if (method_exists($login, 'setApplication')) {
                $login->setApplication($this->app);
            }
            $login->chooseRedirect(); // sends the redirect and exits when the user is logged in
        } catch (Exception $e) {
            $this->log('redirect_failed', 0, $e->getMessage());
        }
        $response = new RedirectResponse((string) $this->app->make('url/manager')->resolve(array('/')), 302);
        $response->send();
        exit;
    }

    /* ---------------------------------------------------------------
     * Crypto helpers
     * ------------------------------------------------------------- */

    /** Cryptographically secure random bytes; throws when no secure source exists */
    protected function randomBytes($n)
    {
        if (function_exists('random_bytes')) {
            return random_bytes($n);
        }
        if (function_exists('openssl_random_pseudo_bytes')) {
            $strong = false;
            $bytes = openssl_random_pseudo_bytes($n, $strong);
            if ($bytes !== false && $strong && strlen($bytes) === $n) {
                return $bytes;
            }
        }
        if (function_exists('mcrypt_create_iv') && defined('MCRYPT_DEV_URANDOM')) {
            $bytes = @mcrypt_create_iv($n, MCRYPT_DEV_URANDOM);
            if ($bytes !== false && strlen($bytes) === $n) {
                return $bytes;
            }
        }

        throw new Exception('No secure random number generator is available (need random_bytes, openssl or mcrypt).');
    }

    protected function randomToken()
    {
        return bin2hex($this->randomBytes(16));
    }

    protected function generateCode($length)
    {
        $code = '';
        while (strlen($code) < $length) {
            $n = ord($this->randomBytes(1));
            if ($n < 250) { // rejection sampling to avoid modulo bias
                $code .= ($n % 10);
            }
        }

        return $code;
    }

    protected function hashCode($code, $salt, $uID)
    {
        return hash_hmac('sha256', (string) $code, $salt . '|' . (int) $uID);
    }

    /** Constant-time string comparison (hash_equals() needs PHP 5.6) */
    protected function safeEquals($a, $b)
    {
        if (function_exists('hash_equals')) {
            return hash_equals((string) $a, (string) $b);
        }
        $a = (string) $a;
        $b = (string) $b;
        if (strlen($a) !== strlen($b)) {
            return false;
        }
        $diff = 0;
        $len = strlen($a);
        for ($i = 0; $i < $len; $i++) {
            $diff |= ord($a[$i]) ^ ord($b[$i]);
        }

        return $diff === 0;
    }

    /* ---------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------- */

    /** @return \Symfony\Component\HttpFoundation\Session\Session */
    protected function session()
    {
        return $this->app->make('session');
    }

    /** @return \Concrete\Core\Database\Connection\Connection */
    protected function db()
    {
        return $this->app['database']->connection();
    }
}
