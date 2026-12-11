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
<?php
$etfSupport = include dirname(__FILE__) . '/../../../includes/supported_versions.php';
$etfCur = $etfSupport['current'];
$etfStateLabel = array(
	'ok' => '&#10003; ' . t('Supported'),
	'warn' => '&#9888; ' . t('Compatibility mode'),
	'bad' => '&#10005; ' . t('Not supported')
);
$etfState = isset($etfStateLabel[$etfCur['state']]) ? $etfCur['state'] : 'bad';
?>
<style>
	.etf-notes { margin-bottom: 20px; }
	.etf-notes h4 { margin-top: 0; }
	.etf-notes .etf-site { border-left: 5px solid; border-radius: 4px; padding: 12px 15px; margin-bottom: 18px; }
	.etf-notes .etf-site strong { font-size: 15px; }
	.etf-notes .etf-ok { background: #e8f6ec; border-color: #2e9e4f; color: #1d6b34; }
	.etf-notes .etf-warn { background: #fff6e0; border-color: #e0a100; color: #7a5600; }
	.etf-notes .etf-bad { background: #fdeaea; border-color: #d33c3c; color: #8f2222; }
	.etf-notes .etf-pill { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; white-space: nowrap; }
	.etf-notes .etf-pill.etf-ok { background: #2e9e4f; color: #fff; }
	.etf-notes .etf-pill.etf-warn { background: #e0a100; color: #fff; }
	.etf-notes .etf-pill.etf-bad { background: #d33c3c; color: #fff; }
	.etf-notes table.etf-versions { width: 100%; max-width: 900px; margin-bottom: 18px; }
	.etf-notes table.etf-versions td, .etf-notes table.etf-versions th { padding: 8px 10px; vertical-align: middle; border-bottom: 1px solid #e5e5e5; }
	.etf-notes table.etf-versions th { text-align: left; }
	.etf-notes table.etf-versions td:nth-child(2) { white-space: nowrap; }
	.etf-notes table.etf-versions tr.etf-current td { background: #eef4ff; font-weight: bold; }
	.etf-notes .etf-here { font-size: 11px; color: #2f6fdb; margin-left: 6px; }
	.etf-notes .etf-tips { list-style: none; padding: 0; margin: 0; max-width: 900px; }
	.etf-notes .etf-tips li { display: flex; gap: 10px; padding: 10px 12px; margin-bottom: 8px; background: #f7f7f7; border-radius: 4px; }
	.etf-notes .etf-tips .etf-ico { flex: 0 0 22px; font-size: 16px; line-height: 1.3; text-align: center; }
	.etf-notes .etf-tips li.etf-emergency { background: #fdeaea; }
	.etf-notes code { white-space: normal; word-break: break-all; }
</style>

<div class="etf-notes">
	<h4><?php echo t('Notes'); ?></h4>

	<div class="etf-site etf-<?php echo $etfState; ?>">
		<strong><?php echo t('This site'); ?>: Concrete <?php echo $esc($etfCur['app']); ?> &middot; PHP <?php echo $esc($etfCur['php']); ?></strong>
		&nbsp;<span class="etf-pill etf-<?php echo $etfState; ?>"><?php echo $etfStateLabel[$etfState]; ?></span><br />
		<?php echo $esc($etfCur['message']); ?>
	</div>

	<h5><strong><?php echo t('Supported versions'); ?></strong></h5>
	<table class="etf-versions">
		<thead>
			<tr>
				<th><?php echo t('Concrete'); ?></th>
				<th><?php echo t('PHP'); ?></th>
				<th><?php echo t('Status'); ?></th>
				<th><?php echo t('Details'); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($etfSupport['versions'] as $etfV) { ?>
				<tr class="<?php echo ($etfV['key'] === $etfCur['row']) ? 'etf-current' : ''; ?>">
					<td>
						<?php echo $esc($etfV['label']); ?>
						<?php if ($etfV['key'] === $etfCur['row']) { ?><span class="etf-here">&#9664; <?php echo t('this site'); ?></span><?php } ?>
					</td>
					<td><?php echo $esc($etfV['php']); ?></td>
					<td><span class="etf-pill etf-<?php echo $esc($etfV['state']); ?>"><?php echo $etfStateLabel[$etfV['state']]; ?></span></td>
					<td class="text-muted"><?php echo $esc($etfV['note']); ?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>

	<ul class="etf-tips">
		<li>
			<span class="etf-ico">&#128274;</span>
			<span><?php echo t('Users with OTP enabled cannot use "Remember me" to skip the OTP step.'); ?></span>
		</li>
		<li>
			<span class="etf-ico">&#128203;</span>
			<span><?php echo t('Activity (codes sent, wrong codes, locks, IP bans, logins, changes to this page) is recorded in <strong>Dashboard &gt; Reports &gt; Logs</strong> under the channel %s. The codes themselves are never logged.', '<code>email_two_factor</code>'); ?></span>
		</li>
		<li class="etf-emergency">
			<span class="etf-ico">&#128680;</span>
			<span>
				<strong><?php echo t('Emergency access (email not arriving / locked out)'); ?></strong><br />
				<?php echo t('Add this line to %s (or any file loaded at startup) to switch OTP off site-wide temporarily:', '<code>application/bootstrap/app.php</code>'); ?><br />
				<code>define('EMAIL_TWO_FACTOR_DISABLED', true);</code>
			</span>
		</li>
	</ul>
</div>

<script type="text/javascript">
$(function () {
	$('#etf-check-all').on('click', function () {
		$('.etf-user').prop('checked', this.checked);
	});
});
</script>
