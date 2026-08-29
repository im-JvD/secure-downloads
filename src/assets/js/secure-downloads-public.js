(function () {
	'use strict';

	if (typeof document !== 'undefined' && document.documentElement) {
		document.documentElement.classList.add('sd-js');
	}

	if (typeof window.SDPublic === 'undefined') {
		return;
	}

	var activeModal = null;
	var activeTrigger = null;
	var allowedFieldNames = [
		'full_name',
		'email',
		'mobile',
		'password',
		'password_confirmation',
		'file_id',
		'username'
	];
	var sdStrings = SDPublic.i18n || {};

	/*
	 * Every user-facing literal keeps its previous Persian value as the
	 * in-code fallback; the localized value from SDPublic.i18n wins when
	 * the text domain provides one.
	 */
	function sdStr(key, fallback) {
		var value = sdStrings[key];

		return typeof value === 'string' && value ? value : fallback;
	}

	function getToastRegion() {
		var region = document.querySelector('[data-sd-toast-region]');

		if (!region) {
			region = document.createElement('div');
			region.className = 'sd-toast-region';
			region.setAttribute('data-sd-toast-region', '');
			region.setAttribute('aria-live', 'polite');
			document.body.appendChild(region);
		}

		return region;
	}

	function dismissToast(toast) {
		if (!toast || !toast.parentNode) {
			return;
		}

		if (toast.sdDismissTimer) {
			window.clearTimeout(toast.sdDismissTimer);
			toast.sdDismissTimer = null;
		}

		toast.parentNode.removeChild(toast);
	}

	function showToast(message, isError) {
		if (typeof message !== 'string' || !message) {
			return;
		}

		var region = getToastRegion();
		var toast = document.createElement('div');

		toast.className = 'sd-toast ' +
			(isError ? 'sd-toast--error' : 'sd-toast--success');
		toast.setAttribute('role', isError ? 'alert' : 'status');

		var text = document.createElement('span');
		text.className = 'sd-toast__message';
		text.textContent = message;
		toast.appendChild(text);

	var closeButton = document.createElement('button');
	closeButton.type = 'button';
	closeButton.className = 'sd-toast__close';
	closeButton.setAttribute(
		'aria-label',
		sdStr('closeNotice', 'بستن')
	);
	/*
	 * Inline SVG instead of a font glyph: theme fonts or inherited button
	 * colours must never be able to make the X invisible.
	 */
	closeButton.innerHTML =
		'<svg viewBox="0 0 12 12" width="14" height="14" aria-hidden="true">' +
		'<path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" ' +
		'stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>';
		closeButton.addEventListener('click', function () {
			dismissToast(toast);
		});
		toast.appendChild(closeButton);

		region.appendChild(toast);

		toast.sdDismissTimer = window.setTimeout(function () {
			dismissToast(toast);
		}, 8000);
	}

	/*
	 * The download runs inside a detached, hidden iframe: the browser
	 * handles the attachment natively and the visitor never leaves the
	 * page, even if the server-side stream fails mid-flight.
	 */
	function startDownload(url) {
		if (!url) {
			return;
		}

		var frame = document.createElement('iframe');
		frame.className = 'sd-download-frame';
		frame.setAttribute('aria-hidden', 'true');
		frame.setAttribute('tabindex', '-1');
		frame.style.display = 'none';
		frame.src = url;
		document.body.appendChild(frame);

		window.setTimeout(function () {
			if (frame.parentNode) {
				frame.parentNode.removeChild(frame);
			}
		}, 60000);
	}

	function getDownloadParams(href) {
		try {
			var url = new URL(href, window.location.origin);

			return {
				fileId: url.searchParams.get('file_id') || '',
				token: url.searchParams.get('token') || ''
			};
		} catch (error) {
			return null;
		}
	}

	/*
	 * Read-only pre-check against the shared policy evaluation. A denied
	 * request becomes a timed in-page notification instead of a page
	 * navigation; an allowed request starts through the hidden iframe.
	 * The real GET request on the server remains the authoritative gate.
	 */
	function prepareAndStartDownload(trigger, href) {
		var params = getDownloadParams(href);

		if (!params || !params.fileId || !params.token) {
			window.location.assign(href);
			return;
		}

		trigger.setAttribute('data-sd-pending', '1');
		trigger.setAttribute('aria-busy', 'true');

		var formData = new FormData();
		formData.set('action', 'sd_prepare_download');
		formData.set('file_id', params.fileId);
		formData.set('token', params.token);

		fetch(SDPublic.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (response) {
				return getResponseJson(response);
			})
			.then(function (json) {
				trigger.removeAttribute('data-sd-pending');
				trigger.removeAttribute('aria-busy');

				if (!json || !json.success) {
					var message =
						json && json.data && json.data.message
							? json.data.message
							: sdStr('genericError', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.');
					showToast(message, true);
					return;
				}

				showToast(
					sdStr('downloadStarted', 'دانلود شما آغاز شد.'),
					false
				);
				startDownload(href);
			})
			.catch(function () {
				trigger.removeAttribute('data-sd-pending');
				trigger.removeAttribute('aria-busy');
				showToast(
					sdStr('genericError', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.'),
					true
				);
			});
	}

	/*
	 * Deferred mode: the page HTML deliberately carries no token, so the
	 * personalized link is requested at click time from the uncacheable
	 * endpoint and used immediately. Nothing is written back into the DOM,
	 * so a cached copy of this page can never contain a credential.
	 */
	function requestDeferredDownload(trigger, wrapper) {
		var fileId = wrapper.getAttribute('data-file-id') || '';

		if (!fileId) {
			return;
		}

		trigger.setAttribute('data-sd-pending', '1');
		trigger.setAttribute('aria-busy', 'true');

		var formData = new FormData();
		formData.set('action', 'sd_issue_download_link');
		formData.set('file_id', fileId);

		var nonce = wrapper.getAttribute('data-sd-nonce');
		if (nonce) {
			formData.set('nonce', nonce);
		}

		fetch(SDPublic.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (response) {
				return getResponseJson(response);
			})
			.then(function (json) {
				trigger.removeAttribute('data-sd-pending');
				trigger.removeAttribute('aria-busy');

				if (!json || !json.success) {
					var message =
						json && json.data && json.data.message
							? json.data.message
							: sdStr('genericError', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.');
					showToast(message, true);
					return;
				}

				var url =
					json.data && json.data.download_url
						? json.data.download_url
						: '';

				if (!url) {
					showToast(
						sdStr('genericError', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.'),
						true
					);
					return;
				}

				showToast(
					sdStr('downloadStarted', 'دانلود شما آغاز شد.'),
					false
				);
				startDownload(url);
			})
			.catch(function () {
				trigger.removeAttribute('data-sd-pending');
				trigger.removeAttribute('aria-busy');
				showToast(
					sdStr('genericError', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.'),
					true
				);
			});
	}

	function getFocusableElements(container) {
		return Array.prototype.slice.call(
			container.querySelectorAll(
				'a[href], area[href], input:not([disabled]):not([type="hidden"]), ' +
				'select:not([disabled]), textarea:not([disabled]), ' +
				'button:not([disabled]), [tabindex]:not([tabindex="-1"])'
			)
		);
	}

	function openModal(modal, trigger) {
		if (!modal) {
			return;
		}

		activeModal = modal;
		activeTrigger = trigger || null;

		modal.hidden = false;
		document.body.classList.add('sd-modal-open');

		activateTab(modal, 'login', false);

		var firstInput = modal.querySelector(
			'[data-sd-auth-form="login"] input:not([type="hidden"])'
		);

		if (firstInput) {
			window.setTimeout(function () {
				firstInput.focus();
			}, 50);
		}
	}

	function closeModal(modal) {
		modal = modal || activeModal;

		if (!modal) {
			return;
		}

		modal.hidden = true;
		document.body.classList.remove('sd-modal-open');

		if (activeTrigger) {
			activeTrigger.focus();
		}

		activeModal = null;
		activeTrigger = null;
	}

	function clearFieldErrors(form) {
		if (!form) {
			return;
		}

		form.querySelectorAll('[data-sd-field-error]').forEach(function (errorBox) {
			errorBox.textContent = '';
			errorBox.hidden = true;
		});

		form.querySelectorAll('.sd-field-has-error').forEach(function (field) {
			field.classList.remove('sd-field-has-error');
		});

		form.querySelectorAll('[aria-invalid="true"]').forEach(function (input) {
			input.removeAttribute('aria-invalid');
		});

		form.querySelectorAll('[data-sd-fallback-error]').forEach(function (errorBox) {
			errorBox.remove();
		});
	}

	function clearAllFieldErrors(modal) {
		if (!modal) {
			return;
		}

		modal.querySelectorAll('[data-sd-auth-form]').forEach(function (form) {
			clearFieldErrors(form);
		});
	}

	function clearMessage(modal) {
		var messageBox = modal.querySelector('[data-sd-auth-message]');

		if (!messageBox) {
			return;
		}

		messageBox.textContent = '';
		messageBox.hidden = true;
		messageBox.classList.remove('is-success');
	}

	function setMessage(modal, message, isSuccess) {
		var messageBox = modal.querySelector('[data-sd-auth-message]');

		if (!messageBox) {
			return;
		}

		messageBox.textContent = message || '';
		messageBox.hidden = !message;
		messageBox.classList.toggle('is-success', Boolean(isSuccess));
	}

	function setLoading(modal, isLoading) {
		var loading = modal.querySelector('[data-sd-auth-loading]');
		var submitButtons = modal.querySelectorAll('.sd-auth-submit');

		if (loading) {
			loading.hidden = !isLoading;
		}

		submitButtons.forEach(function (button) {
			button.disabled = isLoading;
			button.setAttribute('aria-busy', isLoading ? 'true' : 'false');
		});
	}

	function activateTab(modal, tabName, clearErrors) {
		var tabs = modal.querySelectorAll('[data-sd-auth-tab]');
		var forms = modal.querySelectorAll('[data-sd-auth-form]');

		tabs.forEach(function (tab) {
			var isActive =
				tab.getAttribute('data-sd-auth-tab') === tabName;

			tab.classList.toggle('is-active', isActive);
			tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
			tab.setAttribute('tabindex', isActive ? '0' : '-1');
		});

		forms.forEach(function (form) {
			var isActive =
				form.getAttribute('data-sd-auth-form') === tabName;

			form.hidden = !isActive;
			form.classList.toggle('is-active', isActive);
		});

		if (clearErrors !== false) {
			clearAllFieldErrors(modal);
			clearMessage(modal);
		}
	}

	function showFieldError(form, fieldName, message) {
		if (
			!form ||
			allowedFieldNames.indexOf(fieldName) === -1 ||
			typeof message !== 'string' ||
			!message
		) {
			return;
		}

		var errorBox = form.querySelector(
			'[data-sd-field-error="' + fieldName + '"]'
		);
		var input = form.querySelector('[name="' + fieldName + '"]');
		var fieldWrapper = input ? input.closest('.sd-auth-field') : null;

		if (!errorBox && fieldWrapper) {
			errorBox = document.createElement('span');
			errorBox.className = 'sd-field-error sd-field-error--fallback';
			errorBox.setAttribute('data-sd-fallback-error', fieldName);
			errorBox.setAttribute('role', 'alert');
			fieldWrapper.appendChild(errorBox);
		}

		if (errorBox) {
			errorBox.textContent = message;
			errorBox.hidden = false;
		}

		if (input) {
			input.setAttribute('aria-invalid', 'true');
			if (fieldWrapper) {
				fieldWrapper.classList.add('sd-field-has-error');
			}
		}
	}

	function focusFirstInvalid(form) {
		if (!form) {
			return;
		}

		var firstInvalid = form.querySelector(
			'input[aria-invalid="true"]:not([type="hidden"]), ' +
			'select[aria-invalid="true"], ' +
			'textarea[aria-invalid="true"]'
		);

		if (firstInvalid) {
			firstInvalid.focus();
		}
	}

	function renderFieldErrors(form, fields) {
		if (!form || !fields || typeof fields !== 'object') {
			return;
		}

		Object.keys(fields).forEach(function (fieldName) {
			if (!Object.prototype.hasOwnProperty.call(fields, fieldName)) {
				return;
			}

			var fieldMessage = fields[fieldName];

			if (Array.isArray(fieldMessage)) {
				fieldMessage = fieldMessage.length ? fieldMessage[0] : '';
			} else if (
				fieldMessage &&
				typeof fieldMessage === 'object' &&
				typeof fieldMessage.message === 'string'
			) {
				fieldMessage = fieldMessage.message;
			}

			if (typeof fieldMessage === 'string' && fieldMessage.trim()) {
				showFieldError(form, fieldName, fieldMessage.trim());
			}
		});

		focusFirstInvalid(form);
	}

	function getResponseJson(response) {
		return response.json().catch(function () {
			return null;
		});
	}

	function validateRegistrationForm(form) {
		var errors = {};
		var fullName = form.elements.full_name
			? form.elements.full_name.value.trim()
			: '';
		var email = form.elements.email
			? form.elements.email.value.trim()
			: '';
		var mobile = form.elements.mobile
			? form.elements.mobile.value.trim()
			: '';
		var password = form.elements.password
			? form.elements.password.value
			: '';
		var confirmation = form.elements.password_confirmation
			? form.elements.password_confirmation.value
			: '';

		if (!fullName) {
			errors.full_name = sdStr('errorFullName', 'لطفاً نام کامل را وارد کنید.');
		}

		if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
			errors.email = sdStr('errorEmail', 'لطفاً یک ایمیل معتبر وارد کنید.');
		}

		/*
		 * The country dial code comes from a <select> that always has a
		 * value, so the client only needs a light national-number sanity
		 * check (at least four digits); the server is authoritative.
		 */
		var mobileDigits = mobile
			.replace(/[۰-۹]/g, function (digit) {
				return '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit);
			})
			.replace(/[٠-٩]/g, function (digit) {
				return '٠١٢٣٤٥٦٧٨٩'.indexOf(digit);
			})
			.replace(/[^\d]/g, '');

		if (!mobileDigits || mobileDigits.length < 4) {
			errors.mobile = sdStr('errorMobile', 'لطفاً شماره موبایل را وارد کنید.');
		}

		if (password.length < 8) {
			errors.password = sdStr('errorPasswordShort', 'رمز عبور باید حداقل ۸ کاراکتر باشد.');
		}

		if (password !== confirmation) {
			errors.password_confirmation = sdStr('errorPasswordMismatch', 'تکرار رمز عبور مطابقت ندارد.');
		}

		return errors;
	}

	function submitAuth(form, modal) {
		var wrapper = modal.closest('[data-sd-download]');
		var formType = form.getAttribute('data-sd-auth-form');
		var action = formType === 'register'
			? 'sd_register_and_prepare_download'
			: 'sd_login_and_prepare_download';

		if (!wrapper) {
			setMessage(modal, SDPublic.i18n.genericError, false);
			return;
		}

		clearMessage(modal);
		clearFieldErrors(form);

		if (formType === 'register') {
			var clientErrors = validateRegistrationForm(form);

			if (Object.keys(clientErrors).length) {
				renderFieldErrors(form, clientErrors);
				return;
			}
		}

		setLoading(modal, true);

		var formData = new FormData(form);

		formData.set('action', action);

		/*
		 * Group 1 places nonce and file_id in each form. Use the existing
		 * values and only provide compatibility fallbacks when absent.
		 */
		if (!formData.has('nonce')) {
			formData.set('nonce', SDPublic.nonce);
		}

		if (!formData.has('file_id')) {
			formData.set(
				'file_id',
				wrapper.getAttribute('data-file-id') || ''
			);
		}

		fetch(SDPublic.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (response) {
				return getResponseJson(response).then(function (json) {
					return {
						ok: response.ok,
						json: json
					};
				});
			})
			.then(function (result) {
				var json = result.json;

				if (!json || !json.success) {
					var data = json && json.data ? json.data : {};
					var error = new Error(
						data.message || SDPublic.i18n.genericError
					);

					error.fields = data.fields || {};
					throw error;
				}

				var downloadUrl =
					json.data && json.data.download_url
						? json.data.download_url
						: '';

				if (!downloadUrl) {
					throw new Error(SDPublic.i18n.genericError);
				}

			setLoading(modal, false);
			setMessage(
				modal,
				sdStr('loginSuccess', 'ورود با موفقیت انجام شد. دانلود آغاز می‌شود.'),
				true
			);

			window.setTimeout(function () {
				closeModal(modal);
				showToast(
					sdStr('downloadStarted', 'دانلود شما آغاز شد.'),
					false
				);
				startDownload(downloadUrl);
			}, 250);
			})
			.catch(function (error) {
				setLoading(modal, false);

				var fieldErrors = error.fields || {};
				var hasRenderableFieldErrors = Object.keys(fieldErrors).some(function (fieldName) {
					if (
						allowedFieldNames.indexOf(fieldName) === -1 ||
						(!fieldErrors[fieldName] &&
							fieldErrors[fieldName] !== 0)
					) {
						return false;
					}

					return Boolean(
						form.querySelector(
							'[data-sd-field-error="' + fieldName + '"]'
						) ||
						form.querySelector('[name="' + fieldName + '"]')
					);
				});

				renderFieldErrors(form, fieldErrors);

				if (!hasRenderableFieldErrors) {
					setMessage(
						modal,
						error.message || SDPublic.i18n.genericError,
						false
					);
				} else {
					// Field validation feedback belongs beside its input only.
					clearMessage(modal);
				}
			});
	}

	/*
	 * Keep the phone placeholder and help example in sync with the chosen
	 * country dial code. The localized "…example: %s" format travels in a
	 * data attribute, so no extra localized strings are needed in JS.
	 */
	document.addEventListener('change', function (event) {
		var select = event.target;

		if (
			!select ||
			typeof select.matches !== 'function' ||
			!select.matches('select[name="mobile_country"]')
		) {
			return;
		}

		var form = select.closest('form');

		if (!form) {
			return;
		}

		var option = select.options[select.selectedIndex];
		var example = option ? option.getAttribute('data-example') : '';

		if (!example) {
			return;
		}

		var input = form.querySelector('input[name="mobile"]');

		if (input) {
			input.setAttribute('placeholder', example);
		}

		var help = form.querySelector('[data-sd-example-format]');

		if (help) {
			var format = help.getAttribute('data-sd-example-format');

			help.textContent = format
				? format.replace('%s', example)
				: example;
		}
	});

	/*
	 * Auto-detect country code when user enters an international prefix
	 * (e.g. +98, +1, 0098) in the mobile input field.
	 */
	document.addEventListener('input', function (event) {
		var input = event.target;

		if (
			!input ||
			typeof input.matches !== 'function' ||
			!input.matches('input[name="mobile"]')
		) {
			return;
		}

		var rawVal = input.value.trim();
		if (!rawVal) {
			return;
		}

		var val = rawVal
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });

		var form = input.closest('form');
		if (!form) {
			return;
		}

		var select = form.querySelector('select[name="mobile_country"]');
		if (!select) {
			return;
		}

		var prefixMatch = null;
		if (val.indexOf('+') === 0) {
			prefixMatch = val.substring(1);
		} else if (val.indexOf('00') === 0) {
			prefixMatch = val.substring(2);
		}

		if (prefixMatch !== null && prefixMatch.length >= 1) {
			var bestOption = null;
			var bestDialLen = 0;

			for (var i = 0; i < select.options.length; i++) {
				var opt = select.options[i];
				var dial = opt.getAttribute('data-dial') || '';
				if (dial && prefixMatch.indexOf(dial) === 0) {
					if (dial.length > bestDialLen) {
						bestDialLen = dial.length;
						bestOption = opt;
					}
				}
			}

			if (bestOption && bestDialLen > 0) {
				select.value = bestOption.value;
				var remaining = prefixMatch.substring(bestDialLen).replace(/^[0\s-]+/, '');
				input.value = remaining;

				var changeEvt = document.createEvent('HTMLEvents');
				changeEvt.initEvent('change', true, false);
				select.dispatchEvent(changeEvt);
			}
		}
	});

	document.addEventListener('click', function (event) {
		var trigger = event.target.closest('[data-sd-download-trigger]');

		if (trigger) {
			var wrapper = trigger.closest('[data-sd-download]');

			if (!wrapper) {
				return;
			}

			var requiresLogin =
				wrapper.getAttribute('data-require-login') === '1';
			var href = trigger.getAttribute('href');
			var isDeferred = wrapper.getAttribute('data-sd-deferred') === '1';

			/*
			 * Deferred mode has no href to follow. Guests still get the
			 * login modal first when login is mandatory; everyone else
			 * fetches a freshly minted link bound to their own session.
			 */
			if (isDeferred && (!href || href === '#')) {
				if (requiresLogin) {
					var deferredModal = wrapper.querySelector('[data-sd-login-modal]');

					if (deferredModal) {
						event.preventDefault();
						openModal(deferredModal, trigger);
						return;
					}
				}

				event.preventDefault();

				if (trigger.getAttribute('data-sd-pending')) {
					return;
				}

				requestDeferredDownload(trigger, wrapper);
				return;
			}

			if (href && href !== '#') {
				/*
				 * A ready secure URL goes through the read-only pre-check
				 * first: denials surface as in-page notifications and the
				 * visitor keeps their place. Modified clicks (open in new
				 * tab etc.) and browsers without fetch keep the native
				 * navigation with the server-rendered wp_die denial page.
				 */
				var isModifiedClick =
					event.metaKey || event.ctrlKey ||
					event.shiftKey || event.altKey || event.button !== 0;
				var canPreCheck =
					typeof window.fetch === 'function' &&
					typeof window.FormData === 'function' &&
					typeof window.URL === 'function';

				if (!isModifiedClick && canPreCheck) {
					event.preventDefault();

					if (trigger.getAttribute('data-sd-pending')) {
						return;
					}

					prepareAndStartDownload(trigger, href);
				}

				return;
			}

			if (!requiresLogin) {
				return;
			}

			event.preventDefault();
			openModal(
				wrapper.querySelector('[data-sd-login-modal]'),
				trigger
			);
			return;
		}

		var closeButton = event.target.closest('[data-sd-modal-close]');

		if (closeButton) {
			closeModal(
				closeButton.closest('[data-sd-login-modal]')
			);
			return;
		}

		var tab = event.target.closest('[data-sd-auth-tab]');

		if (tab) {
			var modal = tab.closest('[data-sd-login-modal]');

			if (modal) {
				activateTab(
					modal,
					tab.getAttribute('data-sd-auth-tab'),
					true
				);
			}
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && activeModal) {
			closeModal(activeModal);
			return;
		}

		if (
			activeModal &&
			event.target.closest('[data-sd-login-modal]') === activeModal &&
			event.key === 'Tab'
		) {
			var focusable = getFocusableElements(activeModal);

			if (!focusable.length) {
				return;
			}

			var first = focusable[0];
			var last = focusable[focusable.length - 1];

			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		}

		if (
			activeModal &&
			event.target.matches('[data-sd-auth-tab]') &&
			(event.key === 'ArrowLeft' || event.key === 'ArrowRight')
		) {
			var tabs = Array.prototype.slice.call(
				activeModal.querySelectorAll('[data-sd-auth-tab]')
			);
			var index = tabs.indexOf(event.target);

			if (index !== -1 && tabs.length > 1) {
				event.preventDefault();
				var nextIndex = event.key === 'ArrowRight'
					? (index + 1) % tabs.length
					: (index - 1 + tabs.length) % tabs.length;

				activateTab(
					activeModal,
					tabs[nextIndex].getAttribute('data-sd-auth-tab'),
					true
				);
				tabs[nextIndex].focus();
			}
		}
	});

	document.addEventListener('submit', function (event) {
		var form = event.target.closest('[data-sd-auth-form]');

		if (!form) {
			return;
		}

		event.preventDefault();

		var modal = form.closest('[data-sd-login-modal]');

		if (modal) {
			submitAuth(form, modal);
		}
	});
})();
