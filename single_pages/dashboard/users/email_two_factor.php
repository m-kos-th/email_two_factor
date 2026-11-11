<?php
defined('C5_EXECUTE') or die('Access Denied.');
$form = Loader::helper('form');
$dh = Loader::helper('concrete/dashboard');
$esc = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
if (!empty($denied)) {
	echo $dh->getDashboardPaneHeaderWrapper(t('Email Two-Factor (OTP)'), false, 'span12', false);
	echo '<div class="ccm-pane-body"><div class="alert alert-error">' . t("Only the Super Admin (the 'admin' account, user ID 1) can change these settings.") . '</div></div>';
	echo $dh->getDashboardPaneFooterWrapper(false);
	return;
}
?>

<?php echo $dh->getDashboardPaneHeaderWrapper(t('Email Two-Factor (OTP)'), t('Email a one-time password (OTP) to users when they sign in. Enable it per user.'), 'span12', false); ?>

<div class="ccm-pane-body">

	<?php if ($globallyDisabledByConstant) { ?>
		<div class="alert alert-error"><?php echo t('OTP is switched off by EMAIL_TWO_FACTOR_DISABLED in config/site.php, so it currently has no effect on sign-in.'); ?></div>
	<?php } ?>
	<?php if ($emailsDisabled) { ?>
		<div class="alert alert-error"><?php echo t('ENABLE_EMAILS is turned off, so OTP emails cannot be sent. Do not enable OTP for real users until email sending is turned on.'); ?></div>
	<?php } ?>

	<h3><?php echo t('1) Settings'); ?></h3>
	<form method="post" action="<?php echo $this->action('save_settings'); ?>" class="form-horizontal">
		<?php $this->controller->token->output('etf_save_settings'); ?>
		<div class="control-group">
			<label class="control-label"><?php echo t('Enable OTP'); ?></label>
			<div class="controls">
				<label class="checkbox">
					<?php echo $form->checkbox('enabled', 1, $settings['enabled']); ?>
					<span><?php echo t('Enabled (if unchecked, everyone can sign in without an OTP)'); ?></span>
				</label>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="code_length"><?php echo t('Code length (digits)'); ?></label>
			<div class="controls">
				<?php echo $form->select('code_length', array(4 => 4, 5 => 5, 6 => 6, 7 => 7, 8 => 8), $settings['code_length'], array('style' => 'width:80px')); ?>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="expire_minutes"><?php echo t('Code lifetime (minutes)'); ?></label>
			<div class="controls">
				<?php echo $form->text('expire_minutes', $settings['expire_minutes'], array('style' => 'width:80px')); ?>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="max_attempts"><?php echo t('Max wrong attempts'); ?></label>
			<div class="controls">
				<?php echo $form->text('max_attempts', $settings['max_attempts'], array('style' => 'width:80px')); ?>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="resend_seconds"><?php echo t('Resend cooldown (seconds)'); ?></label>
			<div class="controls">
				<?php echo $form->text('resend_seconds', $settings['resend_seconds'], array('style' => 'width:80px')); ?>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label"><?php echo t('Lock alert email'); ?></label>
			<div class="controls">
				<label class="checkbox">
					<?php echo $form->checkbox('notify_on_lock', 1, $settings['notify_on_lock']); ?>
					<span><?php echo t('Email the account owner when their OTP step is locked after too many wrong codes'); ?></span>
				</label>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label"><?php echo t('IP ban'); ?></label>
			<div class="controls">
				<label class="checkbox">
					<?php echo $form->checkbox('count_ip_ban', 1, $settings['count_ip_ban']); ?>
					<span><?php echo t('Count wrong OTP codes as failed logins toward the site-wide IP ban'); ?></span>
				</label>
				<?php if (!$coreIpBanEnabled) { ?>
					<span class="help-block">
						<?php echo t('The site-wide IP ban is currently switched off, so this option has no effect yet. Enable it at'); ?>
						<a href="<?php echo $this->url('/dashboard/system/permissions/ip_blacklist'); ?>"><?php echo t('System &amp; Settings &gt; Permissions &amp; Access &gt; Banned IP Addresses'); ?></a>.
					</span>
				<?php } ?>
			</div>
		</div>
		<div class="control-group">
			<div class="controls">
				<button type="submit" class="btn btn-primary"><?php echo t('Save settings'); ?></button>
			</div>
		</div>
	</form>

	<form method="post" action="<?php echo $this->action('send_test'); ?>" style="margin-bottom:10px">
		<?php $this->controller->token->output('etf_send_test'); ?>
		<button type="submit" class="btn"><?php echo t('Send test email to myself'); ?></button>
		<span class="help-inline"><?php echo t('Confirm that the email arrives before enabling OTP for administrators.'); ?></span>
	</form>

	<hr />

	<h3><?php echo t('2) Choose which users must use OTP'); ?></h3>

	<form method="get" action="<?php echo $this->action(''); ?>" class="form-inline" style="margin-bottom:15px">
		<input type="text" name="q" value="<?php echo $esc($q); ?>" placeholder="<?php echo t('Search username / email'); ?>" />
		<label class="checkbox" style="margin:0 8px">
			<input type="checkbox" name="only" value="1" <?php echo $only ? 'checked="checked"' : ''; ?> />
			<?php echo t('Show only users with OTP enabled'); ?>
		</label>
		<button type="submit" class="btn"><?php echo t('Search'); ?></button>
		<?php if ($q !== '' || $only) { ?>
			<a href="<?php echo $this->action(''); ?>" class="btn btn-link"><?php echo t('Clear filter'); ?></a>
		<?php } ?>
	</form>

	<form method="post" action="<?php echo $this->action('save_users'); ?>">
		<?php $this->controller->token->output('etf_save_users'); ?>

		<?php if (count($users) > 0) { ?>
			<table class="table table-striped table-bordered">
				<thead>
					<tr>
						<th style="width:90px">
							<label class="checkbox" style="margin:0">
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
					$uid = intval($ui->getUserID());
					$last = $ui->getLastLogin();
					?>
					<tr>
						<td>
							<input type="hidden" name="shown[]" value="<?php echo $uid; ?>" />
							<input type="checkbox" class="etf-user" name="enabled[]" value="<?php echo $uid; ?>" <?php echo in_array($uid, $enabledIDs) ? 'checked="checked"' : ''; ?> />
						</td>
						<td>
							<?php echo $esc($ui->getUserName()); ?>
							<?php if ($uid == USER_SUPER_ID) { ?><span class="label label-important">admin</span><?php } ?>
							<?php if ($uid == $currentUID) { ?><span class="label">you</span><?php } ?>
						</td>
						<td><?php echo $esc($ui->getUserEmail()); ?></td>
						<td><?php echo $last ? date('Y-m-d H:i', $last) : '-'; ?></td>
					</tr>
				<?php } ?>
				</tbody>
			</table>

			<div class="pull-right muted" style="margin-bottom:10px">
				<?php echo t('%s user(s) have OTP enabled in total', count($enabledIDs)); ?>
			</div>
			<button type="submit" class="btn btn-primary"><?php echo t('Save selection (users on this page)'); ?></button>
		<?php } else { ?>
			<p><?php echo t('No users found.'); ?></p>
		<?php } ?>
	</form>

	<?php $ul->displayPagingV2(false, false, $pagingVars); ?>

	<hr />
	<h4><?php echo t('Notes'); ?></h4>
	<ul class="muted">
		<li><?php echo t('Users with OTP enabled cannot use "Remember me" to skip the OTP step.'); ?></li>
		<?php $etfSupport = include dirname(__FILE__) . '/../../../includes/supported_versions.php'; $etfCur = $etfSupport['current']; ?>
		<li><?php echo t('Supported versions: concrete5 5.6.x (PHP 5.3 to 5.6), concrete5 5.7.5 or newer (PHP 5.3.3 or newer) and Concrete CMS 8.x (PHP 7.1 or newer). Verified against 5.6.3.4, 5.7.5.13 (core source only) and 8.5.7. concrete5 5.7.0 to 5.7.4 are not supported and Concrete CMS 9.x has not been verified.'); ?></li>
		<li><?php echo t('This site: Concrete %s, PHP %s.', $esc($etfCur['app']), $esc($etfCur['php'])); ?> <?php echo $esc($etfCur['message']); ?></li>
		<li><?php echo t('Activity (codes sent, wrong codes, locks, IP bans, logins, changes to this page) is recorded in Dashboard > Reports > Logs under the type "Email Two Factor". The codes themselves are never logged.'); ?></li>
		<li><?php echo t('Emergency access (email not arriving / locked out): add this line to config/site.php to switch OTP off site-wide temporarily: define(\'EMAIL_TWO_FACTOR_DISABLED\', true);'); ?></li>
	</ul>

</div>

<script type="text/javascript">
$(function () {
	$('#etf-check-all').on('click', function () {
		$('.etf-user').prop('checked', this.checked);
	});
});
</script>

<?php echo $dh->getDashboardPaneFooterWrapper(false); ?>
