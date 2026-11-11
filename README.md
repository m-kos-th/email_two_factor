# Email Two-Factor Authentication (OTP) for Concrete CMS

A Concrete CMS package that adds a second login step: after a correct username and password, a
one-time password (OTP) is emailed to the account and must be entered before the sign-in completes.

- 2FA is **opt-in per user**. Only users ticked in the Dashboard must pass the OTP.
- Only the **Super Admin** (`admin`, user ID 1) can change the settings or choose the users.
- One package folder works on **concrete5 5.6.x**, **concrete5 5.7.5+** and **Concrete CMS 8.x**; the controller picks the right code path from `APP_VERSION`.

Package handle: `email_two_factor`

## Compatibility

| Concrete | PHP | Status |
|---|---|---|
| concrete5 5.6.3.4 | 5.6.40 (code avoids PHP 7 syntax; 5.3+ by design) | Target. Verified against core source only, needs a live test |
| concrete5 5.7.5 and newer 5.7.x | 5.3.3+ (code avoids PHP 7 syntax) | Supported. Written against the 5.7.5.13 core source, **not yet tested on a live 5.7 site** |
| concrete5 5.7.0 - 5.7.4 | - | **Not supported** (the install is refused: it needs 5.7.5 or newer) |
| Concrete CMS 8.5.7 | 7.4.33 (7.1+ required) | Target. Verified against core source, live test in progress |
| Concrete CMS 9.x | - | Not verified |

The supported versions and the Concrete/PHP version of the running site are also shown in the **Notes** at the bottom of the settings page (Super Admin only).

## Features

- Emails a 4-8 digit numeric code (default 6) to the account's address.
- Code is stored only as an HMAC hash in the server-side session (never in the database or logs), is single use, and expires.
- Locks the OTP step after too many wrong codes and can email the account owner a lock alert.
- Resend with a cooldown and a per-login resend cap.
- Optional integration with the core failed-login IP ban (wrong codes count as failed logins).
- "Remember me" cannot be used to skip the OTP for users who have 2FA enabled.
- Audit log in **Dashboard > Reports > Logs** (channel `email_two_factor`).
- Emergency switch to turn OTP off site-wide from a config file.
- Buttons on the OTP page use the running Concrete version's own button classes, so they match the site's admin styling.

## Install

1. Back up the database and files.
2. Copy this folder to `packages/email_two_factor/` of the site (the folder name must be `email_two_factor`).
3. Install it:
   - 8.x: **Dashboard > Extend Concrete > Add Functionality**, click **Install**.
   - 5.7: **Dashboard > Extend concrete5 > Add Functionality**, click **Install**.
   - 5.6: **Dashboard > Extend concrete5 > Install Packages**, click **Install**.
4. Open **Dashboard > Members > Email Two-Factor (OTP)** (5.6 and 5.7: **Dashboard > Users > Email Two-Factor (OTP)**) as the Super Admin.
5. Tick **Enabled** and click **Save settings**.
6. Click **Send test email to myself** and confirm the email arrives.
7. In **2) Choose which users must use OTP**, tick the users and click **Save selection**.

> **Important:** a user is asked for an OTP only when **both** the global **Enabled** box and that user's box are ticked.
> If **Enabled** is unticked, everyone signs in without an OTP. The page shows a red warning when this is the case.

Outgoing mail must work (site email enabled and SMTP or PHP mail configured). If emails are disabled, a ticked user cannot receive a code.

## Settings

Only the Super Admin sees the form. Other administrators see a notice instead.

| Setting | Default | Range | Meaning |
|---|---|---|---|
| Enabled | on | on/off | Global switch for the whole package |
| Code length | 6 | 4-8 | Number of digits in the code |
| Code lifetime (minutes) | 10 | 1-60 | How long a code is valid |
| Max wrong attempts | 5 | 1-10 | Wrong codes before the OTP step is locked |
| Resend cooldown (seconds) | 60 | 10-600 | Minimum wait before a new code can be requested |
| Email owner on lock | on | on/off | Sends a lock alert email to the account owner |
| Count wrong codes toward IP ban | on | on/off | Feeds failures into the core failed-login IP ban (the core policy must be enabled) |

Fixed limits: at most 10 resends per login attempt; a pending OTP step expires after 30 minutes.

## How it works

1. The user submits the normal login form with correct credentials.
2. If 2FA is required for that user, the package ends the authenticated session, keeps a "pending OTP" state, emails the code and redirects to `/two_factor_verify`.
3. The real login (`User::loginByUserID`) runs only after the correct code is entered.
4. A gate on every rendered page forces the same flow for users who became logged in without an OTP (for example through the "Remember me" cookie).

More detail: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Emergency access (locked out or email not arriving)

Add this line to a file loaded at startup, then remove it once fixed:

```php
define('EMAIL_TWO_FACTOR_DISABLED', true);
```

- 8.x and 5.7: `application/bootstrap/app.php`
- 5.6: `config/site.php`

## Audit log

Dashboard > Reports > Logs, channel **Email Two Factor**. Events include `challenge_started`, `code_sent`,
`code_resent`, `code_send_failed`, `code_incorrect`, `code_expired`, `code_locked`, `lock_alert_sent`,
`ip_banned`, `login_completed`, `challenge_cancelled`, `user_enabled`, `user_disabled` and `settings_saved`.
The code itself is never logged.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| A ticked user signs in without an OTP | Global **Enabled** is unticked, or `EMAIL_TWO_FACTOR_DISABLED` is defined, or the user is not ticked. Check the red notice on the settings page and the log |
| Settings revert after saving (8.x) | Fixed in the Unreleased section of the [changelog](CHANGELOG.md): config keys must be `group.item` |
| "Only the Super Admin can change these settings" | Expected for any account other than user ID 1 |
| No email arrives | Check mail settings and the **Sent Emails** log; use **Send test email to myself**; check spam |
| Locked out | Use the emergency switch above |
| 5.6 only: nothing happens at login | `ENABLE_APPLICATION_EVENTS` is defined as false in the site config (default is true) |

## Uninstall

Uninstalling the package removes its single pages and settings and drops the `EmailTwoFactorUsers` table and its log entries.

## Uploading to a server

The package files live at the repository root. Copy the repository contents to `packages/email_two_factor/`
(do not upload `.git`, `.bak` files or this documentation if you prefer a minimal install).

## License

No license has been chosen yet. Add a `LICENSE` file before sharing this repository outside your organization.
