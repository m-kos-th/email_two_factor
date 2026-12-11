<?php
defined('C5_EXECUTE') or die('Access Denied.');

/* Concrete CMS 8.x view of /two_factor_verify (the 5.6 view is two_factor_verify.php) */
$e = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
?>
<div id="etf-wrap">
	<div id="etf-box">
		<h1><?php echo t('Verify your identity'); ?></h1>

		<?php if (!empty($message)) { ?>
			<div class="etf-alert etf-alert-ok"><?php echo $e($message); ?></div>
		<?php } ?>

		<?php if (!empty($errors)) { ?>
			<div class="etf-alert etf-alert-error">
				<?php foreach ($errors as $err) { echo $e($err) . '<br />'; } ?>
			</div>
		<?php } ?>

		<?php if ($emailsDisabled) { ?>
			<div class="etf-alert etf-alert-warn"><?php echo t('Email sending is disabled, so the code cannot be sent. Please contact the site administrator.'); ?></div>
		<?php } elseif ($sendFailed) { ?>
			<div class="etf-alert etf-alert-warn"><?php echo t('The email could not be sent. Please click "Resend code" or contact the site administrator.'); ?></div>
		<?php } ?>

		<?php if ($locked) { ?>

			<div class="etf-alert etf-alert-error"><?php echo $e($lockedMessage); ?></div>
			<form method="post" action="<?php echo $view->action('cancel'); ?>">
				<?php $token->output('etf_cancel'); ?>
				<button type="submit" class="btn btn-primary primary etf-btn etf-btn-primary"><?php echo t('Back to sign in'); ?></button>
			</form>

		<?php } else { ?>

			<p>
				<?php echo t('We sent a %s-digit code to', (int) $codeLength); ?>
				<span class="etf-email"><?php echo $e($maskedEmail); ?></span><br />
				<?php echo t('The code is valid for %s minutes.', (int) $expireMinutes); ?>
			</p>

			<form method="post" action="<?php echo $view->action('verify'); ?>" autocomplete="off">
				<?php $token->output('etf_verify'); ?>
				<input id="etf-otp" type="text" name="otp" maxlength="<?php echo (int) $codeLength; ?>"
					inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" autofocus required
					placeholder="<?php echo str_repeat('•', (int) $codeLength); ?>" />
				<button type="submit" class="btn btn-primary primary etf-btn etf-btn-primary"><?php echo t('Verify'); ?></button>
			</form>

			<form method="post" action="<?php echo $view->action('resend'); ?>" id="etf-resend-form">
				<?php $token->output('etf_resend'); ?>
				<button type="submit" id="etf-resend" class="btn btn-default btn-secondary etf-btn etf-btn-light" data-wait="<?php echo (int) $resendWait; ?>"
					<?php echo ($resendWait > 0) ? 'disabled="disabled"' : ''; ?>>
					<?php echo t('Resend code'); ?><span id="etf-count"></span>
				</button>
			</form>

			<form method="post" action="<?php echo $view->action('cancel'); ?>">
				<?php $token->output('etf_cancel'); ?>
				<button type="submit" class="btn btn-default btn-secondary etf-btn etf-btn-light"><?php echo t('Cancel / back to sign in'); ?></button>
			</form>

			<div class="etf-small"><?php echo t('If you cannot find the email, please check your Spam / Junk folder.'); ?></div>

		<?php } ?>
	</div>
</div>
