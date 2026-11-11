# Security

## Reporting a vulnerability

Please report security problems privately to the package maintainer instead of opening a public issue.
Include the Concrete version, PHP version, steps to reproduce and the expected impact.

## Design summary

- The OTP is generated with `random_bytes` (8.x) with rejection sampling to avoid modulo bias, and stored only as `HMAC-SHA256(code, salt|uID)` in the server-side session. It is compared with `hash_equals` where available.
- The code is single use, expires (default 10 minutes), and the OTP step locks after the configured number of wrong attempts (default 5).
- Resends are rate limited (cooldown plus at most 10 per login). Wrong codes can count toward the core failed-login IP ban.
- The authenticated session is dropped before the OTP is requested and recreated only after the code is verified. "Remember me" tokens are revoked for users who require 2FA, and a page-level gate stops cookie logins that skipped the OTP.
- Every state-changing form carries a CSRF token, except the "Cancel / back to sign in" button on the OTP page (it only discards the pending OTP step). All output is escaped. All SQL uses bound parameters. The post-login redirect only targets existing internal pages.
- Settings and the user selection are restricted to the Super Admin (user ID 1).
- The code is never written to logs.

## Known limitations

- **Fail-open design:** if the package files are incomplete, or the `EmailTwoFactorUsers` table cannot be read, the gate does not block the site, so a package fault cannot lock everyone out. The failure is logged where possible.
- **Email is the second factor.** Anyone who controls the mailbox can pass the OTP step. Use accounts with their own protected mailboxes.
- **Global switch:** when **Enabled** is off, or `EMAIL_TWO_FACTOR_DISABLED` is defined, nobody is asked for an OTP. Treat write access to site config files as privileged.
- **5.7 and 8.x:** the page-level gate runs when a page is rendered. Pure JSON or route endpoints that render no page are not gated.
- **5.7 and 8.x:** the core `User::persist()` does not regenerate the session ID after login (same as the core login). 5.6 regenerates it in `loginByUserID`.
- Shared office IPs: with the IP ban option on, one banned IP affects everyone behind it.
- Not an independent security audit. The code has been reviewed manually, and checked against the 5.6.3.4, 5.7.5.13 and 8.5.7 core sources (5.7 not yet tested on a live site).
