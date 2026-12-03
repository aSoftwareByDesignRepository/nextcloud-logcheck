(function () {
	'use strict';

	// Errors persist until dismissed (design-system §3.10/§13.3): long
	// business-rule explanations are unreadable inside a fixed timer.
	var DURATIONS = { success: 4000, warn: 5000, error: 0 };

	function live(id, text) {
		var el = document.getElementById(id);
		if (el) {
			el.textContent = text;
		}
	}

	function ensureContainer() {
		var c = document.getElementById('lck-toasts');
		if (!c) {
			c = document.createElement('div');
			c.id = 'lck-toasts';
			c.className = 'lck-toasts';
			document.body.appendChild(c);
		}
		return c;
	}


	function armDismiss(el, kind) {
		if (!DURATIONS[kind]) {
			return;
		}
		el._lckDismissTimer = window.setTimeout(function () {
			if (el.parentNode) {
				el.parentNode.removeChild(el);
			}
		}, DURATIONS[kind]);
	}

	/**
	 * Dedup on kind+text with timer reset: an identical toast already showing
	 * gets its dismiss timer reset instead of stacking a duplicate (rapid
	 * retries, repeated API failures).
	 */
	function show(kind, regionId, message) {
		live(regionId, message);
		var container = ensureContainer();
		var dedupKey = kind + '|' + String(message);
		var existing = typeof container.querySelectorAll === 'function'
			? container.querySelectorAll('.lck-toast[data-lck-toast-key]')
			: Array.prototype.slice.call(container.childNodes || []);
		for (var i = 0; i < existing.length; i++) {
			var prev = existing[i];
			var prevKey = typeof prev.getAttribute === 'function'
				? prev.getAttribute('data-lck-toast-key')
				: prev._lckToastKey;
			if (prevKey === dedupKey || prev._lckToastKey === dedupKey) {
				if (prev._lckDismissTimer) {
					window.clearTimeout(prev._lckDismissTimer);
				}
				armDismiss(prev, kind);
				return;
			}
		}
		var toast = document.createElement('div');
		toast.className = 'lck-toast lck-toast--' + kind;
		toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');
		toast.setAttribute('data-lck-toast-key', dedupKey);
		toast._lckToastKey = dedupKey;
		var text = document.createElement('span');
		text.className = 'lck-toast__text';
		text.textContent = String(message);
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'lck-toast__close';
		close.setAttribute('aria-label', t('logcheck', 'Dismiss'));
		close.textContent = '✕';
		close.addEventListener('click', function () {
			if (toast._lckDismissTimer) {
				window.clearTimeout(toast._lckDismissTimer);
			}
			toast.remove();
		});
		toast.appendChild(text);
		if (kind === 'error') {
			// Family contract (_shared/app-feedback): error toasts offer a
			// "Report this problem" mailto next to the message.
			try {
				var feedback = window.SbdAppFeedback;
				if (feedback && typeof feedback.buildMailto === 'function') {
					var link = document.createElement('a');
					link.className = 'lck-toast__feedback';
					link.href = feedback.buildMailto('problem', {});
					link.textContent = t('logcheck', 'Report this problem');
					toast.appendChild(link);
				}
			} catch (e) { /* never break the toast */ }
		}
		toast.appendChild(close);
		container.appendChild(toast);
		armDismiss(toast, kind);
	}

	window.LogCheckToasts = {
		success: function (message) {
			show('success', 'lck-live-region', message);
		},
		warn: function (message) {
			show('warn', 'lck-live-region', message);
		},
		error: function (message) {
			show('error', 'lck-alert-region', message);
		},
		// Back-compat aliases (contractcheck-era call sites).
		showSuccess: function (message) {
			show('success', 'lck-live-region', message);
		},
		showError: function (message) {
			show('error', 'lck-alert-region', message);
		}
	};
})();
