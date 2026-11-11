<?php
/**
 * Email Two-Factor Authentication (OTP)
 * Sends a one-time password (OTP) to the user's email address at login.
 * 2FA can be enabled per user.
 *
 * One package folder, three package controllers (only the one matching the running core is declared):
 *  - concrete5 5.6.x (PHP 5.3+)                 : EmailTwoFactorPackage                          (global class)
 *  - concrete5 5.7.5+ (PHP 5.3.3+)              : Concrete\Package\EmailTwoFactor\Controller   (service EmailTwoFactor57)
 *  - concrete5 / Concrete CMS 8.x (PHP 7.1+)    : Concrete\Package\EmailTwoFactor\Controller   (service EmailTwoFactor)
 *
 * The versions use separate code paths and share only db.xml, includes/, mail/, css/ and js/:
 *  5.6 : models/, controllers/, single_pages/two_factor_verify.php, single_pages/dashboard/users/email_two_factor.php
 *  5.7 : src/Concrete/Service/EmailTwoFactor57.php + the single page controllers and *_c8.php views shared with 8.x
 *  8.x : src/Concrete/Service/EmailTwoFactor.php, controllers/single_page/, single_pages/*_c8.php
 *
 * This file must stay parseable by PHP 5.3 (no ::class, no short arrays): 5.6 and 5.7 sites can run old PHP.
 */

/* ===================================================================
 * concrete5 5.6.x
 * ================================================================= */
namespace {

	defined('C5_EXECUTE') or die('Access Denied.');

	if (!defined('APP_VERSION') || version_compare(APP_VERSION, '5.7.0', '<')) {

		class EmailTwoFactorPackage extends Package {

			protected $pkgHandle = 'email_two_factor';
			protected $appVersionRequired = '5.6.0';
			protected $pkgVersion = '1.1.1';

			public function getPackageName() {
				return t('Email Two-Factor Authentication (OTP)');
			}

			public function getPackageDescription() {
				return t('Sends a one-time password (OTP) to the user\'s email at login. Can be enabled per user.');
			}

			public function on_start() {
				// Lazy-load the model only when the class is first used
				Loader::registerAutoload(array(
					'EmailTwoFactor' => array('model', 'email_two_factor', $this->pkgHandle)
				));

				// 1) After a successful /login form submit: drop the session and send the OTP
				Events::extend('on_user_login', 'EmailTwoFactor', 'onUserLogin');
				// 2) Gate on every page render: stops "Remember me" cookie logins from skipping the OTP
				Events::extend('on_start', 'EmailTwoFactor', 'gate');

				// The OTP page uses the same core theme as /login
				$v = View::getInstance();
				$v->setThemeByPath('/two_factor_verify', VIEW_CORE_THEME);
			}

			public function install() {
				$pkg = parent::install(); // creates tables from db.xml
				$this->setupPages($pkg);
				$this->setupDefaults($pkg);
				return $pkg;
			}

			public function upgrade() {
				$pkg = Package::getByHandle($this->pkgHandle);
				parent::upgrade();
				$this->setupPages($pkg);
				$this->setupDefaults($pkg);
			}

			public function uninstall() {
				// Core removes the package record, single pages and saved settings.
				// It does NOT drop db.xml tables, so clean up our own data here.
				parent::uninstall();

				$db = Loader::db();
				$db->Execute('DROP TABLE IF EXISTS EmailTwoFactorUsers');
				$db->Execute('DELETE FROM Logs WHERE logType = ?', array('email_two_factor'));
			}

			private function setupPages($pkg) {
				Loader::model('single_page');

				$p = Page::getByPath('/two_factor_verify');
				if (!is_object($p) || $p->isError() || !$p->getCollectionID()) {
					$p = SinglePage::add('/two_factor_verify', $pkg);
					$this->hideFromNav($p);
				}

				$d = Page::getByPath('/dashboard/users/email_two_factor');
				if (!is_object($d) || $d->isError() || !$d->getCollectionID()) {
					$d = SinglePage::add('/dashboard/users/email_two_factor', $pkg);
					if (is_object($d)) {
						$d->update(array('cName' => t('Email Two-Factor (OTP)')));
					}
				}
				// Dashboard menu icon, same mechanism as the other Dashboard pages
				$this->setDashboardIcon($d, 'icon-lock');
			}

			private function setDashboardIcon($page, $icon) {
				if (!is_object($page) || $page->isError()) {
					return;
				}
				Loader::model('collection_attributes');
				$ak = CollectionAttributeKey::getByHandle('icon_dashboard');
				if (is_object($ak)) {
					$page->setAttribute('icon_dashboard', $icon);
				}
			}

			private function hideFromNav($page) {
				if (!is_object($page)) {
					return;
				}
				Loader::model('collection_attributes');
				foreach (array('exclude_nav', 'exclude_search_index', 'exclude_page_list', 'exclude_sitemapxml') as $handle) {
					$ak = CollectionAttributeKey::getByHandle($handle);
					if (is_object($ak)) {
						$page->setAttribute($handle, 1);
					}
				}
			}

			private function setupDefaults($pkg) {
				$defaults = array(
					'enabled'        => 1,
					'code_length'    => 6,
					'expire_minutes' => 10,
					'max_attempts'   => 5,
					'resend_seconds' => 60,
					'notify_on_lock' => 1,
					'count_ip_ban'   => 1
				);
				$ranges = array(
					'code_length'    => array(4, 8),
					'expire_minutes' => array(1, 60),
					'max_attempts'   => array(1, 10),
					'resend_seconds' => array(10, 600)
				);
				foreach ($defaults as $k => $v) {
					$cur = $pkg->config($k);
					$bad = ($cur === null || $cur === false || $cur === '');
					if (!$bad && isset($ranges[$k])) {
						$n = intval($cur);
						$bad = ($n < $ranges[$k][0] || $n > $ranges[$k][1]);
					}
					if ($bad) {
						$pkg->saveConfig($k, $v);
					}
				}
			}
		}

	}
}

