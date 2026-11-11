<?php
defined('C5_EXECUTE') or die('Access Denied.');

/**
 * Status of the site that runs this package (Concrete and PHP version against the supported versions).
 * Used by the 5.6 and 8.x Dashboard views for the "Notes" text (PHP 5.3 compatible syntax).
 *
 * Supported: concrete5 5.6.x (PHP 5.3+), concrete5 5.7.5+ (PHP 5.3.3+), Concrete CMS 8.x (PHP 7.1+).
 * Not supported: concrete5 5.7.0 - 5.7.4. Not verified: Concrete CMS 9.x.
 * Keep this in sync with the compatibility table in README.md and the text in the views.
 *
 * Returns array('current' => array('app', 'php', 'state' => ok|warn|bad, 'message'))
 */

$etfAppVersion = defined('APP_VERSION') ? (string) APP_VERSION : '';
$etfPhpVersion = PHP_VERSION;

$etfState = 'bad';
$etfMessage = t('This Concrete version is not supported by this package.');

if ($etfAppVersion === '') {
	$etfMessage = t('The Concrete version could not be detected.');
} elseif (version_compare($etfAppVersion, '5.6.0', '<')) {
	$etfMessage = t('This Concrete version is older than 5.6 and is not supported by this package.');
} elseif (version_compare($etfAppVersion, '5.7.0', '<')) {
	if (version_compare($etfPhpVersion, '5.3.0', '<')) {
		$etfMessage = t('PHP %s is too old: concrete5 5.6 needs PHP 5.3 or newer for this package.', $etfPhpVersion);
	} else {
		$etfState = 'ok';
		$etfMessage = version_compare($etfAppVersion, '5.6.3.4', '==')
			? t('This is a supported combination.')
			: t('Supported (5.6.x). Verified against 5.6.3.4; other 5.6 releases are expected to work.');
	}
} elseif (version_compare($etfAppVersion, '5.7.5', '<')) {
	$etfMessage = t('concrete5 5.7.0 to 5.7.4 are not supported by this package. Upgrade to 5.7.5 or newer, or use 5.6.x or Concrete CMS 8.x.');
} elseif (version_compare($etfAppVersion, '8.0.0', '<')) {
	if (version_compare($etfPhpVersion, '5.3.3', '<')) {
		$etfMessage = t('PHP %s is too old: concrete5 5.7 needs PHP 5.3.3 or newer for this package.', $etfPhpVersion);
	} else {
		$etfState = 'ok';
		$etfMessage = version_compare($etfAppVersion, '5.7.5.13', '==')
			? t('Supported (5.7.5.13). Checked against the core source; a live test on a 5.7 site is still pending.')
			: t('Supported (5.7.5 or newer). Checked against the 5.7.5.13 core source; other 5.7.5+ releases are expected to work but have not been tested individually.');
	}
} elseif (version_compare($etfAppVersion, '9.0.0', '<')) {
	if (version_compare($etfPhpVersion, '7.1.0', '<')) {
		$etfMessage = t('PHP %s is too old: Concrete CMS 8.x needs PHP 7.1 or newer for this package.', $etfPhpVersion);
	} else {
		$etfState = 'ok';
		$etfMessage = version_compare($etfAppVersion, '8.5.7', '==')
			? t('This is a supported combination.')
			: t('Supported (8.x). Verified against 8.5.7; other 8.x releases are expected to work but have not been tested individually.');
	}
} else {
	$etfState = 'warn';
	$etfMessage = t('Concrete CMS 9.x has not been verified with this package. Test it on a staging site first.');
}

return array(
	'current' => array(
		'app' => $etfAppVersion,
		'php' => $etfPhpVersion,
		'state' => $etfState,
		'message' => $etfMessage
	)
);
