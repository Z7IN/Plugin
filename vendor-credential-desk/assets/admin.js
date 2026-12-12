(function () {
	'use strict';
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || !form.querySelector('input[name="vcd_action"]')) {
			return;
		}
		var action = form.querySelector('input[name="vcd_action"]').value;
		if (action !== 'send_request') {
			return;
		}
		var pauseWarning = form.getAttribute('data-paused-warning');
		if (pauseWarning && !window.confirm(pauseWarning)) {
			event.preventDefault();
		}
	});
}());
