# Changelog

All notable changes to this package are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

This is the **concrete5 5.6.x** branch (`concrete5.6`). Concrete CMS 8.x releases are on the `concrete8` branch.

## [1.1.2] - 2026-12-01 - concrete5 5.6.x

### Changed
- The 5.6 and 8.x code paths are now released separately: this release contains only the concrete5 5.6.x files.
- Release zip (`email_two_factor-v1.1.2-concrete5.6.zip`) contains the `email_two_factor/` folder ready to drop into `packages/`.
- OTP page buttons now use the core button classes (`btn btn-primary` / `btn btn-default btn-secondary`) instead of custom colors. The stylesheet only sets layout, with a 12 px gap between the stacked buttons.

### Added
- **Supported versions in the Notes:** the Dashboard settings page states the supported Concrete and PHP versions and the version of the running site. The check lives in `includes/supported_versions.php`.
- Project documentation: README, CHANGELOG, SECURITY, CONTRIBUTING, `docs/ARCHITECTURE.md`.

## [1.1.1] - concrete5 5.6 controller
- concrete5 5.6.x support (`models`, `controllers`, `single_pages`).
- Per-user OTP by email, Super Admin only settings, audit log, lock alert, IP ban integration, emergency switch.