/* ===================================================================
 * concrete5 / Concrete CMS 8.x
 * ================================================================= */
namespace Concrete\Package\EmailTwoFactor {

	use Concrete\Core\Attribute\Key\CollectionKey;
	use Concrete\Core\Database\Connection\Connection;
	use Concrete\Core\Package\Package;
	use Concrete\Core\Page\Page;
	use Concrete\Core\Page\Single as SinglePage;
	use Concrete\Core\Page\Theme\ThemeRouteCollection;
	use Concrete\Core\Support\Facade\Application as ApplicationFacade;
	use Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor57;
	use Exception;

	if (defined('APP_VERSION') && version_compare(APP_VERSION, '8.0.0', '>=')) {

		class Controller extends Package
		{
			protected $pkgHandle = 'email_two_factor';

			// > 7.9.9 -> the package uses the non-legacy namespace: src/Concrete is mapped to Concrete\Package\EmailTwoFactor
			protected $appVersionRequired = '8.0.0';

			protected $pkgVersion = '1.2.0';

			protected $pkgAutoloaderMapCoreExtensions = true;

			public function getPackageName()
			{
				return t('Email Two-Factor Authentication (OTP)');
			}

			public function getPackageDescription()
			{
				return t('Sends a one-time password (OTP) to the user\'s email at login. Can be enabled per user.');
			}

			public function on_start()
			{
				$app = $this->app;

				// Do not depend on the core autoloader mapping src/Concrete (it did not resolve on some 8.5.x setups)
				if (!$this->loadService()) {
					// package files incomplete (e.g. src/ not uploaded): fail open instead of breaking every page
					return;
				}

				// The OTP page uses the same core theme as /login
				$app->make('Concrete\Core\Page\Theme\ThemeRouteCollection')->setThemeByRoute(
					'/two_factor_verify',
					VIEW_CORE_THEME,
					VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE
				);

				$director = $app->make('director');
				// 1) After a successful /login: clear the session and send the OTP
				$director->addListener('on_user_login', function ($event) use ($app) {
					$app->make('Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor')->onUserLogin($event);
				});
				// 2) Gate on every page render: stops "Remember me" cookie logins from skipping the OTP
				$director->addListener('on_start', function ($event) use ($app) {
					$app->make('Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor')->gate();
				});
			}

			private function loadService()
			{
				$file = __DIR__ . '/src/Concrete/Service/EmailTwoFactor.php';
				if (!is_file($file)) {
					return false;
				}
				require_once $file;

				return true;
			}

			public function install()
			{
				if (!$this->loadService()) {
					throw new Exception(t('Package files are incomplete: src/Concrete/Service/EmailTwoFactor.php is missing.'));
				}
				$pkg = parent::install(); // creates tables from db.xml
				$this->setupPages($pkg);
				$this->setupDefaults();

				return $pkg;
			}

			public function upgrade()
			{
				if (!$this->loadService()) {
					throw new Exception(t('Package files are incomplete: src/Concrete/Service/EmailTwoFactor.php is missing.'));
				}
				parent::upgrade();
				$this->setupPages($this->getPackageEntity());
				$this->setupDefaults();
			}

			public function uninstall()
			{
				// The core removes the package record, single pages and saved settings.
				// It does NOT drop db.xml tables, so clean up our own data here.
				parent::uninstall();

				$db = $this->app->make('Concrete\Core\Database\Connection\Connection');
				$db->executeQuery('DROP TABLE IF EXISTS EmailTwoFactorUsers');
				try {
					$db->executeQuery('DELETE FROM Logs WHERE channel = ?', array('email_two_factor'));
				} catch (Exception $e) {
					// the Logs table layout is not essential for uninstalling
				}
			}

			private function setupPages($pkg)
			{
				$p = Page::getByPath('/two_factor_verify');
				if (!is_object($p) || $p->isError() || !$p->getCollectionID()) {
					$p = SinglePage::add('/two_factor_verify', $pkg);
					$this->hideFromNav($p);
				}

				$d = Page::getByPath('/dashboard/users/email_two_factor');
				if (!is_object($d) || $d->isError() || !$d->getCollectionID()) {
					$d = SinglePage::add('/dashboard/users/email_two_factor', $pkg);
					if (is_object($d)) {
						$d->update(array('cName' => t('Email Two-Factor (OTP)')));
					}
				}
				if (is_object($d) && !$d->isError() && CollectionKey::getByHandle('icon_dashboard')) {
					$d->setAttribute('icon_dashboard', 'fa fa-lock');
				}
			}

			private function hideFromNav($page)
			{
				if (!is_object($page) || $page->isError()) {
					return;
				}
				foreach (array('exclude_nav', 'exclude_search_index', 'exclude_page_list', 'exclude_sitemapxml') as $handle) {
					if (CollectionKey::getByHandle($handle)) {
						$page->setAttribute($handle, true);
					}
				}
			}

			private function setupDefaults()
			{
				$service = $this->app->make('Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor');
				foreach ($service->defaults() as $k => $v) {
					$current = $service->rawSetting($k);
					// setting() falls back to the default for empty or out-of-range values
					if ($current === null || $current === false || $current === '' || (string) $service->setting($k) !== (string) $current) {
						$service->saveSetting($k, $v);
					}
				}
			}
		}

	}

