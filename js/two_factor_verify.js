/* Email Two-Factor (OTP) - resend cooldown countdown */
(function () {
	var btn = document.getElementById('etf-resend');
	var label = document.getElementById('etf-count');
	if (!btn) { return; }
	var wait = parseInt(btn.getAttribute('data-wait'), 10) || 0;
	function tick() {
		if (wait > 0) {
			label.innerHTML = ' (' + wait + ')';
			btn.disabled = true;
			wait--;
			setTimeout(tick, 1000);
		} else {
			label.innerHTML = '';
			btn.disabled = false;
		}
	}
	tick();
})();
