# Changelog

All notable changes to this package are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

This is the **Concrete CMS 8.x** branch (`concrete8`). concrete5 5.6.x releases are on the `concrete5.6` branch.

## [1.2.1] - 2026-12-01 - Concrete CMS 8.x

### Changed (release)
- The 5.6 and 8.x code paths are now released separately: this release contains only the Concrete CMS 8.x files.
- Release zip (`email_two_factor-v1.2.1-concrete8.zip`) contains the `email_two_factor/` folder ready to drop into `packages/`.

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
