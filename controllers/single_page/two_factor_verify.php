<?php

namespace Concrete\Package\EmailTwoFactor\Controller\SinglePage;

defined('C5_EXECUTE') or die('Access Denied.');

// load only if present: this file is also autoloaded by the core while uninstalling the package
foreach (array('Compat.php', 'EmailTwoFactor.php') as $etfFile) {
    if (is_file(__DIR__ . '/../../src/Concrete/Service/' . $etfFile)) {
        require_once __DIR__ . '/../../src/Concrete/Service/' . $etfFile;
    }
}

use Concrete\Core\Page\Controller\PageController;
use Concrete\Core\User\User;
use Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor;

/**
 * OTP entry page shown after login (single page: /two_factor_verify) - Concrete CMS 8.x / 9.x
 */
class TwoFactorVerify extends PageController
{
    /** @var EmailTwoFactor */
    protected $service;

    /** @var string[] */
    protected $errors = array();

    /** @var \Concrete\Core\Validation\CSRF\Token */
    protected $csrf;

    protected $supportsPageCache = false;

    public function on_start()
    {
        $this->service = $this->app->make(EmailTwoFactor::class);
        $this->csrf = $this->app->make('helper/validation/token');

        if (!$this->service->getPending()) {
            // no login is waiting for an OTP
            $u = $this->app->make(User::class);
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

        $base = DIR_REL . '/packages/' . EmailTwoFactor::PKG_HANDLE;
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

        // No $this->render(): the core renders single_pages/two_factor_verify.php itself (works on 8.x and 9.x).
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
        if (!$this->isPost() || !$this->csrf->validate('etf_cancel')) {
            $this->redirect('/two_factor_verify');
        }
        $p = $this->service->getPending();
        if ($p) {
            $this->service->log('challenge_cancelled', $p['uID']);
        }
        $this->service->clearPending();
        $this->redirect('/login');
    }
}
