(function () {
	'use strict';
	const dialog = document.getElementById('fdm-deactivate-survey-restaurant-menu');
	if (!dialog || typeof dialog.showModal !== 'function') return;
	const deactivate = document.getElementById('fdm-feedback-deactivate');
	const reason = document.getElementById('fdm-feedback-reason');
	const details = document.getElementById('fdm-feedback-text');
	const preview = document.getElementById('fdm-feedback-preview');
	let opener;

	document.querySelectorAll('#the-list [data-plugin] span.deactivate a').forEach(function (link) {
		// WordPress may use the display name as the row slug when update metadata is absent.
		if (link.closest('[data-plugin]').dataset.plugin !== dialog.dataset.plugin) return;
		link.addEventListener('click', function (event) {
			if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.defaultPrevented) return;
			try {
				deactivate.href = link.href;
				dialog.showModal();
			} catch (error) {
				return; // Preserve WordPress's original deactivation when a dialog cannot open.
			}
			event.preventDefault();
			opener = link;
		});
	});
	document.getElementById('fdm-feedback-copy').addEventListener('click', function () {
		preview.value = ['Five Star Restaurant Menu', reason.value ? reason.options[reason.selectedIndex].text : '', details.value.trim()].filter(Boolean).join('\n');
		document.getElementById('fdm-feedback-preview-wrap').hidden = false;
		preview.focus();
		preview.select();
	});
	dialog.addEventListener('close', function () {
		dialog.querySelector('form').reset();
		document.getElementById('fdm-feedback-preview-wrap').hidden = true;
		if (opener) opener.focus();
	});
}());
