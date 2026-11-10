<?php
defined('C5_EXECUTE') or die('Access Denied.');

// Variables passed in: $uName, $attempts, $ip, $userAgent, $time, $siteName

$subject = t('Security alert: incorrect verification codes - %s', $siteName);

$body = t("Hello %s,

Someone entered an incorrect one-time verification code %s times while signing in to your account on %s. The code was cancelled and the sign-in was blocked.

Time: %s
IP address: %s
Browser: %s

If this was you, you can simply sign in again.
If it was not you, your password may be known to someone else. Please change your password immediately and contact the site administrator.
", $uName, $attempts, $siteName, $time, $ip, $userAgent);

$bodyHTML = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;max-width:480px">'
	. '<p>' . t('Hello %s,', htmlspecialchars($uName, ENT_QUOTES, 'UTF-8')) . '</p>'
	. '<p>' . t('Someone entered an incorrect one-time verification code %s times while signing in to your account on %s. The code was cancelled and the sign-in was blocked.', htmlspecialchars($attempts, ENT_QUOTES, 'UTF-8'), htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8')) . '</p>'
	. '<table style="font-size:13px;color:#444;margin:10px 0">'
	. '<tr><td style="padding-right:12px">' . t('Time') . '</td><td>' . htmlspecialchars($time, ENT_QUOTES, 'UTF-8') . '</td></tr>'
	. '<tr><td style="padding-right:12px">' . t('IP address') . '</td><td>' . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . '</td></tr>'
	. '<tr><td style="padding-right:12px">' . t('Browser') . '</td><td>' . htmlspecialchars($userAgent, ENT_QUOTES, 'UTF-8') . '</td></tr>'
	. '</table>'
	. '<p>' . t('If this was you, you can simply sign in again.') . '</p>'
	. '<p><b>' . t('If it was not you, your password may be known to someone else. Please change your password immediately and contact the site administrator.') . '</b></p>'
	. '</div>';
