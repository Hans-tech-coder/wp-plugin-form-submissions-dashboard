(function () {
	'use strict';

	var openModalCount = 0;
	var previousBodyOverflow = '';

	function lockBodyScroll() {
		if (openModalCount === 0) {
			previousBodyOverflow = document.body.style.overflow;
			document.body.style.overflow = 'hidden';
		}
		openModalCount += 1;
	}

	function unlockBodyScroll() {
		openModalCount = Math.max(0, openModalCount - 1);
		if (openModalCount === 0) {
			document.body.style.overflow = previousBodyOverflow;
		}
	}

	function openModal(modal, trigger) {
		if (!modal || modal.classList.contains('is-open')) {
			return;
		}

		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		modal._crcTrigger = trigger;
		lockBodyScroll();

		var closeButton = modal.querySelector('[data-crc-close-modal]');
		if (closeButton) {
			closeButton.focus();
		}
	}

	function closeModal(modal) {
		if (!modal || !modal.classList.contains('is-open')) {
			return;
		}

		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		unlockBodyScroll();

		if (modal._crcTrigger && typeof modal._crcTrigger.focus === 'function') {
			modal._crcTrigger.focus();
		}
	}

	function closeAllModals(scope) {
		scope.querySelectorAll('.crc-modal.is-open').forEach(closeModal);
	}

	function updateSelectAllState(dashboard) {
		var checkboxes = Array.prototype.slice.call(dashboard.querySelectorAll('input[name="submission_ids[]"]'));
		var selected = checkboxes.filter(function (checkbox) {
			return checkbox.checked;
		});

		dashboard.querySelectorAll('.crc-select-all').forEach(function (checkbox) {
			checkbox.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
			checkbox.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
		});
	}

	function initDashboard(dashboard) {
		dashboard.querySelectorAll('[data-crc-open-modal]').forEach(function (button) {
			button.addEventListener('click', function () {
				var id = button.getAttribute('data-crc-open-modal');
				openModal(document.getElementById(id), button);
			});
		});

		dashboard.querySelectorAll('[data-crc-close-modal]').forEach(function (button) {
			button.addEventListener('click', function () {
				closeModal(button.closest('.crc-modal'));
			});
		});

		dashboard.querySelectorAll('.crc-delete-form').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				if (!window.confirm('Delete this submission? This cannot be undone.')) {
					event.preventDefault();
				}
			});
		});

		dashboard.querySelectorAll('.crc-bulk-form').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				var action = form.querySelector('[name="crc_bulk_action"]');
				var selected = dashboard.querySelectorAll('input[name="submission_ids[]"]:checked');

				if (!action || !action.value || selected.length === 0) {
					event.preventDefault();
					return;
				}

				if (action.value === 'delete' && !window.confirm('Delete selected submissions? This cannot be undone.')) {
					event.preventDefault();
				}
			});
		});

		dashboard.querySelectorAll('.crc-select-all').forEach(function (checkbox) {
			checkbox.addEventListener('change', function () {
				dashboard.querySelectorAll('input[name="submission_ids[]"]').forEach(function (item) {
					item.checked = checkbox.checked;
				});
				updateSelectAllState(dashboard);
			});
		});

		dashboard.querySelectorAll('input[name="submission_ids[]"]').forEach(function (checkbox) {
			checkbox.addEventListener('change', function () {
				updateSelectAllState(dashboard);
			});
		});

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape') {
				closeAllModals(dashboard);
			}
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.crc-submissions-dashboard').forEach(initDashboard);
	});
})();