	if (defined('APP_VERSION') && version_compare(APP_VERSION, '5.7.0', '>=') && version_compare(APP_VERSION, '8.0.0', '<')) {

		/**
		 * concrete5 5.7.x (verified against the 5.7.5.13 core source). PHP 5.3-compatible syntax on purpose.
		 * 5.7.0 - 5.7.4 are not supported: appVersionRequired makes the core refuse the install there.
		 */
		class Controller extends Package
		{
			protected $pkgHandle = 'email_two_factor';

			protected $appVersionRequired = '5.7.5';

			protected $pkgVersion = '1.3.0';

			// src/Concrete is mapped to Concrete\Package\EmailTwoFactor (same layout as the 8.x controller)
			protected $pkgAutoloaderMapCoreExtensions = true;

			public function getPackageName()
			{
				return t('Email Two-Factor Authentication (OTP)');
			}

			public function getPackageDescription()
			{
				return t('Sends a one-time password (OTP) to the user\'s email at login. Can be enabled per user.');
			}

			public function on_start()
			{
				if (!$this->loadService()) {
					// package files incomplete (e.g. src/ not uploaded): fail open instead of breaking every page
					return;
				}
				$app = ApplicationFacade::getFacadeApplication();

				// The OTP page uses the same core theme as /login
				$app->make('Concrete\Core\Routing\RouterInterface')->setThemeByRoute(
					'/two_factor_verify',
					VIEW_CORE_THEME,
					VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE
				);

				$director = $app->make('director');
				// 1) After a successful /login: clear the session and send the OTP
				$director->addListener('on_user_login', function ($event) {
					EmailTwoFactor57::getInstance()->onUserLogin($event);
				});
				// 2) Gate on every page render: stops "Remember me" cookie logins from skipping the OTP
				$director->addListener('on_start', function ($event) {
					EmailTwoFactor57::getInstance()->gate();
				});
			}

			private function loadService()
			{
				$file = dirname(__FILE__) . '/src/Concrete/Service/EmailTwoFactor57.php';
				if (!is_file($file)) {
					return false;
				}
				require_once $file;

				return true;
			}

			public function install()
			{
				if (!$this->loadService()) {
					throw new Exception(t('Package files are incomplete: src/Concrete/Service/EmailTwoFactor57.php is missing.'));
				}
				$pkg = parent::install(); // creates tables from db.xml
				$this->setupPages($pkg);
				$this->setupDefaults();

				return $pkg;
			}

			public function upgrade()
			{
				if (!$this->loadService()) {
					throw new Exception(t('Package files are incomplete: src/Concrete/Service/EmailTwoFactor57.php is missing.'));
				}
				parent::upgrade();
				$this->setupPages(Package::getByHandle($this->pkgHandle));
				$this->setupDefaults();
			}

			public function uninstall()
			{
				// The core removes the package record and single pages.
				// It does NOT drop db.xml tables, so clean up our own data here.
				parent::uninstall();

				$db = ApplicationFacade::getFacadeApplication()->make('database')->connection();
				$db->executeQuery('DROP TABLE IF EXISTS EmailTwoFactorUsers');
				try {
					$db->executeQuery('DELETE FROM Logs WHERE channel = ?', array('email_two_factor'));
				} catch (Exception $e) {
					// the Logs table layout is not essential for uninstalling
				}
			}

			private function setupPages($pkg)
			{
				$p = Page::getByPath('/two_factor_verify');
				if (!is_object($p) || $p->isError() || !$p->getCollectionID()) {
					$p = SinglePage::add('/two_factor_verify', $pkg);
					$this->hideFromNav($p);
				}

				$d = Page::getByPath('/dashboard/users/email_two_factor');
				if (!is_object($d) || $d->isError() || !$d->getCollectionID()) {
					$d = SinglePage::add('/dashboard/users/email_two_factor', $pkg);
					if (is_object($d)) {
						$d->update(array('cName' => t('Email Two-Factor (OTP)')));
					}
				}
				if (is_object($d) && !$d->isError() && CollectionKey::getByHandle('icon_dashboard')) {
					$d->setAttribute('icon_dashboard', 'fa fa-lock');
				}
			}

			private function hideFromNav($page)
			{
				if (!is_object($page) || $page->isError()) {
					return;
				}
				foreach (array('exclude_nav', 'exclude_search_index', 'exclude_page_list', 'exclude_sitemapxml') as $handle) {
					if (CollectionKey::getByHandle($handle)) {
						$page->setAttribute($handle, true);
					}
				}
			}

			private function setupDefaults()
			{
				$service = EmailTwoFactor57::getInstance();
				foreach ($service->defaults() as $k => $v) {
					$current = $service->rawSetting($k);
					// setting() falls back to the default for empty or out-of-range values
					if ($current === null || $current === false || $current === '' || (string) $service->setting($k) !== (string) $current) {
						$service->saveSetting($k, $v);
					}
				}
			}
		}

	}
}
