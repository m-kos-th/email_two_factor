<?php

namespace Concrete\Package\EmailTwoFactor\Service;

defined('C5_EXECUTE') or die('Access Denied.');

use Concrete\Core\Application\Application;
use Concrete\Core\Config\Repository\Liaison;

/**
 * Version compatibility helpers for Concrete CMS 8.x and 9.x.
 *
 * Every core API that differs between versions goes through here, so a missing class, method or constant
 * (for example after upgrading Concrete) becomes a "not supported yet" notice instead of a fatal error.
 */
class Compat
{
    const PKG_HANDLE = 'email_two_factor';
    const RUNTIME_ERROR_KEY = 'runtime.last_error';

    /**
     * Features this package needs. A missing "critical" one blocks install and disables the OTP step;
     * a missing optional one only turns that feature off.
     *
     * @return array list of array('feature' => label, 'critical' => bool)
     */
    public static function problems()
    {
        $problems = array();
        $need = function ($ok, $feature, $critical) use (&$problems) {
            if (!$ok) {
                $problems[] = array('feature' => $feature, 'critical' => (bool) $critical);
            }
        };

        $need(class_exists('Concrete\Core\User\User'), 'Concrete\Core\User\User', true);
        $need(class_exists('Concrete\Core\User\UserInfo'), 'Concrete\Core\User\UserInfo', true);
        $need(class_exists('Concrete\Core\Session\SessionValidator'), 'Concrete\Core\Session\SessionValidator', true);
        $need(class_exists('Concrete\Core\Config\Repository\Liaison'), 'Concrete\Core\Config\Repository\Liaison', true);
        $need(self::canLoginByUserID(), 'User login by ID (User::loginByUserID / LoginService)', true);
        $need(class_exists('Concrete\Core\User\PostLoginLocation'), 'Concrete\Core\User\PostLoginLocation', false);
        $need(class_exists('Concrete\Core\Page\Theme\ThemeRouteCollection'), 'Concrete\Core\Page\Theme\ThemeRouteCollection (OTP page theme)', false);
        $need(class_exists('Concrete\Core\Logging\LoggerFactory'), 'Concrete\Core\Logging\LoggerFactory (audit log)', false);
        $need(class_exists('Concrete\Core\User\UserList'), 'Concrete\Core\User\UserList (Dashboard user list)', false);
        $need(interface_exists('IPLib\Address\AddressInterface'), 'IPLib\Address\AddressInterface (client IP)', false);

        return $problems;
    }

    public static function hasCriticalProblems()
    {
        foreach (self::problems() as $p) {
            if ($p['critical']) {
                return true;
            }
        }

        return false;
    }

    /** Human-readable "not supported yet" text for a list of problems */
    public static function describe(array $problems)
    {
        $names = array();
        foreach ($problems as $p) {
            $names[] = $p['feature'];
        }

        return t(
            'Not supported yet on Concrete CMS %s (PHP %s): %s could not be found. This is probably caused by a newer Concrete version that changed this API.',
            self::appVersion(),
            PHP_VERSION,
            implode(', ', $names)
        );
    }

    public static function appVersion()
    {
        return defined('APP_VERSION') ? (string) APP_VERSION : '?';
    }

    /* ---------------------------------------------------------------
     * Login theme for /two_factor_verify
     * ------------------------------------------------------------- */

    /**
     * Gives /two_factor_verify the same theme/template as /login.
     * 8.x: VIEW_CORE_THEME + VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE. 9.x: those constants were removed,
     * so read the /login entry of app.theme_paths instead.
     */
    public static function applyLoginTheme(Application $app, $path)
    {
        if (!class_exists('Concrete\Core\Page\Theme\ThemeRouteCollection')) {
            return false;
        }
        list($theme, $template) = self::loginThemeArgs($app);
        if ($theme === null) {
            return false;
        }
        $app->make('Concrete\Core\Page\Theme\ThemeRouteCollection')->setThemeByRoute($path, $theme, $template);

        return true;
    }

