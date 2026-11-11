<?php

namespace Concrete\Package\EmailTwoFactor\Controller\SinglePage;

defined('C5_EXECUTE') or die('Access Denied.');

// 5.7.x uses its own service class (PHP 5.3-compatible); 8.x uses EmailTwoFactor
$etfServiceFile = dirname(__FILE__) . '/../../src/Concrete/Service/'
    . (version_compare(APP_VERSION, '8.0.0', '<') ? 'EmailTwoFactor57.php' : 'EmailTwoFactor.php');
// load only if present: this file is also autoloaded by the core while uninstalling the package
if (is_file($etfServiceFile)) {
    require_once $etfServiceFile;
}

use Concrete\Core\Page\Controller\PageController;
use Concrete\Core\User\User;

/**
 * OTP entry page shown after login (single page: /two_factor_verify) - concrete5 5.7.x and Concrete CMS 8.x
 */
class TwoFactorVerify extends PageController
{
    /** @var \Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor|\Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor57 */
    protected $service;

    /** @var string[] */
    protected $errors = array();

    /** @var \Concrete\Core\Validation\CSRF\Token */
    protected $csrf;

    protected $supportsPageCache = false;

    /** The service of the running core (5.7.x: EmailTwoFactor57, 8.x: EmailTwoFactor) */
    protected function createService()
    {
        if (version_compare(APP_VERSION, '8.0.0', '<')) {
            return \Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor57::getInstance();
        }

        return $this->app->make('Concrete\\Package\\EmailTwoFactor\\Service\\EmailTwoFactor');
    }

    public function on_start()
    {
        $this->service = $this->createService();
        $this->csrf = $this->app->make('helper/validation/token');

        if (!$this->service->getPending()) {
            // no login is waiting for an OTP
            $u = $this->app->make('Concrete\\Core\\User\\User');
            $this->redirect($u->isRegistered() ? '/' : '/login');
        }

        // an IP that was banned (by this package or by failed logins) cannot keep trying codes
        if ($this->service->isIpBanned()) {
            $this->service->markBanned();
        }

        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');
        }
    }

    public function view()
    {
        $p = $this->service->getPending();
        if (!$p) {
            $this->redirect('/login');
        }

        $base = DIR_REL . '/packages/email_two_factor';
        $this->addHeaderItem('<link rel="stylesheet" type="text/css" href="' . $base . '/css/two_factor_verify.css">');
        $this->addFooterItem('<script type="text/javascript" src="' . $base . '/js/two_factor_verify.js"></script>');

        $s = $this->service;
        $this->set('maskedEmail', $s->maskedEmail($p['uID']));
        $this->set('codeLength', max(4, min(8, (int) $s->setting('code_length'))));
        $this->set('expireMinutes', max(1, (int) $s->setting('expire_minutes')));
        $this->set('attemptsLeft', $s->attemptsLeft());
        $this->set('resendWait', $s->resendWait());
        $this->set('locked', !empty($p['locked']));
        $this->set('lockedMessage', !empty($p['banned'])
            ? $s->ipBanMessage()
            : t('Too many incorrect attempts. Please sign in again.'));
        $this->set('sendFailed', !empty($p['sendFailed']));
        $this->set('emailsDisabled', !$s->emailsEnabled());
        $this->set('token', $this->csrf);
        $this->set('message', $s->pullFlash());
        $this->set('errors', $this->errors);

        // the 8.x view lives in its own file (the 5.6 one shares the same name with the 5.6 helpers)
        $this->render('/two_factor_verify_c8', 'email_two_factor');
    }

    /** POST: verify the code */
    public function verify()
    {
        if (!$this->isPost()) {
            $this->redirect('/two_factor_verify');
        }
        if (!$this->csrf->validate('etf_verify')) {
            $this->errors[] = $this->csrf->getErrorMessage();

            return $this->view();
        }

        $result = $this->service->checkCode($this->post('otp'));
        switch ($result) {
            case 'ok':
                $url = $this->service->completeLogin();
                if ($url) {
                    $this->app->make('Concrete\Core\Http\ResponseFactoryInterface')->redirect($url, 302)->send();
                    exit;
                }
                $this->redirect('/login');
                break;
            case 'expired':
                $this->errors[] = t('This code has expired. Please click "Resend code".');
                break;
            case 'locked':
            case 'banned':
                // no error added here: the view shows its own "locked" notice
                break;
            case 'none':
                $this->redirect('/login');
                break;
            default:
                $this->errors[] = t('Incorrect code (%s attempts left).', $this->service->attemptsLeft());
                break;
        }

        return $this->view();
    }

    /** POST: request a new code */
    public function resend()
    {
        if (!$this->isPost()) {
            $this->redirect('/two_factor_verify');
        }
        if (!$this->csrf->validate('etf_resend')) {
            $this->errors[] = $this->csrf->getErrorMessage();

            return $this->view();
        }
        $wait = $this->service->resendWait();
        if ($wait > 0) {
            $this->errors[] = t('Please wait %s more seconds before requesting a new code.', $wait);

            return $this->view();
        }
        if ($this->service->sendCode()) {
            $this->service->setFlash(t('A new code has been sent to your email.'));
        } else {
            $p = $this->service->getPending();
            if (!($p && !empty($p['locked']))) { // when locked the view shows its own notice
                $this->errors[] = t('Unable to send a new code right now. Please try again later.');
            }

            return $this->view();
        }
        $this->redirect('/two_factor_verify');
    }

    /** POST: cancel and go back to the login page */
    public function cancel()
    {
        $p = $this->service->getPending();
        if ($p) {
            $this->service->log('challenge_cancelled', $p['uID']);
        }
        $this->service->clearPending();
        $this->redirect('/login');
    }
}
