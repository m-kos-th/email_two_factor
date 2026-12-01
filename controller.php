<?php
/**
 * Email Two-Factor Authentication (OTP)
 * Sends a one-time password (OTP) to the user's email address at login.
 * 2FA can be enabled per user.
 *
 * Release for Concrete CMS 8.x (PHP 7.1+) only - branch "concrete8".
 * For concrete5 5.6.x use the "concrete5.6" branch / release.
 */

/* ===================================================================
 * concrete5 / Concrete CMS 8.x
 * ================================================================= */
namespace Concrete\Package\EmailTwoFactor {

	defined('C5_EXECUTE') or die('Access Denied.');

	use Concrete\Core\Attribute\Key\CollectionKey;
	use Concrete\Core\Database\Connection\Connection;
	use Concrete\Core\Package\Package;
	use Concrete\Core\Page\Page;
	use Concrete\Core\Page\Single as SinglePage;
	use Concrete\Core\Page\Theme\ThemeRouteCollection;
	use Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor;
	use Exception;

	if (defined('APP_VERSION') && version_compare(APP_VERSION, '8.0.0', '>=')) {

		class Controller extends Package
		{
			protected $pkgHandle = 'email_two_factor';

			// > 7.9.9 -> the package uses the non-legacy namespace: src/Concrete is mapped to Concrete\Package\EmailTwoFactor
			protected $appVersionRequired = '8.0.0';

			protected $pkgVersion = '1.2.1';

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
				$app->make(ThemeRouteCollection::class)->setThemeByRoute(
					'/two_factor_verify',
					VIEW_CORE_THEME,
					VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE
				);

				$director = $app->make('director');
				// 1) After a successful /login: clear the session and send the OTP
				$director->addListener('on_user_login', function ($event) use ($app) {
					$app->make(EmailTwoFactor::class)->onUserLogin($event);
				});
				// 2) Gate on every page render: stops "Remember me" cookie logins from skipping the OTP
				$director->addListener('on_start', function ($event) use ($app) {
					$app->make(EmailTwoFactor::class)->gate();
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

				$db = $this->app->make(Connection::class);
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
				$service = $this->app->make(EmailTwoFactor::class);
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