    /** @return array array(theme|null, template|null) */
    public static function loginThemeArgs(Application $app)
    {
        // 1) whatever the core itself uses for /login
        try {
            $paths = $app->make('config')->get('app.theme_paths');
            if (is_array($paths) && isset($paths['/login'])) {
                $entry = $paths['/login'];
                if (is_array($entry) && isset($entry[0])) {
                    return array((string) $entry[0], isset($entry[1]) ? (string) $entry[1] : null);
                }
                if (is_string($entry) && $entry !== '') {
                    return array($entry, null);
                }
            }
        } catch (\Throwable $e) {
            // fall through
        }

        // 2) 8.x constants
        $theme = defined('VIEW_CORE_THEME') ? VIEW_CORE_THEME : 'concrete';
        $template = defined('VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE') ? VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE : null;

        // 3) 9.x file name, only if the core theme really has it
        if ($template === null && defined('DIR_BASE_CORE') && is_file(DIR_BASE_CORE . '/themes/' . $theme . '/background_image.php')) {
            $template = 'background_image.php';
        }

        return array($theme, $template);
    }

    /* ---------------------------------------------------------------
     * Login
     * ------------------------------------------------------------- */

    public static function canLoginByUserID()
    {
        return class_exists('Concrete\Core\User\Login\LoginService')
            || method_exists('Concrete\Core\User\User', 'loginByUserID');
    }

    /** @return \Concrete\Core\User\User|null */
    public static function loginByUserID(Application $app, $uID)
    {
        if (method_exists('Concrete\Core\User\User', 'loginByUserID')) {
            return call_user_func(array('Concrete\Core\User\User', 'loginByUserID'), (int) $uID);
        }
        if (class_exists('Concrete\Core\User\Login\LoginService')) {
            $service = $app->make('Concrete\Core\User\Login\LoginService');
            if (method_exists($service, 'loginByUserID')) {
                return $service->loginByUserID((int) $uID);
            }
        }

        throw new \RuntimeException(self::describe(array(array('feature' => 'User login by ID', 'critical' => true))));
    }

    /* ---------------------------------------------------------------
     * Generic helpers
     * ------------------------------------------------------------- */

    /**
     * Calls the first method that exists on $object (methods renamed between versions, e.g. blacklist -> denylist).
     *
     * @return array array(bool called, mixed result)
     */
    public static function callFirst($object, array $methods, array $args = array())
    {
        foreach ($methods as $m) {
            if (is_object($object) && method_exists($object, $m)) {
                return array(true, call_user_func_array(array($object, $m), $args));
            }
        }

        return array(false, null);
    }

    /* ---------------------------------------------------------------
     * Last runtime error (shown on the Dashboard page)
     * ------------------------------------------------------------- */

    public static function recordRuntimeError(Application $app, $where, $e)
    {
        $msg = $where . ': ' . (is_object($e) ? get_class($e) . ' - ' . $e->getMessage() : (string) $e);
        $msg = substr(str_replace(array("\r", "\n"), ' ', $msg), 0, 500);
        try {
            $config = new Liaison($app->make('config/database'), self::PKG_HANDLE);
            $old = $config->get(self::RUNTIME_ERROR_KEY);
            if (!is_array($old) || !isset($old['message']) || $old['message'] !== $msg) {
                $config->save(self::RUNTIME_ERROR_KEY, array('message' => $msg, 'time' => time(), 'version' => self::appVersion()));
            }
        } catch (\Throwable $ignored) {
        }
        try {
            $app->make('Concrete\Core\Logging\LoggerFactory')->createLogger(self::PKG_HANDLE)->warning('not_supported | ' . $msg);
        } catch (\Throwable $ignored) {
        }
    }

    /** @return array|null array('message', 'time', 'version') */
    public static function lastRuntimeError(Application $app)
    {
        try {
            $config = new Liaison($app->make('config/database'), self::PKG_HANDLE);
            $v = $config->get(self::RUNTIME_ERROR_KEY);

            return (is_array($v) && !empty($v['message'])) ? $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function clearRuntimeError(Application $app)
    {
        try {
            $config = new Liaison($app->make('config/database'), self::PKG_HANDLE);
            $config->save(self::RUNTIME_ERROR_KEY, null);
        } catch (\Throwable $e) {
        }
    }
}
