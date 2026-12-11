# Changelog

All notable changes to this package are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

This is the **Concrete CMS 8.x** branch (`concrete8`). concrete5 5.6.x releases are on the `concrete5.6` branch.

## [1.3.1] - 2026-12-11 - Concrete CMS 8.x + 9.x

### Fixed
- **9.x:** Dashboard > Users > Email Two-Factor (OTP) and /two_factor_verify rendered blank (`Undefined variable $innerContent`). The pages had been installed while the views were named `*_c8.php`, so the core stored no view file name (`Pages.cFilename`) and the page lost its controller. The file name is now written straight to `Pages.cFilename` (`Page::update()` did not persist it on 9.5.7), once per package version from `on_start()` and again on install/upgrade, so existing installs are repaired on the next page load.
- "Not supported yet" was shown for `IPLib\Address\AddressInterface`: it is an interface, so the check now uses `interface_exists()`.

### Changed
- Dashboard Notes are easier to scan: a coloured status box for this site, a supported-versions table with coloured status badges (the row for this site is highlighted), and the other notes as icon cards. The version table lives in `includes/supported_versions.php` (`versions`).

### Security
- The OTP code no longer ends up in Reports > Logs. When "Log all emails" (`concrete.log.emails`) is on, the core wrote the whole email, code included, to the `sent_emails` channel, so anyone who can read the logs could use another user's code. The OTP email is now sent with body logging switched off for that request only (9.x still logs sender, recipient and subject; 8.x logs nothing for that email). The site setting itself is not changed.
- `/two_factor_verify` Cancel now requires POST and a CSRF token (`etf_cancel`), so another site can no longer cancel a pending OTP challenge for the user.

## [1.3.0] - 2026-12-11 - Concrete CMS 8.x + 9.x

### Added
- **Concrete CMS 9.x support (compatibility mode).** New `src/Concrete/Service/Compat.php` wraps every core API that differs between 8.x and 9.x.
- "Not supported yet" notices on Dashboard > Users > Email Two-Factor (OTP): missing core classes/methods, and the last error caught at runtime (with a "Hide this notice" button). Also logged to the `email_two_factor` channel.

### Fixed
- **9.x:** Dashboard > Users > Email Two-Factor (OTP) was blank (`Undefined variable $innerContent`), so the settings and the user list did not show. The views are now the standard single page files (`single_pages/dashboard/users/email_two_factor.php`, `single_pages/two_factor_verify.php`, renamed from `*_c8.php`) and the controllers no longer call `render()`.
- **9.x:** `Undefined constant VIEW_CORE_THEME_TEMPLATE_BACKGROUND_IMAGE` in `on_start()` broke every page. The OTP page theme is now read from `app.theme_paths['/login']`, falling back to the 8.x constants.
- **9.x:** IP-ban calls use `isDenylisted` / `addToDenylistForThresholdReached` when the 8.x `...Blacklist...` methods are missing.
- DB calls use `fetchOne` / `fetchFirstColumn` when available (DBAL 3), `fetchColumn` / `fetchAll` otherwise.

### Changed
- `on_start()`, the login/gate listeners, `install()` and `upgrade()` no longer throw PHP errors: a missing API becomes a message on the Extend page (install/upgrade) or a Dashboard notice (runtime). If a critical API is missing, the OTP step is skipped (fail open) so admins are not locked out.
- Dashboard icon uses `fas fa-lock` on 9.x (Font Awesome 5).

## [1.2.1] - 2026-12-01 - Concrete CMS 8.x

### Changed (release)
- The 5.6 and 8.x code paths are now released separately: this release contains only the Concrete CMS 8.x files.
- Release zip (`email_two_factor-v1.2.1-concrete8.zip`) contains the `email_two_factor/` folder ready to drop into `packages/`.

### Fixed
- **8.x:** settings were never persisted (the Enabled switch and every other option returned to its default after saving). Config keys are now stored as `group.item` (`email_two_factor::settings.<key>`); a bare key is parsed by the core as a group without an item and is silently dropped. Because the saved `enabled` value was effectively 0 or missing, ticked users were not asked for an OTP.

### Added
- **Supported versions in the Notes:** the Dashboard settings page (5.6 and 8.x) now states the supported Concrete and PHP versions and the Concrete/PHP version of the running site, including whether it is supported. The check lives in `includes/supported_versions.php`.
- **8.x:** red notice on the settings page when the global **Enabled** box is off, because users ticked in section 2 then sign in without an OTP.
- **8.x:** `EmailTwoFactor::rawSetting()` returns the stored value as is.
- **8.x:** re-entrancy guard around the real login after a correct OTP, and the "verified" marker is cleared whenever a new challenge starts.
- Project documentation: README, CHANGELOG, SECURITY, CONTRIBUTING, `docs/ARCHITECTURE.md`.

### Removed
- Temporary `debug_on_user_login` / `debug_gate` log lines used during the live test (live test on 8.5.7 passed).

### Changed
- OTP page buttons now use the running Concrete version's own button classes (`btn btn-primary` / `btn btn-default btn-secondary`) instead of custom colors, so they follow whichever Concrete version and theme is installed. The stylesheet only sets layout, with a 12 px gap between the stacked buttons.

## [1.2.0] - Concrete CMS 8.x controller
- Concrete CMS 8.x support (`src/Concrete`, `controllers/single_page`, `single_pages/*_c8.php`), written against 8.5.7.
