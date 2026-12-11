<?php
defined('C5_EXECUTE') or die('Access Denied.');

/* Concrete CMS 8.x / 9.x view of Dashboard > Users > Email Two-Factor (OTP) (the 5.6 view is email_two_factor.php) */
$esc = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
$token = $this->controller->token;
if (!empty($denied)) {
    echo '<div class="alert alert-danger">' . t("Only the Super Admin (the 'admin' account, user ID 1) can change these settings.") . '</div>';

    return;
}
?>

<?php if (!empty($compatProblems)) { ?>
	<?php
	$etfCritical = false;
	$etfNames = array();
	foreach ($compatProblems as $etfP) {
		$etfCritical = $etfCritical || $etfP['critical'];
		$etfNames[] = $etfP['feature'];
	}
	?>
	<div class="alert <?php echo $etfCritical ? 'alert-danger' : 'alert-warning'; ?>">
		<strong><?php echo t('Not supported yet on this Concrete version (%s)', $esc(defined('APP_VERSION') ? APP_VERSION : '?')); ?></strong><br />
		<?php echo t('These core features could not be found, probably because Concrete was upgraded and the API changed:'); ?>
		<?php echo $esc(implode(', ', $etfNames)); ?>.
		<?php echo $etfCritical
			? t('The OTP step is switched off until this is fixed; users sign in without an OTP.')
			: t('Only the related features are switched off; the OTP step itself still works.'); ?>
	</div>
<?php } ?>
<?php if (!empty($compatRuntimeError)) { ?>
	<div class="alert alert-warning">
		<strong><?php echo t('Not supported yet: a feature failed on this Concrete version and was skipped instead of showing an error.'); ?></strong><br />
		<code><?php echo $esc($compatRuntimeError['message']); ?></code><br />
		<small><?php echo t('Concrete %s, %s. Details are also in Dashboard > Reports > Logs (channel "email_two_factor").', $esc($compatRuntimeError['version']), $esc(date('Y-m-d H:i:s', (int) $compatRuntimeError['time']))); ?></small>
		<form method="post" action="<?php echo $view->action('clear_runtime_error'); ?>" style="margin-top:8px">
			<?php $token->output('etf_clear_runtime_error'); ?>
			<button type="submit" class="btn btn-default btn-secondary btn-sm"><?php echo t('Hide this notice'); ?></button>
		</form>
	</div>
<?php } ?>
<?php if (!empty($globallyDisabledByConstant)) { ?>
	<div class="alert alert-danger"><?php echo t('OTP is switched off by EMAIL_TWO_FACTOR_DISABLED, so it currently has no effect on sign-in.'); ?></div>
<?php } ?>
<?php if (!empty($emailsDisabled)) { ?>
	<div class="alert alert-danger"><?php echo t('Emails are turned off (concrete.email.enabled), so OTP emails cannot be sent. Do not enable OTP for real users until email sending is turned on.'); ?></div>
<?php } ?>

<h3><?php echo t('1) Settings'); ?></h3>
<?php if (empty($settings['enabled'])) { ?>
	<div class="alert alert-danger"><?php echo t('OTP is currently OFF for everyone: the "Enabled" box below is not ticked, so users selected in section 2 can still sign in without an OTP. Tick it and save.'); ?></div>
<?php } ?>

<form method="post" action="<?php echo $view->action('save_settings'); ?>">
	<?php $token->output('etf_save_settings'); ?>

	<div class="form-group">
		<div class="checkbox">
			<label>
				<?php echo $form->checkbox('enabled', 1, $settings['enabled']); ?>
				<?php echo t('Enabled (if unchecked, everyone can sign in without an OTP)'); ?>
			</label>
		</div>
	</div>
	<div class="form-group">
		<label class="control-label" for="code_length"><?php echo t('Code length (digits)'); ?></label>
		<?php echo $form->select('code_length', array(4 => 4, 5 => 5, 6 => 6, 7 => 7, 8 => 8), $settings['code_length'], array('style' => 'width:100px')); ?>
	</div>
	<div class="form-group">
		<label class="control-label" for="expire_minutes"><?php echo t('Code lifetime (minutes)'); ?></label>
		<?php echo $form->number('expire_minutes', $settings['expire_minutes'], array('style' => 'width:100px', 'min' => 1, 'max' => 60)); ?>
	</div>
	<div class="form-group">
		<label class="control-label" for="max_attempts"><?php echo t('Max wrong attempts'); ?></label>
		<?php echo $form->number('max_attempts', $settings['max_attempts'], array('style' => 'width:100px', 'min' => 1, 'max' => 10)); ?>
	</div>
	<div class="form-group">
		<label class="control-label" for="resend_seconds"><?php echo t('Resend cooldown (seconds)'); ?></label>
		<?php echo $form->number('resend_seconds', $settings['resend_seconds'], array('style' => 'width:100px', 'min' => 10, 'max' => 600)); ?>
	</div>
	<div class="form-group">
		<div class="checkbox">
			<label>
				<?php echo $form->checkbox('notify_on_lock', 1, $settings['notify_on_lock']); ?>
				<?php echo t('Email the account owner when their OTP step is locked after too many wrong codes'); ?>
			</label>
		</div>
	</div>
	<div class="form-group">
		<div class="checkbox">
			<label>
				<?php echo $form->checkbox('count_ip_ban', 1, $settings['count_ip_ban']); ?>
				<?php echo t('Count wrong OTP codes as failed logins toward the site-wide IP ban'); ?>
			</label>
		</div>
		<?php if (empty($coreIpBanEnabled)) { ?>
			<p class="help-block">
				<?php echo t('The site-wide IP ban is currently switched off, so this option has no effect yet. Enable it at'); ?>
				<a href="<?php echo $view->url('/dashboard/system/permissions/blacklist'); ?>"><?php echo t('System &amp; Settings &gt; Permissions &amp; Access &gt; Banned IP Addresses'); ?></a>.
			</p>
		<?php } ?>
	</div>
	<button type="submit" class="btn btn-primary"><?php echo t('Save settings'); ?></button>
