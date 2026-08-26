/**
 * SD - Link Creator (admin logs) — interactive log filters and AJAX pagination.
 *
 * Vanilla JavaScript, no external dependencies. Expects the `SDAdminLogs`
 * object created by wp_localize_script() in
 * SD_Admin_Pages::enqueue_dashboard_assets():
 *
 *   SDAdminLogs = {
 *     ajaxUrl, nonce, perPage,
 *     calendar: 'jalali' | 'gregorian',
 *     i18n: { errorNetwork, retry, range, zeroItems, prev, next,
 *             paginationLabel, rangeButton, applyRange, removeRange,
 *             monthNames[12] }
 *   }
 *
 * Filters: status, provider, free-text search (log ID / file ID / user ID /
 * IP / file title / reason / request ID) and a date range selected through
 * the "بازه زمانی" popup — ready presets (1/3/5/7/15/30 days) or a custom
 * range picked on the month calendar.
 *
 * Calendar mode: Persian locales (fa_*) render the Jalali (Persian)
 * calendar; every other locale renders the international Gregorian
 * calendar whose week starts on Sunday. A missing `calendar` key falls
 * back to Jalali so existing Persian sites keep their behaviour.
 *
 * Progressive enhancement: without this script the dashboard still renders
 * page 1 server-side; the controls simply do nothing.
 */
