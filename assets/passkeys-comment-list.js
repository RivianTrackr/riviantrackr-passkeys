/**
 * RivianTrackr Passkeys — comment list folding.
 *
 * The server prints every comment. Threads past the first few and replies
 * past the first two carry .is-folded, which only hides them once this
 * section has .is-js (an inline script adds it before the list paints, and
 * this file adds it again in case that one was stripped). This script:
 * - "Show more comments" unfolds the next batch of threads and updates the
 *   count, then hides itself when none are left;
 * - "Show N more replies" unfolds a thread's replies, and folds them back;
 * - a link to a folded comment (#comment-123, as WordPress uses after
 *   posting) unfolds what hides it and scrolls to it.
 */
(function () {
	'use strict';

	var root = document.querySelector('[data-rtpk-comments]');
	if (!root) {
		return;
	}
	root.classList.add('is-js');

	var cfg = window.rtpkComments || {};
	var step = cfg.step || 10;
	var forms = cfg.threads || ['%d thread', '%d threads'];
	var fewer = cfg.fewer || 'Show fewer replies';
	var moreButton = root.querySelector('[data-rtpk-more]');

	function foldedThreads() {
		return root.querySelectorAll('[data-rtpk-thread].is-folded');
	}

	function updateMore() {
		if (!moreButton) {
			return;
		}
		var left = foldedThreads().length;
		if (!left) {
			moreButton.parentNode.hidden = true;
			return;
		}
		var count = moreButton.querySelector('[data-rtpk-more-count]');
		if (count) {
			count.textContent = (left === 1 ? forms[0] : forms[1]).replace('%d', String(left));
		}
	}

	function setReplies(button, open) {
		var box = button.parentNode;
		var items = box.children;
		for (var i = 0; i < items.length; i++) {
			var item = items[i];
			if (!item.classList.contains('rtpk-c')) {
				continue;
			}
			if (open && item.classList.contains('is-folded')) {
				item.classList.remove('is-folded');
				item.setAttribute('data-rtpk-fold', '');
			} else if (!open && item.hasAttribute('data-rtpk-fold')) {
				item.classList.add('is-folded');
			}
		}
		button.setAttribute('aria-expanded', open ? 'true' : 'false');
		var label = button.querySelector('[data-rtpk-label]');
		if (label) {
			label.textContent = open ? fewer : button.getAttribute('data-label');
		}
	}

	if (moreButton) {
		moreButton.addEventListener('click', function () {
			var list = foldedThreads();
			var first = list[0];
			for (var i = 0; i < list.length && i < step; i++) {
				list[i].classList.remove('is-folded');
			}
			updateMore();
			// Keep keyboard users where the new comments start.
			var target = first && first.querySelector('.rtpk-c__date');
			if (target) {
				target.focus({ preventScroll: true });
			}
		});
	}

	root.addEventListener('click', function (event) {
		var button = event.target && event.target.closest ? event.target.closest('[data-rtpk-replies]') : null;
		if (button && root.contains(button)) {
			setReplies(button, button.getAttribute('aria-expanded') !== 'true');
		}
	});

	function reveal(id) {
		var el = id ? document.getElementById(id) : null;
		if (!el || !root.contains(el) || !el.classList.contains('rtpk-c')) {
			return;
		}
		var thread = el.closest('[data-rtpk-thread]');
		if (thread && thread.classList.contains('is-folded')) {
			var all = root.querySelectorAll('[data-rtpk-thread]');
			for (var i = 0; i < all.length; i++) {
				all[i].classList.remove('is-folded');
				if (all[i] === thread) {
					break;
				}
			}
			updateMore();
		}
		if (el.classList.contains('is-folded') && thread) {
			var button = thread.querySelector('[data-rtpk-replies]');
			if (button) {
				setReplies(button, true);
			}
		}
		if (el.scrollIntoView) {
			el.scrollIntoView();
		}
	}

	var hash = '';
	try {
		hash = decodeURIComponent(window.location.hash.slice(1));
	} catch (e) {
		hash = '';
	}
	if (/^comment-\d+$/.test(hash)) {
		reveal(hash);
	}
	window.addEventListener('hashchange', function () {
		var id = window.location.hash.slice(1);
		if (/^comment-\d+$/.test(id)) {
			reveal(id);
		}
	});
})();
