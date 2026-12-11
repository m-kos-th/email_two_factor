<?php
/**
 * Email Two-Factor Authentication (OTP)
 * Sends a one-time password (OTP) to the user's email address at login.
 * 2FA can be enabled per user.
 *
 * Release for Concrete CMS 8.x (PHP 7.1+) and 9.x (PHP 7.3+) - branch "concrete8".
 * Anything missing in a newer Concrete version is reported as "not supported yet" instead of a fatal error.
 * For concrete5 5.6.x use the "concrete5.6" branch / release.
 */

/* ===================================================================
 * concrete5 / Concrete CMS 8.x and 9.x
 * ================================================================= */
namespace Concrete\Package\EmailTwoFactor {

	defined('C5_EXECUTE') or die('Access Denied.');

	use Concrete\Core\Attribute\Key\CollectionKey;
	use Concrete\Core\Database\Connection\Connection;
	use Concrete\Core\Package\Package;
	use Concrete\Core\Page\Page;
	use Concrete\Core\Page\Single as SinglePage;
	use Concrete\Package\EmailTwoFactor\Service\Compat;
	use Concrete\Package\EmailTwoFactor\Service\EmailTwoFactor;
	use Exception;

	if (defined('APP_VERSION') && version_compare(APP_VERSION, '8.0.0', '>=')) {

		class Controller extends Package
		{
			protected $pkgHandle = 'email_two_factor';

			// > 7.9.9 -> the package uses the non-legacy namespace: src/Concrete is mapped to Concrete\Package\EmailTwoFactor
			protected $appVersionRequired = '8.0.0';

			protected $pkgVersion = '1.3.1';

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

				// One-time repair of the single pages' view file name (see fixSinglePageFilename)
				$this->repairPagesOnce();

				// Anything missing in this Concrete version (e.g. after an upgrade) must never break the site:
				// record a "not supported yet" notice for the Dashboard page and skip the OTP step instead.
				try {
					if (Compat::hasCriticalProblems()) {
						Compat::recordRuntimeError($app, 'on_start', Compat::describe(Compat::problems()));

						return;
					}

					// The OTP page uses the same core theme as /login (8.x constants / 9.x app.theme_paths)
					Compat::applyLoginTheme($app, '/two_factor_verify');

					$director = $app->make('director');
					// 1) After a successful /login: clear the session and send the OTP
					$director->addListener('on_user_login', function ($event) use ($app) {
						try {
							$app->make(EmailTwoFactor::class)->onUserLogin($event);
						} catch (\Throwable $e) {
							Compat::recordRuntimeError($app, 'on_user_login', $e);
						}
					});
					// 2) Gate on every page render: stops "Remember me" cookie logins from skipping the OTP
					$director->addListener('on_start', function ($event) use ($app) {
						try {
							$app->make(EmailTwoFactor::class)->gate();
						} catch (\Throwable $e) {
							Compat::recordRuntimeError($app, 'gate', $e);
						}
					});
				} catch (\Throwable $e) {
					Compat::recordRuntimeError($app, 'on_start', $e);
				}
			}

			private function loadService()
			{
				$dir = __DIR__ . '/src/Concrete/Service/';
				if (!is_file($dir . 'EmailTwoFactor.php') || !is_file($dir . 'Compat.php')) {
					return false;
				}
				require_once $dir . 'Compat.php';
				require_once $dir . 'EmailTwoFactor.php';

				return true;
			}

			/** Throws a normal Exception (shown as a message on the Extend page) when this Concrete version is not supported */
			private function assertSupported()
			{
				if (!$this->loadService()) {
					throw new Exception(t('Package files are incomplete: src/Concrete/Service/EmailTwoFactor.php or Compat.php is missing.'));
				}
				if (Compat::hasCriticalProblems()) {
					throw new Exception(Compat::describe(Compat::problems()));
				}
			}

			public function install()
			{
				$this->assertSupported();
				try {
					$pkg = parent::install(); // creates tables from db.xml
					$this->setupPages($pkg);
					$this->setupDefaults();
				} catch (Exception $e) {
					throw $e;
				} catch (\Throwable $e) {
					// e.g. a missing core function in a newer Concrete version: show a message, not an error page
					throw new Exception(t('Not supported yet on Concrete CMS %s: %s', Compat::appVersion(), $e->getMessage()));
				}

				return $pkg;
			}

			public function upgrade()
			{
				$this->assertSupported();
				try {
					parent::upgrade();
					$this->setupPages($this->getPackageEntity());
					$this->setupDefaults();
					Compat::clearRuntimeError($this->app);
				} catch (Exception $e) {
					throw $e;
				} catch (\Throwable $e) {
					throw new Exception(t('Not supported yet on Concrete CMS %s: %s', Compat::appVersion(), $e->getMessage()));
				}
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
				$this->fixSinglePageFilename($p, $pkg);

				$d = Page::getByPath('/dashboard/users/email_two_factor');
				if (!is_object($d) || $d->isError() || !$d->getCollectionID()) {
					$d = SinglePage::add('/dashboard/users/email_two_factor', $pkg);
					if (is_object($d)) {
						$d->update(array('cName' => t('Email Two-Factor (OTP)')));
					}
				}
				$this->fixSinglePageFilename($d, $pkg);
				if (is_object($d) && !$d->isError() && CollectionKey::getByHandle('icon_dashboard')) {
					// 9.x ships Font Awesome 5 (fas), 8.x Font Awesome 4 (fa)
					$d->setAttribute('icon_dashboard', version_compare(Compat::appVersion(), '9.0.0', '>=') ? 'fas fa-lock' : 'fa fa-lock');
				}
			}

			/**
			 * Makes sure the page points at its view file (Pages.cFilename).
			 * Releases up to 1.3.0 named the views *_c8.php, so the core stored no file name for these pages;
			 * on 9.x such a page loses its controller and renders blank (Undefined variable $innerContent).
			 */
			private function fixSinglePageFilename($page, $pkg)
			{
				if (!is_object($page) || $page->isError() || !$page->getCollectionID()) {
					return true;
				}
				try {
					$file = SinglePage::getPathToNode($page->getCollectionPath(), $pkg);
					if ($file && (string) $page->getCollectionFilename() !== (string) $file) {
						// Written directly: Page::update() did not persist cFilename on 9.5.7
						$this->app->make(Connection::class)->executeQuery(
							'update Pages set cFilename = ? where cID = ?',
							array($file, (int) $page->getCollectionID())
						);
						if (method_exists($page, 'refreshCache')) {
							$page->refreshCache();
						}
					}

					return true;
				} catch (\Throwable $e) {
					Compat::recordRuntimeError($this->app, 'fixSinglePageFilename', $e);

					return false;
				}
			}

			/** Runs fixSinglePageFilename() once per package version, from on_start (no need to click Update) */
			private function repairPagesOnce()
			{
				try {
					$config = new \Concrete\Core\Config\Repository\Liaison($this->app->make('config/database'), $this->pkgHandle);
					if ($config->get('runtime.pages_repaired') === $this->pkgVersion) {
						return;
					}
					$pkg = $this->getPackageEntity();
					if (!is_object($pkg)) {
						return;
					}
					$ok = true;
					foreach (array('/two_factor_verify', '/dashboard/users/email_two_factor') as $path) {
						$ok = $this->fixSinglePageFilename(Page::getByPath($path), $pkg) && $ok;
					}
					if ($ok) {
						$config->save('runtime.pages_repaired', $this->pkgVersion);
					}
				} catch (\Throwable $e) {
					Compat::recordRuntimeError($this->app, 'repairPagesOnce', $e);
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
