# Contributing

## Layout

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md). The package supports two Concrete generations from one folder; keep the code paths separate.

| Version | Files |
|---|---|
| 5.6.x | `models/`, `controllers/` (except `controllers/single_page/`), `single_pages/*.php` without the `_c8` suffix |
| 8.x | `src/Concrete/`, `controllers/single_page/`, `single_pages/*_c8.php` |
| Shared | `controller.php`, `db.xml`, `includes/`, `mail/`, `css/`, `js/` |

## Rules

- 5.6 files must run on PHP 5.6 (and stay free of PHP 7 syntax). 8.x files must run on PHP 7.1+ (target 7.4.33) and must not use PHP 8-only syntax.
- Do not add PHP 7 syntax to the 5.6 files or 5.6 APIs to the 8.x files.
- Config keys in 8.x must be `group.item`. Always go through `EmailTwoFactor::setting()`, `rawSetting()` and `saveSetting()`.
- Buttons must use the Concrete core classes; do not hard-code button colors.
- Never log the OTP.

## Static checks

```bash
for f in $(git ls-files '*.php'); do php -l "$f"; done
```

Run it with the oldest PHP you can get (5.6 for the 5.6 and 5.7 files, 7.4 for the 8.x files) when possible.
The 5.6 and 5.7 code paths (and `controller.php`, `includes/`, the single page controllers) must stay PHP 5.3-compatible: no `::class`, short arrays, `finally`, `random_bytes()` or `hash_equals()` without a guard.

## Live test checklist

Run on every supported version (5.6.3.4 / PHP 5.6.40, 5.7.5.x and 8.5.7 / PHP 7.4.33) after install and after every upgrade.

1. Install the package. The settings page loads for the Super Admin and shows a notice for other administrators.
2. Tick **Enabled**, save, reload: the box stays ticked, and the other values persist.
3. **Send test email to myself** delivers an email.
4. Tick a normal administrator in section 2 and save. A `user_enabled` log entry appears.
5. Sign in as that user: the OTP page appears and an email arrives; a `challenge_started` and `code_sent` entry appear.
6. A wrong code shows the remaining attempts; after the maximum, the page locks and the lock alert email arrives.
7. A correct code completes the login and redirects as the normal login does.
8. Resend is disabled during the cooldown and works afterwards.
9. "Remember me" does not skip the OTP on a second visit.
10. An unticked user signs in with no OTP.
11. Untick **Enabled**: the red notice shows, and a ticked user signs in without an OTP.
12. Define `EMAIL_TWO_FACTOR_DISABLED` and confirm OTP is skipped, then remove it.
13. The Notes at the bottom of the settings page show the correct Concrete and PHP version of the site and a supported message.
14. Uninstall removes the package, its pages and the `EmailTwoFactorUsers` table.

## Versioning and releases

1. Update `CHANGELOG.md`, and `includes/supported_versions.php` plus the compatibility table in `README.md` when support changes.
2. Bump `pkgVersion` in `controller.php` for the affected controller(s) so Concrete runs `upgrade()`.
3. Tag the release (`git tag v1.2.1`).
4. Build the zip from the repository root, excluding `.git` and `*.bak`.

## Commit messages

Use short imperative subjects (`Fix settings persistence on 8.x`) and describe the user-visible effect in the body.
