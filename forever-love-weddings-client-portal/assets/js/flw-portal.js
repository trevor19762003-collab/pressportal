(function () {
	'use strict';

	var portal = document.getElementById('flw-client-portal');
	if (!portal) {
		return;
	}

	var forms = portal.querySelectorAll('form');
	Array.prototype.forEach.call(forms, function (form) {
		form.addEventListener('submit', function () {
			var button = form.querySelector('button[type="submit"]');
			if (button && !button.disabled) {
				button.disabled = true;
				button.classList.add('is-submitting');
			}
		});
	});

	var thread = portal.querySelector('.flw-thread');
	if (thread) {
		thread.scrollTop = thread.scrollHeight;
	}

	if (window.location.search.indexOf('flw_notice=message_sent') !== -1) {
		var messages = document.getElementById('flw-messages');
		if (messages && typeof messages.scrollIntoView === 'function') {
			messages.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}
	}
})();
