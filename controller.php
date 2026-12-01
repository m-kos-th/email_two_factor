<?php
/**
 * Email Two-Factor Authentication (OTP)
 * Sends a one-time password (OTP) to the user's email address at login.
 * 2FA can be enabled per user.
 *
 * Release for concrete5 5.6.x (PHP 5.3+) only - branch "concrete5.6".
 * For Concrete CMS 8.x use the "concrete8" branch / release.
 */

/* ===================================================================
 * concrete5 5.6.x
 * ================================================================= */
namespace {

	defined('C5_EXECUTE') or die('Access Denied.');

	if (!defined('APP_VERSION') || version_compare(APP_VERSION, '8.0.0', '<')) {

		class EmailTwoFactorPackage extends Package {

			protected $pkgHandle = 'email_two_factor';
			protected $appVersionRequired = '5.6.0';
			protected $pkgVersion = '1.1.2';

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
