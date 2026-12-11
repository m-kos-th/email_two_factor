<?php

namespace Concrete\Package\EmailTwoFactor\Controller\SinglePage\Dashboard\Users;

defined('C5_EXECUTE') or die('Access Denied.');

// load only if present: this file is also autoloaded by the core while uninstalling the package
foreach (array('Compat.php', 'EmailTwoFactor.php') as $etfFile) {
    if (is_file(__DIR__ . '/../../../../src/Concrete/Service/' . $etfFile)) {
        require_once __DIR__ . '/../../../../src/Concrete/Service/' . $etfFile;
    }
}

use Concrete\Core\Page\Controller\DashboardPageController;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfo;
use Concrete\Core\User\UserList;
use Concrete\Package\EmailTwoFactor\Service\Compat;
use Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor as Service;

/**
 * Dashboard > Users > Email Two-Factor (OTP) - concrete5 / Concrete CMS 8.x
 * Settings, and per-user selection of who must use an OTP at login
 */
class EmailTwoFactor extends DashboardPageController
{
    /** @var Service */
    protected $service;

    /** @var bool true when the current user is not the Super Admin */
    protected $denied = false;

    public function on_start()
    {
        parent::on_start();
        // only the Super Admin (user #1 / superuser) may manage these settings
        $u = $this->app->make(User::class);
        $this->denied = !($u->isRegistered() && $u->isSuperUser());
        $this->set('denied', $this->denied);
        $this->service = $this->app->make(Service::class);

        // "not supported yet" notices (missing core APIs, or an error caught while running on this Concrete version)
        $this->set('compatProblems', Compat::problems());
        $this->set('compatRuntimeError', Compat::lastRuntimeError($this->app));
    }

    /** POST: hide the last "not supported yet" runtime notice */
    public function clear_runtime_error()
    {
        if (!$this->denied && $this->isPost() && $this->token->validate('etf_clear_runtime_error')) {
            Compat::clearRuntimeError($this->app);
        }

        return $this->redirect('/dashboard/users/email_two_factor');
    }

    public function view($status = null)
    {
        if ($this->denied) {
            return; // the view only shows a notice
        }
        $s = $this->service;
        switch ($status) {
            case 'settings_saved':
                $this->set('success', t('Settings saved.'));
                break;
            case 'users_saved':
                $this->set('success', t('User selection saved.'));
                break;
            case 'test_sent':
                $this->set('success', t('A test email has been sent to your address (check your inbox and spam folder).'));
                break;
        }

        $q = trim((string) $this->request->query->get('q', ''));
        $only = ($this->request->query->get('only') == '1') ? 1 : 0;
        $enabledIDs = $s->getEnabledUserIDs();

        $list = new UserList();
        $list->includeInactiveUsers();
        $list->includeUnvalidatedUsers();
        $list->sortByUserName();
        $list->setItemsPerPage(25);
        if ($q !== '') {
            $list->filterByKeywords($q);
        }
        if ($only) {
            $qb = $list->getQueryObject();
            if (count($enabledIDs) > 0) {
                $qb->andWhere($qb->expr()->in('u.uID', array_map('intval', $enabledIDs)));
            } else {
                $qb->andWhere('1 = 0');
            }
        }
        $pagination = $list->getPagination();

        $this->set('pagination', $pagination);
        $this->set('users', $pagination->getCurrentPageResults());
        $this->set('q', $q);
        $this->set('only', $only);
        $this->set('enabledIDs', $enabledIDs);
        $this->set('settings', array(
            'enabled' => (int) $s->setting('enabled'),
            'code_length' => (int) $s->setting('code_length'),
            'expire_minutes' => (int) $s->setting('expire_minutes'),
            'max_attempts' => (int) $s->setting('max_attempts'),
            'resend_seconds' => (int) $s->setting('resend_seconds'),
            'notify_on_lock' => (int) $s->setting('notify_on_lock'),
            'count_ip_ban' => (int) $s->setting('count_ip_ban'),
        ));
        $this->set('coreIpBanEnabled', $s->isIpBanEnabled());
        $this->set('globallyDisabledByConstant', $s->isDisabledByConstant());
        $this->set('emailsDisabled', !$s->emailsEnabled());
        $u = $this->app->make(User::class);
        $this->set('currentUID', (int) $u->getUserID());
        $this->set('form', $this->app->make('helper/form'));

        // No $this->render(): the core renders single_pages/dashboard/users/email_two_factor.php itself.
        // (Calling render() with a different file left the 9.x Dashboard theme without $innerContent = blank page.)
    }