(function () {
	'use strict';

	if (typeof window === 'undefined' || typeof window.SDAdminLogs === 'undefined') {
		return;
	}

	var cfg = window.SDAdminLogs;
	var i18n = cfg.i18n || {};

	var form = document.getElementById('sd-logs-filter-form');
	var wrap = document.getElementById('sd-logs-table-wrap');
	var tbody = document.getElementById('sd-logs-tbody');
	var pagination = document.getElementById('sd-logs-pagination');

	if (!form || !wrap || !tbody || !pagination) {
		return;
	}

	var FILTER_FIELDS = ['status', 'provider', 'search'];

	var state = {
		page: 1,
		perPage: cfg.perPage || 25,
		total: 0,
		totalPages: 1,
		busy: false,
		date: { from: '', to: '', label: '' }
	};

	function el(id) {
		return document.getElementById(id);
	}

	function pad2(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function gregParts(date) {
		return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate());
	}

	/*
	 * Format a local Date as strict UTC "Y-m-d H:i:s". Log rows store
	 * created_at in UTC, so local boundaries (midnight, "now", end of day)
	 * must be converted before they reach the server.
	 */
	function localToUtc(date) {
		return date.getUTCFullYear() + '-' + pad2(date.getUTCMonth() + 1) + '-' + pad2(date.getUTCDate()) +
			' ' + pad2(date.getUTCHours()) + ':' + pad2(date.getUTCMinutes()) + ':' + pad2(date.getUTCSeconds());
	}

	function readFilters() {
		var filters = {};
		var i, field, value;
		for (i = 0; i < FILTER_FIELDS.length; i++) {
			field = FILTER_FIELDS[i];
			value = el('sd-filter-' + field);
			filters[field] = value ? value.value : '';
		}
		filters.date_from = state.date.from;
		filters.date_to = state.date.to;
		return filters;
	}

	/* --------------------------------------------------------------------
	 * Jalali (Persian) calendar core.
	 *
	 * Anchor (verified): 1 Farvardin 1400 Jalaali = 21 March 2021 Gregorian.
	 * Leap rule: the 33-year cycle is leap at positions 1, 5, 9, 13, 17,
	 * 22, 26, 30 (year % 33). Month lengths: 31 (months 1-6), 30 (7-11),
	 * Esfand 29/30.
	 * ------------------------------------------------------------------ */
	var JAL_ANCHOR_YEAR = 1400;
	var GREG_ANCHOR = { y: 2021, m: 3, d: 21 };
	var JAL_LEAP_REMAINDERS = [1, 5, 9, 13, 17, 22, 26, 30];

	function jalLeap(jy) {
		var r = jy % 33;
		return JAL_LEAP_REMAINDERS.indexOf(r) !== -1;
	}

	function jalYearLen(jy) {
		return jalLeap(jy) ? 366 : 365;
	}

	function jalMonthLen(jy, jm) {
		if (jm <= 6) {
			return 31;
		}
		if (jm < 12) {
			return 30;
		}
		return jalLeap(jy) ? 30 : 29;
	}

	/** Day offset of (jy, jm, jd) from 1 Farvardin 1400. */
	function jalDayOffset(jy, jm, jd) {
		var off = 0;
		var y, m;
		for (y = JAL_ANCHOR_YEAR; y < jy; y++) {
			off += jalYearLen(y);
		}
		for (m = 1; m < jm; m++) {
			off += jalMonthLen(jy, m);
		}
		return off + (jd - 1);
	}

	function jalToGreg(jy, jm, jd) {
		var ms = Date.UTC(GREG_ANCHOR.y, GREG_ANCHOR.m - 1, GREG_ANCHOR.d) + jalDayOffset(jy, jm, jd) * 86400000;
		var d = new Date(ms);
		return { y: d.getUTCFullYear(), m: d.getUTCMonth() + 1, d: d.getUTCDate() };
	}

	function gregToJal(gy, gm, gd) {
		var off = Math.round((Date.UTC(gy, gm - 1, gd) - Date.UTC(GREG_ANCHOR.y, GREG_ANCHOR.m - 1, GREG_ANCHOR.d)) / 86400000);
		var jy = JAL_ANCHOR_YEAR;
		while (off >= jalYearLen(jy)) {
			off -= jalYearLen(jy);
			jy++;
		}
		var jm = 1;
		while (jm <= 12 && off >= jalMonthLen(jy, jm)) {
			off -= jalMonthLen(jy, jm);
			jm++;
		}
		return { y: jy, m: jm, d: off + 1 };
	}

	/* --------------------------------------------------------------------
	 * Calendar mode layer.
	 *
	 * `cal` below always holds a {y, m, d} date of the ACTIVE calendar
	 * (Jalali for fa_* locales, Gregorian otherwise). The helpers here
	 * abstract the differences: month lengths, first-of-month weekday,
	 * conversion to Gregorian (needed for the UTC range boundaries) and
	 * ordinal day offsets (needed for range highlighting). Everything is
	 * plain {y, m, d} objects so both modes share one rendering path.
	 * ------------------------------------------------------------------ */
	var CAL_JALALI = cfg.calendar !== 'gregorian';
	var CAL_MONTH_NAMES = i18n.monthNames || [];

	function calToday() {
		var now = new Date();
		if (CAL_JALALI) {
			return gregToJal(now.getFullYear(), now.getMonth() + 1, now.getDate());
		}
		return { y: now.getFullYear(), m: now.getMonth() + 1, d: now.getDate() };
	}

	function calMonthLen(y, m) {
		if (CAL_JALALI) {
			return jalMonthLen(y, m);
		}
		return new Date(y, m, 0).getDate();
	}

	/** Convert an active-calendar date to Gregorian Y/M/D (identity in Gregorian mode). */
	function calToGreg(y, m, d) {
		if (CAL_JALALI) {
			return jalToGreg(y, m, d);
		}
		return { y: y, m: m, d: d };
	}

	/** Ordinal day offset of an active-calendar date, used for range maths. */
	function calDayOffset(y, m, d) {
		if (CAL_JALALI) {
			return jalDayOffset(y, m, d);
		}
		return Math.round(Date.UTC(y, m - 1, d) / 86400000);
	}

	function calKey(j) {
		return j.y + '-' + j.m + '-' + j.d;
	}

	function calLabel(j) {
		return j.y + '/' + pad2(j.m) + '/' + pad2(j.d);
	}

	/*
	 * Leading blank cells before day 1 of the month. The Jalali week
	 * starts on Saturday ((weekday - 6 + 7) % 7); the Gregorian grid
	 * starts on Sunday (getUTCDay() as-is, 0 = Sunday).
	 */
	function calStartBlanks(firstWeekday) {
		return CAL_JALALI ? (firstWeekday - 6 + 7) % 7 : firstWeekday;
	}

	/* --------------------------------------------------------------------
	 * Date range popup (presets + Jalali calendar).
	 * ------------------------------------------------------------------ */
	var toggleBtn = el('sd-filter-date-toggle');
	var popup = el('sd-date-range-popup');
	var calTitle = el('sd-dr-title');
	var daysBody = el('sd-dr-days');
	var selLabel = el('sd-dr-sel');
	var applyRangeBtn = el('sd-dr-apply');

	var cal = {
		y: 0,
		m: 1,
		selStart: null,
		selEnd: null
	};
	var todayCal = null;

	function initCalendar() {
		todayCal = calToday();
		cal.y = todayCal.y;
		cal.m = todayCal.m;
	}

	function renderCalendar() {
		if (!calTitle || !daysBody) {
			return;
		}

		var monthName = CAL_MONTH_NAMES[cal.m - 1] || '';
		calTitle.textContent = monthName + ' ' + cal.y;

		var first = calToGreg(cal.y, cal.m, 1);
		var firstWeekday = new Date(Date.UTC(first.y, first.m - 1, first.d)).getUTCDay(); // 0 = Sun .. 6 = Sat
		var startBlanks = calStartBlanks(firstWeekday);
		var daysInMonth = calMonthLen(cal.y, cal.m);
		var todayKey = todayCal ? calKey(todayCal) : null;

		var html = '';
		var cell = 0;
		var row = '<tr>';
		var d, key;
		for (d = 1; d <= daysInMonth; d++) {
			cell += startBlanks > 0 && d === 1 ? 1 : 0;
			// Insert leading blanks before the first day.
			if (d === 1 && startBlanks > 0) {
				var b;
				for (b = 0; b < startBlanks; b++) {
					row += '<td><button type="button" class="sd-dr-day empty" tabindex="-1" aria-hidden="true"></button></td>';
					cell++;
					if (cell === 7) {
						row += '</tr><tr>';
						cell = 0;
					}
				}
			}

			key = cal.y + '-' + cal.m + '-' + d;
			var cls = 'sd-dr-day';
			if (key === todayKey) {
				cls += ' today';
			}
			if (cal.selStart && key === calKey(cal.selStart)) {
				cls += ' range-start';
			}
			if (cal.selEnd && key === calKey(cal.selEnd)) {
				cls += ' range-end';
			}
			if (cal.selStart && cal.selEnd) {
				var a = Math.min(calDayOffset(cal.selStart.y, cal.selStart.m, cal.selStart.d), calDayOffset(cal.selEnd.y, cal.selEnd.m, cal.selEnd.d));
				var c = Math.max(calDayOffset(cal.selStart.y, cal.selStart.m, cal.selStart.d), calDayOffset(cal.selEnd.y, cal.selEnd.m, cal.selEnd.d));
				var here = calDayOffset(cal.y, cal.m, d);
				if (here > a && here < c) {
					cls += ' in-range';
				}
			}
			row += '<td><button type="button" class="' + cls + '" data-jd="' + d + '">' + d + '</button></td>';
			cell++;
			if (cell === 7) {
				row += '</tr><tr>';
				cell = 0;
			}
		}
		if (cell > 0) {
			while (cell < 7) {
				row += '<td><button type="button" class="sd-dr-day empty" tabindex="-1" aria-hidden="true"></button></td>';
				cell++;
			}
			row += '</tr>';
		}
		daysBody.innerHTML = row;
		renderSelectionFoot();
	}

	function renderSelectionFoot() {
		if (!selLabel || !applyRangeBtn) {
			return;
		}
		if (cal.selStart && cal.selEnd) {
			selLabel.textContent = calLabel(cal.selStart) + ' - ' + calLabel(cal.selEnd);
			applyRangeBtn.disabled = false;
		} else if (cal.selStart) {
			selLabel.textContent = calLabel(cal.selStart) + ' - …';
			applyRangeBtn.disabled = true;
		} else {
			selLabel.textContent = '';
			applyRangeBtn.disabled = true;
		}
	}

	function dayOffset(j) {
		return calDayOffset(j.y, j.m, j.d);
	}

	function onDayClick(d) {
		var clicked = { y: cal.y, m: cal.m, d: d };
		if (!cal.selStart || (cal.selStart && cal.selEnd)) {
			cal.selStart = clicked;
			cal.selEnd = null;
		} else {
			if (dayOffset(clicked) < dayOffset(cal.selStart)) {
				cal.selEnd = cal.selStart;
				cal.selStart = clicked;
			} else {
				cal.selEnd = clicked;
			}
		}
		renderCalendar();
	}

	function setPresetActive(days) {
		var presets = popup ? popup.querySelectorAll('.sd-dr-preset') : [];
		var i;
		for (i = 0; i < presets.length; i++) {
			presets[i].classList.toggle('active', String(presets[i].getAttribute('data-sd-days')) === String(days));
		}
	}

	function setDateRange(from, to, label, presetDays) {
		state.date.from = from || '';
		state.date.to = to || '';
		state.date.label = label || '';
		setPresetActive(presetDays || 0);
		updateToggleLabel();
	}

	function updateToggleLabel() {
		if (toggleBtn) {
			toggleBtn.textContent = (i18n.rangeButton || 'بازه زمانی') +
				(state.date.label ? ': ' + state.date.label : '');
		}
	}

	function applyCalendarSelection() {
		if (!cal.selStart || !cal.selEnd) {
			return;
		}
		/*
		 * Custom range contract: the full selected days, from local
		 * midnight of the start day to local 23:59:59 of the end day,
		 * converted to UTC.
		 */
		var fromG = calToGreg(cal.selStart.y, cal.selStart.m, cal.selStart.d);
		var toG = calToGreg(cal.selEnd.y, cal.selEnd.m, cal.selEnd.d);
		var from = new Date(fromG.y, fromG.m - 1, fromG.d, 0, 0, 0, 0);
		var to = new Date(toG.y, toG.m - 1, toG.d, 23, 59, 59, 999);
		setDateRange(
			localToUtc(from),
			localToUtc(to),
			calLabel(cal.selStart) + (i18n.rangeTo || ' تا ') + calLabel(cal.selEnd),
			0
		);
		closePopup();
	}

	function applyPreset(days) {
		if (!days) {
			setDateRange('', '', '', 0);
			closePopup();
			return;
		}
		/*
		 * Preset contract: from LOCAL midnight N days ago up to the current
		 * moment (N=1 -> from yesterday 00:00 to now). Converted to UTC
		 * server-side values.
		 */
		var from = new Date();
		from.setHours(0, 0, 0, 0);
		from.setDate(from.getDate() - days);
		var to = new Date();
		var daysLabel = i18n.daysAgoLabel
			? i18n.daysAgoLabel.replace('%s', String(days))
			: days + ' روز گذشته';
		setDateRange(localToUtc(from), localToUtc(to), daysLabel, days);
		closePopup();
	}

	function openPopup() {
		if (!popup) {
			return;
		}
		if (!todayCal) {
			initCalendar();
		}
		popup.hidden = false;
		renderCalendar();
		if (toggleBtn) {
			toggleBtn.setAttribute('aria-expanded', 'true');
		}
	}

	function closePopup() {
		if (!popup) {
			return;
		}
		popup.hidden = true;
		if (toggleBtn) {
			toggleBtn.setAttribute('aria-expanded', 'false');
		}
	}

	if (toggleBtn && popup) {
		toggleBtn.addEventListener('click', function (event) {
			event.stopPropagation();
			if (popup.hidden) {
				openPopup();
			} else {
				closePopup();
			}
		});

		document.addEventListener('click', function (event) {
			/*
			 * A day cell that was re-rendered (removed from the DOM) still
			 * carries its class even though popup.contains() is false by
			 * then — never treat it as an outside click.
			 */
			var isDayCell = event.target && event.target.classList &&
				event.target.classList.contains('sd-dr-day');
			if (!popup.hidden && !popup.contains(event.target) && event.target !== toggleBtn && !isDayCell) {
				closePopup();
			}
		});

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && !popup.hidden) {
				closePopup();
			}
		});

		var presets = popup.querySelectorAll('.sd-dr-preset');
		var i;
		for (i = 0; i < presets.length; i++) {
			(function (button) {
				button.addEventListener('click', function () {
					applyPreset(parseInt(button.getAttribute('data-sd-days'), 10) || 0);
				});
			})(presets[i]);
		}

		var prevBtn = el('sd-dr-prev');
		var nextBtn = el('sd-dr-next');
		if (prevBtn) {
			prevBtn.addEventListener('click', function () {
				cal.m--;
				if (cal.m < 1) {
					cal.m = 12;
					cal.y--;
				}
				renderCalendar();
			});
		}
		if (nextBtn) {
			nextBtn.addEventListener('click', function () {
				cal.m++;
				if (cal.m > 12) {
					cal.m = 1;
					cal.y++;
				}
				renderCalendar();
			});
		}
		if (applyRangeBtn) {
			applyRangeBtn.addEventListener('click', applyCalendarSelection);
		}
		if (daysBody) {
			daysBody.addEventListener('click', function (event) {
				/*
				 * Selection re-renders the grid, which removes the clicked
				 * cell from the DOM; stop propagation so the document-level
				 * close handler does not mistake the click for an outside
				 * one. The popup closes only on "اعمال بازه" (or preset /
				 * outside / Escape).
				 */
				event.stopPropagation();
				var target = event.target;
				while (target && target !== daysBody && !target.getAttribute) {
					target = target.parentNode;
				}
				if (!target || target === daysBody || !target.getAttribute('data-jd')) {
					return;
				}
				onDayClick(parseInt(target.getAttribute('data-jd'), 10));
			});
		}
	}

	/* --------------------------------------------------------------------
	 * AJAX loading.
	 * ------------------------------------------------------------------ */
	function setBusy(on) {
		state.busy = on;
		wrap.classList.toggle('sd-logs-busy', on);
		wrap.setAttribute('aria-busy', on ? 'true' : 'false');
		var apply = el('sd-filter-apply');
		var reset = el('sd-filter-reset');
		if (apply) {
			apply.disabled = on;
		}
		if (reset) {
			reset.disabled = on;
		}
	}

	function counterText(total, page, perPage) {
		if (!total || total <= 0) {
			return i18n.zeroItems || '';
		}
		var from = (page - 1) * perPage + 1;
		var to = Math.min(total, page * perPage);
		return (i18n.range || '')
			.replace('{from}', from)
			.replace('{to}', to)
			.replace('{total}', total);
	}

	/**
	 * Mirror of SD_Admin_Pages::get_log_pagination_window():
	 * first + last page, a 3-page window around the current page,
	 * "gap" markers where pages are elided.
	 */
	function windowPages(page, totalPages) {
		var i, n, prev;
		totalPages = Math.max(1, totalPages);
		page = Math.max(1, Math.min(page, totalPages));

		if (totalPages <= 7) {
			var full = [];
			for (i = 1; i <= totalPages; i++) {
				full.push(i);
			}
			return full;
		}

		var numbers = [1, totalPages];
		var start = Math.max(1, page - 1);
		var end = Math.min(totalPages, page + 1);
		for (i = start; i <= end; i++) {
			numbers.push(i);
		}

		numbers = numbers.filter(function (x, idx) {
			return numbers.indexOf(x) === idx;
		}).sort(function (a, b) {
			return a - b;
		});

		var window_ = [];
		prev = null;
		for (i = 0; i < numbers.length; i++) {
			n = numbers[i];
			if (prev !== null && n > prev + 1) {
				window_.push('gap');
			}
			window_.push(n);
			prev = n;
		}

		return window_;
	}

	function makeDisabledPageButton(label) {
		var span = document.createElement('span');
		span.className = 'sd-page-btn sd-page-disabled';
		span.setAttribute('aria-disabled', 'true');
		span.textContent = label;
		return span;
	}

	function makePageButton(label, page, current) {
		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'sd-page-btn' + (current ? ' current' : '');
		button.textContent = label;
		if (current) {
			button.setAttribute('aria-current', 'page');
		} else {
			button.setAttribute('data-sd-page', String(page));
		}
		return button;
	}

	function renderPagination(data) {
		pagination.innerHTML = '';

		var counter = document.createElement('span');
		counter.className = 'sd-logs-counter';
		counter.id = 'sd-logs-counter';
		counter.setAttribute('aria-live', 'polite');
		counter.textContent = counterText(data.total, data.page, data.per_page);
		pagination.appendChild(counter);

		var nav = document.createElement('nav');
		nav.className = 'sd-logs-page-nav';
		nav.setAttribute('aria-label', i18n.paginationLabel || '');

		if (data.has_prev) {
			nav.appendChild(makePageButton(i18n.prev || '‹', data.page - 1, false));
		} else {
			nav.appendChild(makeDisabledPageButton(i18n.prev || '‹'));
		}

		var window_ = windowPages(data.page, data.total_pages);
		var i, item;
		for (i = 0; i < window_.length; i++) {
			item = window_[i];
			if (item === 'gap') {
				var gap = document.createElement('span');
				gap.className = 'sd-page-gap';
				gap.setAttribute('aria-hidden', 'true');
				gap.textContent = '…';
				nav.appendChild(gap);
			} else {
				nav.appendChild(makePageButton(String(item), item, item === data.page));
			}
		}

		if (data.has_next) {
			nav.appendChild(makePageButton(i18n.next || '›', data.page + 1, false));
		} else {
			nav.appendChild(makeDisabledPageButton(i18n.next || '›'));
		}

		pagination.appendChild(nav);
	}

	function renderError(message) {
		var tr = document.createElement('tr');
		tr.className = 'sd-logs-state-row sd-logs-error-row';

		var td = document.createElement('td');
		td.colSpan = 9;

		var span = document.createElement('span');
		span.textContent = message;
		td.appendChild(span);

		var retry = document.createElement('button');
		retry.type = 'button';
		retry.id = 'sd-logs-retry';
		retry.className = 'button sd-logs-retry';
		retry.textContent = i18n.retry || '';
		td.appendChild(document.createTextNode(' '));
		td.appendChild(retry);

		tr.appendChild(td);
		tbody.innerHTML = '';
		tbody.appendChild(tr);
	}

	function renderEmptyPagination() {
		renderPagination({
			total: 0,
			page: state.page,
			per_page: state.perPage,
			total_pages: 1,
			has_prev: false,
			has_next: false
		});
	}

	function loadPage(page, filters) {
		if (state.busy) {
			return;
		}

		state.page = page;
		setBusy(true);

		var body = new URLSearchParams();
		body.set('action', 'sd_fetch_logs');
		body.set('nonce', cfg.nonce);
		body.set('page', String(page));
		body.set('per_page', String(state.perPage));
		var i, field;
		for (i = 0; i < FILTER_FIELDS.length; i++) {
			field = FILTER_FIELDS[i];
			if (filters[field]) {
				body.set(field, filters[field]);
			}
		}
		if (filters.date_from) {
			body.set('date_from', filters.date_from);
		}
		if (filters.date_to) {
			body.set('date_to', filters.date_to);
		}

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		})
			.then(function (response) {
				// The nonce check can abort with a plain-text 403 — treat
				// any non-JSON or failed payload as an error state.
				return response.text().then(function (text) {
					var data = null;
					try {
						data = JSON.parse(text);
					} catch (e) {
						data = null;
					}
					if (!response.ok || !data || data.success !== true || !data.data) {
						throw new Error('request-failed');
					}
					return data.data;
				});
			})
			.then(function (data) {
				state.total = data.total;
				state.totalPages = data.total_pages;
				state.page = data.page;
				state.perPage = data.per_page;
				tbody.innerHTML = data.html;
				renderPagination(data);
			})
			.catch(function () {
				renderError(i18n.errorNetwork || '');
				renderEmptyPagination();
			})
			.then(function () {
				setBusy(false);
			});
	}

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		loadPage(1, readFilters());
	});

	/*
	 * The "clear filters" button is a type=reset control; the form's reset
	 * event fires after the fields are cleared, so clear the date range
	 * state too, then reload page 1 unfiltered.
	 */
	form.addEventListener('reset', function () {
		window.setTimeout(function () {
			setDateRange('', '', '', 0);
			loadPage(1, readFilters());
		}, 0);
	});

	pagination.addEventListener('click', function (event) {
		var target = event.target;
		while (target && target !== pagination && !target.getAttribute) {
			target = target.parentNode;
		}
		if (!target || target === pagination || !target.hasAttribute || !target.hasAttribute('data-sd-page')) {
			return;
		}
		event.preventDefault();
		var page = parseInt(target.getAttribute('data-sd-page'), 10);
		if (!page || page === state.page) {
			return;
		}
		loadPage(page, readFilters());
	});

	tbody.addEventListener('click', function (event) {
		if (event.target && event.target.id === 'sd-logs-retry') {
			loadPage(state.page, readFilters());
		}
	});
})();