</form>

<form method="post" action="<?php echo $view->action('send_test'); ?>" style="margin:15px 0 10px">
	<?php $token->output('etf_send_test'); ?>
	<button type="submit" class="btn btn-default btn-secondary"><?php echo t('Send test email to myself'); ?></button>
	<span class="help-inline text-muted"><?php echo t('Confirm that the email arrives before enabling OTP for administrators.'); ?></span>
</form>

<hr />

<h3><?php echo t('2) Choose which users must use OTP'); ?></h3>

<form method="get" action="<?php echo $view->url('/dashboard/users/email_two_factor'); ?>" class="form-inline" style="margin-bottom:15px">
	<input type="text" name="q" class="form-control" value="<?php echo $esc($q); ?>" placeholder="<?php echo t('Search username / email'); ?>" />
	<div class="checkbox" style="margin:0 8px">
		<label>
			<input type="checkbox" name="only" value="1" <?php echo $only ? 'checked="checked"' : ''; ?> />
			<?php echo t('Show only users with OTP enabled'); ?>
		</label>
	</div>
	<button type="submit" class="btn btn-default btn-secondary"><?php echo t('Search'); ?></button>
	<?php if ($q !== '' || $only) { ?>
		<a href="<?php echo $view->url('/dashboard/users/email_two_factor'); ?>" class="btn btn-link"><?php echo t('Clear filter'); ?></a>
	<?php } ?>
</form>

<form method="post" action="<?php echo $view->action('save_users'); ?>">
	<?php $token->output('etf_save_users'); ?>

	<?php if (count($users) > 0) { ?>
		<table class="table table-striped table-bordered">
			<thead>
				<tr>
					<th style="width:90px">
						<label style="margin:0">
							<input type="checkbox" id="etf-check-all" /> <?php echo t('OTP'); ?>
						</label>
					</th>
					<th><?php echo t('Username'); ?></th>
					<th><?php echo t('Email'); ?></th>
					<th><?php echo t('Last login'); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ($users as $ui) {
				$uid = (int) $ui->getUserID();
				$last = $ui->getLastLogin();
				?>
				<tr>
					<td>
						<input type="hidden" name="shown[]" value="<?php echo $uid; ?>" />
						<input type="checkbox" class="etf-user" name="enabled[]" value="<?php echo $uid; ?>" <?php echo in_array($uid, $enabledIDs) ? 'checked="checked"' : ''; ?> />
					</td>
					<td>
						<?php echo $esc($ui->getUserName()); ?>
						<?php if ($uid == USER_SUPER_ID) { ?><span class="label label-danger">admin</span><?php } ?>
						<?php if ($uid == $currentUID) { ?><span class="label label-default">you</span><?php } ?>
					</td>
					<td><?php echo $esc($ui->getUserEmail()); ?></td>
					<td><?php echo $last ? date('Y-m-d H:i', $last) : '-'; ?></td>
				</tr>
			<?php } ?>
			</tbody>
		</table>

		<p class="text-muted text-right">
			<?php echo t('%s user(s) have OTP enabled in total', count($enabledIDs)); ?>
		</p>
		<button type="submit" class="btn btn-primary"><?php echo t('Save selection (users on this page)'); ?></button>
	<?php } else { ?>
		<p><?php echo t('No users found.'); ?></p>
	<?php } ?>
</form>

<?php if (isset($pagination) && $pagination->haveToPaginate()) { ?>
	<div style="margin-top:15px"><?php echo $pagination->renderDefaultView(); ?></div>
<?php } ?>

<hr />
<h4><?php echo t('Notes'); ?></h4>
<ul class="text-muted">
	<li><?php echo t('Users with OTP enabled cannot use "Remember me" to skip the OTP step.'); ?></li>
	<?php $etfSupport = include dirname(__FILE__) . '/../../../includes/supported_versions.php'; $etfCur = $etfSupport['current']; ?>
	<li><?php echo t('Supported versions: concrete5 5.6.x (PHP 5.3 to 5.6), Concrete CMS 8.x (PHP 7.1 or newer) and Concrete CMS 9.x (PHP 7.3 or newer). Verified against 5.6.3.4 and 8.5.7; 9.x runs in compatibility mode, so anything that is not available there is shown as "not supported yet" instead of an error. concrete5 5.7.x is not supported.'); ?></li>
	<li><?php echo t('This site: Concrete %s, PHP %s.', $esc($etfCur['app']), $esc($etfCur['php'])); ?> <?php echo $esc($etfCur['message']); ?></li>
	<li><?php echo t('Activity (codes sent, wrong codes, locks, IP bans, logins, changes to this page) is recorded in Dashboard > Reports > Logs under the channel "email_two_factor". The codes themselves are never logged.'); ?></li>
	<li><?php echo t('Emergency access (email not arriving / locked out): add this line to application/bootstrap/app.php (or any file loaded at startup) to switch OTP off site-wide temporarily: define(\'EMAIL_TWO_FACTOR_DISABLED\', true);'); ?></li>
</ul>

<script type="text/javascript">
$(function () {
	$('#etf-check-all').on('click', function () {
		$('.etf-user').prop('checked', this.checked);
	});
});
</script>
