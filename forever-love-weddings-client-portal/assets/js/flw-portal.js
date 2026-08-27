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
})();
