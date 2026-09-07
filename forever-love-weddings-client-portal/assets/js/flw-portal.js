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
				button.classList.add('is-submitting');
				// Defer disabling until after the browser has built the form's
				// submission entry list. A submit button disabled synchronously
				// inside the 'submit' handler is omitted from the POST, which
				// would drop the flw_complete_task / flw_send_client_message flag
				// the server relies on to process the request.
				window.setTimeout(function () {
					button.disabled = true;
				}, 0);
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