    public function save_settings()
    {
        if ($this->denied) {
            return $this->view();
        }
        if (!$this->isPost()) {
            return $this->redirect('/dashboard/users/email_two_factor');
        }
        if (!$this->token->validate('etf_save_settings')) {
            $this->error->add($this->token->getErrorMessage());

            return $this->view();
        }
        $s = $this->service;
        $clamp = function ($v, $min, $max) {
            return max($min, min($max, (int) $v));
        };

        $s->saveSetting('enabled', $this->post('enabled') ? 1 : 0);
        $s->saveSetting('code_length', $clamp($this->post('code_length'), 4, 8));
        $s->saveSetting('expire_minutes', $clamp($this->post('expire_minutes'), 1, 60));
        $s->saveSetting('max_attempts', $clamp($this->post('max_attempts'), 1, 10));
        $s->saveSetting('resend_seconds', $clamp($this->post('resend_seconds'), 10, 600));
        $s->saveSetting('notify_on_lock', $this->post('notify_on_lock') ? 1 : 0);
        $s->saveSetting('count_ip_ban', $this->post('count_ip_ban') ? 1 : 0);

        $me = $this->app->make(User::class);
        $s->log('settings_saved', $me->getUserID());

        return $this->redirect('/dashboard/users/email_two_factor', 'settings_saved');
    }

    public function save_users()
    {
        if ($this->denied) {
            return $this->view();
        }
        if (!$this->isPost()) {
            return $this->redirect('/dashboard/users/email_two_factor');
        }
        if (!$this->token->validate('etf_save_users')) {
            $this->error->add($this->token->getErrorMessage());

            return $this->view();
        }
        $shown = $this->post('shown');
        $enabled = $this->post('enabled');
        $shown = is_array($shown) ? array_map('intval', $shown) : array();
        $enabled = is_array($enabled) ? array_map('intval', $enabled) : array();

        $me = $this->app->make(User::class);
        $myID = (int) $me->getUserID();

        foreach ($shown as $uID) {
            $on = in_array($uID, $enabled, true);
            $this->service->setUserEnabled($uID, $on, $myID);
            if ($on && $uID === $myID) {
                // An admin enabled 2FA for themselves: the current session counts as verified (the OTP is asked at the next login)
                $this->service->markVerified($myID);
            }
        }

        return $this->redirect('/dashboard/users/email_two_factor', 'users_saved');
    }

    public function send_test()
    {
        if ($this->denied) {
            return $this->view();
        }
        if (!$this->isPost()) {
            return $this->redirect('/dashboard/users/email_two_factor');
        }
        if (!$this->token->validate('etf_send_test')) {
            $this->error->add($this->token->getErrorMessage());

            return $this->view();
        }
        if (!$this->service->emailsEnabled()) {
            $this->error->add(t('Emails are turned off (concrete.email.enabled), so emails cannot be sent.'));

            return $this->view();
        }
        $u = $this->app->make(User::class);
        $ui = UserInfo::getByID($u->getUserID());
        if (is_object($ui)) {
            $ok = $this->service->sendMail($ui, '123456', max(1, (int) $this->service->setting('expire_minutes')), true);
            if (!$ok) {
                $this->error->add(t('The test email could not be sent. Check the mail settings and the logs.'));

                return $this->view();
            }
        }

        return $this->redirect('/dashboard/users/email_two_factor', 'test_sent');
    }
}
