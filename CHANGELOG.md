# Changelog

All notable changes to this package are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

Package versions are declared in `controller.php`: `1.1.1` for the concrete5 5.6 controller, `1.3.0` for the concrete5 5.7 controller and `1.2.0` for the Concrete CMS 8.x controller.

## [Unreleased]

### Added
- **concrete5 5.7.5+ support** (verified against the 5.7.5.13 core source, **not yet tested on a live 5.7 site**): package controller `Concrete\Package\EmailTwoFactor\Controller` for `APP_VERSION` 5.7.0 to below 8.0.0 (`appVersionRequired` 5.7.5, so 5.7.0 - 5.7.4 are refused), service `src/Concrete/Service/EmailTwoFactor57.php` (PHP 5.3-compatible, with a guarded `random_bytes` / `hash_equals` fallback), reuse of the 8.x single page controllers and `*_c8` views. The post-login redirect is delegated to the core Login controller (`chooseRedirect`), the `rUri` / `rcID` session keys are restored after the OTP, and IP ban integration uses the 5.7 `ip` service.
- `includes/supported_versions.php` and the Notes on both settings pages describe 5.7.x (5.7.5+ supported, 5.7.0 - 5.7.4 not supported).

### Changed
- `controller.php` no longer uses `::class`, so the file also parses on PHP 5.3 / 5.4 (required for 5.6 and 5.7 sites; runtime behavior of the 8.x controller is unchanged). The 5.6 controller is now declared for `APP_VERSION` below 5.7.0 (was below 8.0.0).
- The 5.7/8.x single page controllers choose their service class by `APP_VERSION` and no longer use `::class`.

### Fixed
- **8.x:** settings were never persisted (the Enabled switch and every other option returned to its default after saving). Config keys are now stored as `group.item` (`email_two_factor::settings.<key>`); a bare key is parsed by the core as a group without an item and is silently dropped. Because the saved `enabled` value was effectively 0 or missing, ticked users were not asked for an OTP.
- **8.x:** the debug helpers no longer run outside a try/catch, so a missing table cannot break page rendering for logged-in users.

### Added
- **Supported versions in the Notes:** the Dashboard settings page (5.6 and 8.x) now states the supported Concrete and PHP versions and the Concrete/PHP version of the running site, including whether it is supported. The check lives in `includes/supported_versions.php`.
- **8.x:** red notice on the settings page when the global **Enabled** box is off, because users ticked in section 2 then sign in without an OTP.
- **8.x:** `EmailTwoFactor::rawSetting()` returns the stored value as is.
- **8.x:** re-entrancy guard around the real login after a correct OTP, and the "verified" marker is cleared whenever a new challenge starts.
- Project documentation: README, CHANGELOG, SECURITY, CONTRIBUTING, `docs/ARCHITECTURE.md`.
- **Temporary:** `debug_on_user_login` and `debug_gate` log lines in `src/Concrete/Service/EmailTwoFactor.php` (marked `DEBUG`) to confirm that the login events fire. Remove them once the live test passes.

### Changed
- OTP page buttons now use the running Concrete version's own button classes (`btn btn-primary` / `btn btn-default btn-secondary`) instead of custom colors, so they follow whichever Concrete version and theme is installed. The stylesheet only sets layout, with a 12 px gap between the stacked buttons.

## [1.2.0] - Concrete CMS 8.x controller
- Concrete CMS 8.x support (`src/Concrete`, `controllers/single_page`, `single_pages/*_c8.php`), written against 8.5.7.

## [1.1.1] - concrete5 5.6 controller
- concrete5 5.6.x support (`models`, `controllers`, `single_pages`).
- Per-user OTP by email, Super Admin only settings, audit log, lock alert, IP ban integration, emergency switch.
