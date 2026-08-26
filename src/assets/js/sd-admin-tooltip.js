/**
 * Shared admin tooltip engine.
 *
 * Why this exists instead of a CSS ::after tooltip:
 *
 *   1. A position:absolute pseudo-element is part of its scroll container's
 *      layout, so a tooltip overhanging the edge of the logs table (which is
 *      overflow-x: auto) adds to that container's scroll width — merely
 *      hovering a cell produced a horizontal scrollbar.
 *   2. The same pseudo-element is clipped by any ancestor that hides its
 *      overflow, which is why the settings tooltip was cut off at the top of
 *      the content column.
 *
 * Both problems are unsolvable in pure CSS, because the element cannot escape
 * its container while remaining positioned relative to its trigger. This
 * engine renders a single position:fixed bubble attached to <body>: it is
 * outside every scroll container and every overflow clip, and it is clamped
 * to the viewport so it can never extend the page either.
 *
 * The markup contract is unchanged: any element carrying data-sd-tooltip gets
 * a tooltip. Listeners are delegated from the document, so AJAX-replaced
 * panels and table rows work with no rebinding.
 */
(function () {
	'use strict';

	var MARGIN = 8;      // Minimum gap to the viewport edge.
	var OFFSET = 8;      // Gap between the trigger and the bubble.
	var ARROW = 6;       // Arrow half-width, must match the CSS.

	var bubble = null;
	var arrow = null;
	var activeTrigger = null;

	/*
	 * Marker class: the CSS keeps a ::after fallback for the no-JavaScript
	 * case, and this class switches it off so the two never render together.
	 */
	document.documentElement.classList.add('sd-tooltip-js');

	function ensureBubble() {
		if (bubble) {
			return bubble;
		}

		bubble = document.createElement('div');
		bubble.className = 'sd-tooltip-bubble';
		bubble.setAttribute('role', 'tooltip');
		bubble.hidden = true;

		var text = document.createElement('span');
		text.className = 'sd-tooltip-bubble__text';
		bubble.appendChild(text);

		arrow = document.createElement('span');
		arrow.className = 'sd-tooltip-bubble__arrow';
		bubble.appendChild(arrow);

		document.body.appendChild(bubble);

		return bubble;
	}

	function hide() {
		if (!bubble || bubble.hidden) {
			return;
		}

		bubble.hidden = true;
		bubble.classList.remove('is-below');
		activeTrigger = null;
	}

	function show(trigger) {
		var message = trigger.getAttribute('data-sd-tooltip');

		if (!message) {
			return;
		}

		var el = ensureBubble();
		activeTrigger = trigger;

		el.querySelector('.sd-tooltip-bubble__text').textContent = message;

		/*
		 * Reset before measuring: the bubble must be laid out at its natural
		 * size (capped by the CSS max-width) before we can read its box.
		 */
		el.hidden = false;
		el.classList.remove('is-below');
		el.style.left = '0px';
		el.style.top = '0px';

		var rect = trigger.getBoundingClientRect();
		var box = el.getBoundingClientRect();
		var viewportWidth = document.documentElement.clientWidth;
		var viewportHeight = document.documentElement.clientHeight;

		// Preferred: centred above the trigger.
		var left = rect.left + (rect.width / 2) - (box.width / 2);
		var top = rect.top - box.height - OFFSET;

		// Clamp horizontally so the bubble always stays fully on screen and
		// can never push the viewport wider.
		var maxLeft = viewportWidth - box.width - MARGIN;
		if (left > maxLeft) {
			left = maxLeft;
		}
		if (left < MARGIN) {
			left = MARGIN;
		}

		// Flip below when there is not enough room above.
		if (top < MARGIN) {
			top = rect.bottom + OFFSET;
			el.classList.add('is-below');
		}

		// Last resort: keep it on screen vertically too.
		if (top + box.height > viewportHeight - MARGIN) {
			top = Math.max(MARGIN, viewportHeight - box.height - MARGIN);
		}

		el.style.left = Math.round(left) + 'px';
		el.style.top = Math.round(top) + 'px';

		/*
		 * Point the arrow at the trigger's centre. After clamping, that
		 * centre is no longer the middle of the bubble, so the arrow is
		 * positioned independently and kept inside the bubble's rounded
		 * corners.
		 */
		var arrowLeft = rect.left + (rect.width / 2) - left;
		var arrowMin = ARROW + 4;
		var arrowMax = box.width - ARROW - 4;

		if (arrowLeft < arrowMin) {
			arrowLeft = arrowMin;
		}
		if (arrowLeft > arrowMax) {
			arrowLeft = arrowMax;
		}

		arrow.style.left = Math.round(arrowLeft) + 'px';
	}

	function triggerFrom(target) {
		if (!target || typeof target.closest !== 'function') {
			return null;
		}

		return target.closest('[data-sd-tooltip]');
	}

	document.addEventListener('mouseover', function (event) {
		var trigger = triggerFrom(event.target);

		if (trigger && trigger !== activeTrigger) {
			show(trigger);
		}
	});

	document.addEventListener('mouseout', function (event) {
		var trigger = triggerFrom(event.target);

		if (!trigger) {
			return;
		}

		// Ignore moves that stay inside the same trigger.
		var next = event.relatedTarget;
		if (next && trigger.contains(next)) {
			return;
		}

		hide();
	});

	// Keyboard parity: the ? icons are focusable (tabindex="0").
	document.addEventListener('focusin', function (event) {
		var trigger = triggerFrom(event.target);

		if (trigger) {
			show(trigger);
		}
	});

	document.addEventListener('focusout', function (event) {
		if (triggerFrom(event.target)) {
			hide();
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			hide();
		}
	});

	/*
	 * A fixed bubble does not follow its trigger, so dismiss it whenever the
	 * page or any inner container scrolls. Capture phase catches scrolls in
	 * nested containers such as the logs table wrapper.
	 */
	window.addEventListener('scroll', hide, true);
	window.addEventListener('resize', hide);
})();
