<?php
defined('C5_EXECUTE') or die('Access Denied.');

// Variables passed in: $uName, $code, $expireMinutes, $ip, $siteName, $isTest

$isTest = !empty($isTest);

$subject = ($isTest ? t('[TEST] ') : '') . t('Your login verification code - %s', $siteName);

$body = t("Hello %s,

Your one-time verification code for signing in to %s is:

    %s

%sThis code is valid for %s minutes and can be used only once.
Never share it with anyone, even if they claim to be site staff.

This sign-in attempt came from IP address: %s
If this was not you, please change your password immediately and contact the site administrator.
", $uName, $siteName, $code, ($isTest ? t('(This is a test email, not a real code.)') . "\n\n" : ''), $expireMinutes, $ip);

$bodyHTML = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;max-width:480px">'
	. ($isTest ? '<p style="color:#7a5a00"><b>' . t('(This is a test email, not a real code.)') . '</b></p>' : '')
	. '<p>' . t('Hello %s,', htmlspecialchars($uName, ENT_QUOTES, 'UTF-8')) . '</p>'
	. '<p>' . t('Your one-time verification code for signing in to %s is:', htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8')) . '</p>'
	. '<p style="font-size:30px;letter-spacing:8px;font-weight:bold;background:#f3f3f3;padding:14px 18px;text-align:center;border-radius:4px">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>'
	. '<p>' . t('This code is valid for %s minutes and can be used only once. Never share it with anyone.', htmlspecialchars($expireMinutes, ENT_QUOTES, 'UTF-8')) . '</p>'
	. '<p style="color:#777;font-size:12px">' . t('This sign-in attempt came from IP address: %s', htmlspecialchars($ip, ENT_QUOTES, 'UTF-8')) . '<br />'
	. t('If this was not you, please change your password immediately and contact the site administrator.') . '</p>'
	. '</div>';
