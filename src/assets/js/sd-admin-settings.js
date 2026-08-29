/**
 * Secure Downloads — Admin Settings AJAX navigation.
 *
 * Responsibilities:
 *  - Top-level tab switching (General / Providers / Tools) without page reload.
 *  - Vertical sidebar sub-section switching without page reload.
 *  - AJAX panel content loading via wp_ajax_sd_settings_panel.
 *  - URL query-param synchronization for browser back/forward.
 *  - Conditional numeric-input visibility (toggle switches).
 *  - AJAX save (wp_ajax_sd_settings_save) and reset (wp_ajax_sd_settings_reset).
 *  - Provider profile editor: AJAX save (wp_ajax_sd_provider_save) and
 *    two-step delete (wp_ajax_sd_provider_delete) with swap-before-notice.
 *  - Tools tab: maintenance purge (wp_ajax_sd_tools_purge) with two-step
 *    confirm and swap-before-notice; export downloads are plain links.
 *  - Dirty-form tracking with confirm dialog on navigation away.
 *
 * Works without JS: server renders the form and accepts POST fallback.
 */
(function () {
    'use strict';

    if (window.SDAdminSettings) {
        return;
    }

    const ACTIVE_TAB_CLASS = 'sd-tab--active';
    const ACTIVE_SIDEBAR_CLASS = 'sd-sidebar-item--active';

    const SDAdminSettings = {
        /** @type {HTMLElement|null} */
        container: null,
        /** @type {HTMLElement|null} */
        contentEl: null,
        /** @type {HTMLElement|null} */
        sidebarEl: null,
        /** @type {HTMLElement|null} */
        titleEl: null,
        /** @type {HTMLElement|null} */
        addProfileBtn: null,

        /** @type {{tab:string, section:string}} */
        state: { tab: 'general', section: '' },

        /** @type {boolean} */
        loading: false,
        /** @type {AbortController|null} */
        abortController: null,

        init() {
            this.container = document.querySelector('.sd-settings-container');
            if (!this.container) {
                return;
            }

            this.contentEl = this.container.querySelector('#sd-settings-content');
            this.sidebarEl = this.container.querySelector('#sd-settings-sidebar');
            this.titleEl = this.container.querySelector('#sd-section-title');
            this.addProfileBtn = document.getElementById('sd-add-profile-btn');

            this.state = {
                tab: this.container.dataset.tab || 'general',
                section: this.container.dataset.section || ''
            };

            this.bindTopTabs();
            this.bindHeaderActions();
            this.bindSidebarDelegation();
            this.bindPopstate();

            this.updateActiveTab(this.state.tab);
            this.updateAddProfileVisibility(this.state.tab);

            this.rebindPanels();
        },

        bindTopTabs() {
            const tabBar = document.querySelector('.sd-tabs--top');
            if (!tabBar) {
                return;
            }

            tabBar.addEventListener('click', (e) => {
                const link = e.target.closest('.sd-tab--top');
                if (!link) {
                    return;
                }
                e.preventDefault();
                const tab = link.dataset.tab;
                if (!tab || tab === this.state.tab) {
                    return;
                }
                if (this.hasUnsavedChanges() && !window.confirm(SDAdminSettingsConfig.i18n.confirmLeave)) {
                    return;
                }
                this.navigate(tab, '');
            });
        },

        bindSidebarDelegation() {
            if (!this.sidebarEl) {
                return;
            }

            this.sidebarEl.addEventListener('click', (e) => {
                const item = e.target.closest('.sd-settings-sidebar__link[data-section]');
                if (!item) {
                    return;
                }
                e.preventDefault();
                const section = item.dataset.section;
                if (!section) {
                    return;
                }
                if (section === this.state.section) {
                    return;
                }
                if (this.hasUnsavedChanges() && !window.confirm(SDAdminSettingsConfig.i18n.confirmLeave)) {
                    return;
                }
                // When navigating between vertical sub-sections of the same
                // tab we swap visible section blocks client-side (no AJAX),
                // so the form keeps all in-flight values across sections.
                if (this.trySwitchLocalSection(section)) {
                    this.state.section = section;
                    this.updateUrl();
                    this.updateActiveSidebar(section);
                    this.updateSectionTitle(section);
                    this.updateHeaderButtons(this.state.tab, section);
                    return;
                }
                this.navigate(this.state.tab, section);
            });
        },

        bindHeaderActions() {
            const saveBtn = document.getElementById('sd-save-btn');
            const resetBtn = document.getElementById('sd-reset-btn');

            if (saveBtn) {
                saveBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.submitCurrentForm();
                });
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.resetCurrentSection();
                });
            }

            if (this.addProfileBtn) {
                this.addProfileBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    if (this.hasUnsavedChanges() && !window.confirm(SDAdminSettingsConfig.i18n.confirmLeave)) {
                        return;
                    }
                    this.navigate('providers', '__add__');
                });
            }
        },

        bindPopstate() {
            window.addEventListener('popstate', (e) => {
                if (e.state && e.state.tab) {
                    const nextTab = e.state.tab;
                    const nextSection = e.state.section || '';
                    if (
                        nextTab === this.state.tab &&
                        this.trySwitchLocalSection(nextSection)
                    ) {
                        this.state.section = nextSection;
                        this.updateActiveSidebar(nextSection);
                        this.updateSectionTitle(nextSection);
                        this.updateHeaderButtons(nextTab, nextSection);
                        return;
                    }
                    this.state = { tab: nextTab, section: nextSection };
                    this.renderState(true);
                }
            });
        },

        /**
         * Switch to a tab/section, update URL, load panel via AJAX.
         *
         * @param {string} tab
         * @param {string} section
         */
        navigate(tab, section) {
            this.state = { tab, section };
            this.updateUrl();
            this.renderState(false);
        },

        updateUrl() {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', this.state.tab);
            if (this.state.section) {
                url.searchParams.set('section', this.state.section);
            } else {
                url.searchParams.delete('section');
            }
            window.history.pushState(
                { tab: this.state.tab, section: this.state.section },
                '',
                url.toString()
            );
        },

        /**
         * Re-render the panel for the current state.
         *
         * @param {boolean} fromPopstate
         */
        async renderState(fromPopstate) {
            this.updateActiveTab(this.state.tab);
            this.updateAddProfileVisibility(this.state.tab);
            await this.loadPanel(this.state.tab, this.state.section);
        },

        updateActiveTab(tab) {
            const tabBar = document.querySelector('.sd-tabs--top');
            if (!tabBar) {
                return;
            }
            tabBar.querySelectorAll('.sd-tab--top').forEach((el) => {
                el.classList.toggle(ACTIVE_TAB_CLASS, el.dataset.tab === tab);
                el.setAttribute('aria-selected', el.dataset.tab === tab ? 'true' : 'false');
            });
        },

        updateAddProfileVisibility(tab) {
            if (!this.addProfileBtn) {
                return;
            }
            this.addProfileBtn.hidden = (tab !== 'providers');
        },

        updateActiveSidebar(section) {
            if (!this.sidebarEl) {
                return;
            }
            this.sidebarEl.querySelectorAll('.sd-settings-sidebar__link').forEach((el) => {
                const isActive = el.dataset.section === section;
                el.classList.toggle(ACTIVE_SIDEBAR_CLASS, isActive);
                if (isActive) {
                    el.setAttribute('aria-current', 'page');
                } else {
                    el.removeAttribute('aria-current');
                }
            });
        },

        updateSectionTitle(section) {
            if (!this.sidebarEl || !this.titleEl) {
                return;
            }
            const active = this.sidebarEl.querySelector(
                '.sd-settings-sidebar__link[data-section="' + section + '"]'
            );
            if (!active) {
                return;
            }
            // Extract the text node (skip icons/badges). Use the profile
            // name or plain text label.
            const name = active.querySelector('.sd-sidebar-profile__name');
            this.titleEl.textContent = name ? name.textContent.trim() : active.textContent.trim();
        },

        /**
         * Switch vertical sub-section blocks within the same tab WITHOUT
         * fetching new HTML — all blocks are already in the form. Returns
         * false if any expected block is missing (fallback to AJAX).
         *
         * @param {string} section
         * @returns {boolean}
         */
        trySwitchLocalSection(section) {
            if (!this.contentEl) {
                return false;
            }
            const blocks = this.contentEl.querySelectorAll('[data-section-block]');
            if (blocks.length === 0) {
                return false;
            }
            let found = false;
            blocks.forEach((b) => {
                const match = b.dataset.sectionBlock === section;
                b.hidden = !match;
                if (match) {
                    found = true;
                }
            });
            return found;
        },

        /**
         * Load panel HTML via AJAX and swap content + sidebar.
         *
         * @param {string} tab
         * @param {string} section
         */
        async loadPanel(tab, section) {
            if (this.loading && this.abortController) {
                this.abortController.abort();
            }

            this.loading = true;
            this.abortController = new AbortController();
            this.showLoading();

            try {
                const formData = new URLSearchParams();
                formData.append('action', 'sd_settings_panel');
                formData.append('nonce', SDAdminSettingsConfig.nonce);
                formData.append('tab', tab);
                formData.append('section', section);

                const resp = await fetch(SDAdminSettingsConfig.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: formData.toString(),
                    signal: this.abortController.signal
                });

                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }

                const json = await resp.json();

                if (!json.success) {
                    throw new Error((json.data && json.data.message) || 'Request failed.');
                }

                const data = json.data || {};

                if (this.sidebarEl && typeof data.sidebar === 'string') {
                    this.sidebarEl.innerHTML = data.sidebar;
                }

                if (this.contentEl && typeof data.content === 'string') {
                    this.contentEl.innerHTML = data.content;
                }

                if (this.titleEl && typeof data.title === 'string') {
                    this.titleEl.textContent = data.title;
                }

                if (!section && data.defaultSection) {
                    this.state.section = data.defaultSection;
                    this.updateUrl();
                }

                const activeSection = this.state.section || (data.defaultSection || '');
                this.updateActiveSidebar(activeSection);
                this.updateHeaderButtons(this.state.tab, activeSection);
                this.clearNotices();
                this.rebindPanels();
            } catch (err) {
                if (err.name === 'AbortError') {
                    return;
                }
                console.error('[SD Settings]', err);
                this.showNotice(SDAdminSettingsConfig.i18n.loadError + ' ' + err.message, 'error');
            } finally {
                this.loading = false;
                this.hideLoading();
            }
        },

        /**
         * Re-evaluate which header buttons are visible after a tab switch.
         *
         * @param {string} tab
         */
        updateHeaderButtons(tab, section) {
            const saveBtn = document.getElementById('sd-save-btn');
            const resetBtn = document.getElementById('sd-reset-btn');
            const activeSection =
                typeof section === 'string' ? section : this.state.section;
            // Save/Reset belong to any tab that owns persisted settings:
            // General, and Tools on its retention sub-section.
            const hasSettings =
                tab === 'general' ||
                (tab === 'tools' && activeSection === 'retention');

            if (saveBtn) saveBtn.hidden = !hasSettings;
            if (resetBtn) resetBtn.hidden = !hasSettings;
            if (this.addProfileBtn) this.addProfileBtn.hidden = (tab !== 'providers');
        },

        /**
         * Prevent the browser from natively submitting settings forms (e.g.
         * pressing Enter in a text/number field). The General tab has no
         * no-JS POST fallback; the header Save button and the per-form JS
         * handlers own the submission. Composes safely with the provider and
         * gateway handlers (both also call preventDefault).
         */
        bindNativeSubmitGuards() {
            if (!this.contentEl) {
                return;
            }
            this.contentEl.querySelectorAll('form.sd-settings-form').forEach((form) => {
                if (form.dataset.sdSubmitGuarded === '1') {
                    return;
                }
                form.dataset.sdSubmitGuarded = '1';
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                });
            });
        },

        /**
         * Re-wire all panel controls after a DOM swap (idempotent).
         */
        rebindPanels() {
            this.bindToggleSwitches();
            this.bindFormEvents();
            this.bindProviderForm();
            this.bindToolsPanels();
            this.bindNativeSubmitGuards();
        },

        showLoading() {
            if (!this.contentEl) {
                return;
            }
            this.contentEl.innerHTML =
                '<div class="sd-settings-panel__loading">' +
                '<div class="sd-settings-panel__spinner"></div>' +
                '<div>' + SDAdminSettingsConfig.i18n.loading + '</div>' +
                '</div>';
        },

        hideLoading() {
            /* no-op — content is replaced after load. */
        },

        showNotice(message, type) {
            if (!this.contentEl) {
                return;
            }
            // Auto-remove previous notices before showing the new one.
            this.contentEl.querySelectorAll('.sd-settings-notice').forEach((n) => n.remove());
            const cls = 'sd-settings-notice sd-settings-notice--' + (type || 'info');
            const div = document.createElement('div');
            div.className = cls;
            div.setAttribute('role', 'status');
            div.textContent = message;
            const panel = this.contentEl.querySelector('.sd-settings-panel');
            if (panel) {
                panel.insertBefore(div, panel.firstChild);
            } else {
                this.contentEl.prepend(div);
            }
        },

        clearNotices() {
            if (!this.contentEl) {
                return;
            }
            this.contentEl.querySelectorAll('.sd-settings-notice').forEach((el) => el.remove());
        },

        hasUnsavedChanges() {
            if (!this.contentEl) {
                return false;
            }
            const form = this.contentEl.querySelector('form.sd-settings-form');
            return !!(form && form.dataset.dirty === '1');
        },

        markDirty() {
            if (!this.contentEl) {
                return;
            }
            const form = this.contentEl.querySelector('form.sd-settings-form');
            if (form) {
                form.dataset.dirty = '1';
            }
        },

        markClean() {
            if (!this.contentEl) {
                return;
            }
            const form = this.contentEl.querySelector('form.sd-settings-form');
            if (form) {
                form.dataset.dirty = '0';
            }
        },

        bindFormEvents() {
            if (!this.contentEl) {
                return;
            }
            // Generic dirty-marking for all inputs not already bound.
            this.contentEl.querySelectorAll('input, select, textarea').forEach((el) => {
                if (el.dataset.sdDirtyBound === '1') return;
                el.dataset.sdDirtyBound = '1';
                el.addEventListener('input', () => this.markDirty());
                el.addEventListener('change', () => this.markDirty());
            });
        },

        bindToggleSwitches() {
            if (!this.contentEl) {
                return;
            }

            // Iterate all toggle-group wrappers (toggle + number pairs).
            this.contentEl.querySelectorAll('.sd-toggle-group').forEach((wrapper) => {
                const checkbox = wrapper.querySelector('input[type="checkbox"]');
                const wrapId = wrapper.dataset.controls;
                const condWrap = wrapId ? document.getElementById(wrapId) : null;
                if (!checkbox || !condWrap) {
                    return;
                }
                if (checkbox.dataset.sdGroupBound === '1') {
                    return;
                }
                checkbox.dataset.sdGroupBound = '1';

                const sync = () => {
                    const isOn = checkbox.checked;
                    wrapper.classList.toggle('sd-toggle-state--active', isOn);
                    wrapper.classList.toggle('sd-toggle-state--inactive', !isOn);
                    checkbox.setAttribute('aria-checked', isOn ? 'true' : 'false');
                    condWrap.hidden = !isOn;
                    const num = condWrap.querySelector('input[type="number"]');
                    const zero = condWrap.querySelector('input[type="hidden"]');
                    if (num) {
                        num.disabled = !isOn;
                        if (!isOn && !num.dataset.sdLastOnValue) {
                            num.dataset.sdLastOnValue = num.value;
                        }
                    }
                    if (zero) {
                        zero.disabled = isOn;
                    }
                    this.syncToggleLabels(wrapper, isOn);
                };

                checkbox.addEventListener('change', () => {
                    this.markDirty();
                    sync();
                });

                sync();
            });

            // Standalone toggles (no conditional input) need dirty marking AND
            // hidden-zero companion management (mirrors the toggle_number logic
            // so that OFF always submits 0 and ON never double-submits).
            this.contentEl.querySelectorAll('.sd-toggle input[type="checkbox"]').forEach((input) => {
                if (input.dataset.sdToggleBound === '1') {
                    return;
                }
                input.dataset.sdToggleBound = '1';
                if (input.closest('.sd-toggle-group')) {
                    return;
                }
                const wrapper = input.closest('.sd-toggle');
                const zero = wrapper ? wrapper.querySelector('input[type="hidden"]') : null;
                const syncStandalone = () => {
                    input.setAttribute('aria-checked', input.checked ? 'true' : 'false');
                    if (zero) {
                        zero.disabled = input.checked;
                    }
                };
                input.addEventListener('change', () => {
                    syncStandalone();
                    this.markDirty();
                });
                syncStandalone();
            });

            // Choice toggles (segmented switch: e.g. Text vs Button).
            this.contentEl.querySelectorAll('[data-sd-choice-toggle]').forEach((wrapper) => {
                if (wrapper.dataset.sdChoiceBound === '1') return;
                wrapper.dataset.sdChoiceBound = '1';
                const btn = wrapper.querySelector('.sd-choice-toggle__track');
                const hidden = wrapper.querySelector('input[type="hidden"]');
                if (!btn || !hidden) return;
                const onVal = wrapper.dataset.onValue || 'button';
                const offVal = wrapper.dataset.offValue || 'text';
                // Optional per-choice hint rendered next to the switch. Both
                // texts are server-localized and travel in data attributes.
                const help = hidden.id
                    ? this.contentEl.querySelector(
                          '[data-sd-choice-help="' + hidden.id + '"]'
                      )
                    : null;
                const syncChoice = () => {
                    const isOn = hidden.value === onVal;
                    btn.setAttribute('aria-checked', isOn ? 'true' : 'false');
                    btn.querySelector('.sd-choice-toggle__label--on')
                        .classList.toggle('is-active', isOn);
                    btn.querySelector('.sd-choice-toggle__label--off')
                        .classList.toggle('is-active', !isOn);
                    if (help) {
                        const text = isOn
                            ? help.dataset.helpOn
                            : help.dataset.helpOff;
                        if (text) {
                            help.textContent = text;
                        }
                    }
                };
                btn.addEventListener('click', () => {
                    const current = hidden.value === onVal;
                    hidden.value = current ? offVal : onVal;
                    this.markDirty();
                    syncChoice();
                });
                syncChoice();
            });

            this.bindFormEvents();
        },

        /**
         * Highlight the on/off label next to the toggle.
         *
         * @param {HTMLElement} wrapper
         * @param {boolean} isOn
         */
        syncToggleLabels(wrapper, isOn) {
            const on = wrapper.querySelector('.sd-toggle__label--on');
            const off = wrapper.querySelector('.sd-toggle__label--off');
            if (on) on.classList.toggle('sd-toggle__label--active', isOn);
            if (off) off.classList.toggle('sd-toggle__label--active', !isOn);
        },

        /**
         * Collect the form into a URLSearchParams body for AJAX submit.
         *
         * We build FormData manually so that disabled fields (the 0 hidden
         * inputs for OFF toggles) are correctly included when OFF and
         * omitted when ON, matching browser behavior for disabled controls.
         */
        buildSaveFormData() {
            if (!this.contentEl) {
                return null;
            }
            const form = this.contentEl.querySelector('form.sd-settings-form');
            if (!form) {
                return null;
            }
            const body = new URLSearchParams();
            body.append('action', 'sd_settings_save');
            body.append('nonce', SDAdminSettingsConfig.nonce);
            body.append('tab', this.state.tab);
            body.append('section', this.state.section);

            // Collect all non-disabled, non-button form elements.
            // Skip fields that belong to the no-JS POST fallback (action/sd_nonce/sd_tab)
            // — the AJAX action, nonce, tab, and section are set explicitly above.
            const AJAX_SKIP_NAMES = { action: true, sd_nonce: true, sd_tab: true };
            form.querySelectorAll('input, select, textarea').forEach((el) => {
                if (el.disabled) {
                    return;
                }
                if (!el.name) {
                    return;
                }
                if (Object.prototype.hasOwnProperty.call(AJAX_SKIP_NAMES, el.name)) {
                    return;
                }
                if (el.tagName === 'BUTTON') {
                    return;
                }
                if (el.type === 'submit' || el.type === 'button' || el.type === 'reset') {
                    return;
                }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    if (el.checked) {
                        body.append(el.name, el.value);
                    }
                    return;
                }
                body.append(el.name, el.value);
            });

            return body;
        },

        submitCurrentForm() {
            if (!this.contentEl) {
                return;
            }
            const form = this.contentEl.querySelector('form.sd-settings-form');

            // Tools > retention has its own small form; route it through the
            // shared section-save path so the header button works there too.
            if (
                form &&
                this.state.tab === 'tools' &&
                form.id === 'sd-retention-form'
            ) {
                this.submitSectionForm(form, 'tools', 'retention');
                return;
            }

            if (!form || this.state.tab !== 'general') {
                if (form) form.submit();
                return;
            }

            const body = this.buildSaveFormData();
            if (!body) {
                return;
            }

            const saveBtn = document.getElementById('sd-save-btn');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.dataset.originalText = saveBtn.textContent;
                saveBtn.textContent = SDAdminSettingsConfig.i18n.saving;
            }

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        // Error notice is inserted into the existing panel
                        // (we don't swap content on error, so it persists).
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveError,
                            'error'
                        );
                        return;
                    }

                    const data = json.data || {};

                    // Swap in the server-rendered fresh panel FIRST so the
                    // success notice is injected into the NEW DOM (otherwise
                    // showNotice() writes into contentEl which is then
                    // replaced a line later and the success message disappears
                    // before the user can see it).
                    if (this.sidebarEl && typeof data.sidebar === 'string') {
                        this.sidebarEl.innerHTML = data.sidebar;
                    }
                    if (this.contentEl && typeof data.content === 'string') {
                        this.contentEl.innerHTML = data.content;
                    }
                    if (this.titleEl && typeof data.title === 'string') {
                        this.titleEl.textContent = data.title;
                    }
                    this.updateActiveSidebar(this.state.section);
                    this.rebindPanels();
                    this.markClean();

                    // Now inject the success notice into the freshly-rendered
                    // panel so it is visible (green success).
                    this.showNotice(
                        (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveSuccess,
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.saveError + ' ' + err.message, 'error');
                })
                .finally(() => {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = saveBtn.dataset.originalText || saveBtn.textContent;
                    }
                });
        },

        /**
         * Swap the sidebar/content/title from an AJAX payload and rebind
         * controls. When the server reports a new active `section` (provider
         * save/delete), the URL and sidebar highlight follow it.
         *
         * @param {Object} data
         */
        applyPayload(data) {
            if (this.sidebarEl && typeof data.sidebar === 'string') {
                this.sidebarEl.innerHTML = data.sidebar;
            }
            if (this.contentEl && typeof data.content === 'string') {
                this.contentEl.innerHTML = data.content;
            }
            if (this.titleEl && typeof data.title === 'string') {
                this.titleEl.textContent = data.title;
            }
            if (typeof data.section === 'string' && data.section !== '') {
                this.state.section = data.section;
                this.updateUrl();
            }
            this.updateActiveSidebar(this.state.section);
            this.rebindPanels();
            this.markClean();
        },

        /**
         * Wire the Providers-tab profile editor (form submit + delete button).
         * Idempotent: elements already bound carry a dataset marker.
         */
        bindProviderForm() {
            if (!this.contentEl) {
                return;
            }

            const form = this.contentEl.querySelector('form#sd-provider-form');
            if (form && form.dataset.sdProviderBound !== '1') {
                form.dataset.sdProviderBound = '1';
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.submitProviderForm(form);
                });
            }

            // Remote-downloads rollout gate (Providers "gateway").
            // This small form has its own Save button because the header
            // Save/Reset actions are only visible on the General tab.
            const gatewayForm = this.contentEl.querySelector('form#sd-gateway-form');
            if (gatewayForm && gatewayForm.dataset.sdGatewayBound !== '1') {
                gatewayForm.dataset.sdGatewayBound = '1';
                gatewayForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.submitGatewayForm(gatewayForm);
                });
            }

            // Data-retention policy (Tools "db-optimize"). Same pattern as
            // the gateway form: its own Save button, its own tab/section.
            const retentionForm = this.contentEl.querySelector('form#sd-retention-form');
            if (retentionForm && retentionForm.dataset.sdRetentionBound !== '1') {
                retentionForm.dataset.sdRetentionBound = '1';
                retentionForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.submitSectionForm(retentionForm, 'tools', 'retention');
                });
            }

            // Endpoint + Secret Reference only apply to the remote
            // (download_host) provider. Show/hide them as the provider
            // select changes; the server render already marks them hidden
            // for local profiles.
            const providerSelect = this.contentEl.querySelector('#sd-profile-provider');
            if (providerSelect && providerSelect.dataset.sdProviderSyncBound !== '1') {
                providerSelect.dataset.sdProviderSyncBound = '1';
                const syncRemoteRows = () => {
                    const isRemote = providerSelect.value === 'download_host';
                    this.contentEl.querySelectorAll('.sd-profile-remote-row').forEach((row) => {
                        row.hidden = !isRemote;
                        row.setAttribute('aria-hidden', isRemote ? 'false' : 'true');
                    });
                };
                providerSelect.addEventListener('change', () => {
                    syncRemoteRows();
                    this.markDirty();
                });
                syncRemoteRows();
            }

            this.contentEl.querySelectorAll('[data-sd-profile-delete]').forEach((btn) => {
                if (btn.dataset.sdProfileDeleteBound === '1') {
                    return;
                }
                btn.dataset.sdProfileDeleteBound = '1';
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.deleteProfile(btn.dataset.sdProfileDelete);
                });
            });
        },

        /**
         * Submit the provider profile form via AJAX (wp_ajax_sd_provider_save).
         * On success the fresh sidebar + content are swapped in BEFORE the
         * success notice is injected (same ordering as the General tab save).
         *
         * @param {HTMLFormElement} form
         */
        submitProviderForm(form) {
            const body = new URLSearchParams();
            body.append('action', 'sd_provider_save');
            body.append('nonce', SDAdminSettingsConfig.providerNonce);
            body.append('tab', 'providers');
            body.append('section', this.state.section);

            // Skip the no-JS nonce field; the explicit provider nonce wins.
            const AJAX_SKIP_NAMES = { action: true, sd_provider_nonce: true };
            form.querySelectorAll('input, select, textarea').forEach((el) => {
                if (el.disabled) {
                    return;
                }
                if (!el.name) {
                    return;
                }
                if (Object.prototype.hasOwnProperty.call(AJAX_SKIP_NAMES, el.name)) {
                    return;
                }
                if (el.type === 'submit' || el.type === 'button' || el.type === 'reset') {
                    return;
                }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    if (el.checked) {
                        body.append(el.name, el.value);
                    }
                    return;
                }
                body.append(el.name, el.value);
            });

            const saveBtn = form.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.dataset.originalText = saveBtn.textContent;
                saveBtn.textContent = SDAdminSettingsConfig.i18n.savingProfile;
            }

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveProfileError,
                            'error'
                        );
                        return;
                    }

                    const data = json.data || {};
                    this.applyPayload(data);
                    this.showNotice(
                        (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveProfileSuccess,
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.saveProfileError + ' ' + err.message, 'error');
                })
                .finally(() => {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = saveBtn.dataset.originalText || saveBtn.textContent;
                    }
                });
        },

        /**
         * Submit the remote-downloads rollout form (Providers "gateway"
         * sub-section) via AJAX (wp_ajax_sd_settings_save). On success the
         * fresh sidebar + content are swapped in BEFORE the success notice is
         * injected (same ordering as every other settings save).
         *
         * @param {HTMLFormElement} form
         */
        submitGatewayForm(form) {
            this.submitSectionForm(form, 'providers', 'gateway');
        },

        /**
         * Save a self-contained section form (Providers "gateway" or Tools
         * "db-optimize") through the shared settings_save endpoint. On
         * success the refreshed panel is swapped in before the notice.
         *
         * @param {HTMLFormElement} form
         * @param {string} tab
         * @param {string} section
         */
        submitSectionForm(form, tab, section) {
            const body = new URLSearchParams();
            body.append('action', 'sd_settings_save');
            body.append('nonce', SDAdminSettingsConfig.nonce);
            body.append('tab', tab);
            body.append('section', section);

            form.querySelectorAll('input, select, textarea').forEach((el) => {
                if (el.disabled) {
                    return;
                }
                if (!el.name) {
                    return;
                }
                if (el.type === 'submit' || el.type === 'button' || el.type === 'reset') {
                    return;
                }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    if (el.checked) {
                        body.append(el.name, el.value);
                    }
                    return;
                }
                body.append(el.name, el.value);
            });

            const saveBtn = form.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.dataset.originalText = saveBtn.textContent;
                saveBtn.textContent = SDAdminSettingsConfig.i18n.saving;
            }

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveError,
                            'error'
                        );
                        return;
                    }

                    const data = json.data || {};
                    this.applyPayload(data);
                    this.showNotice(
                        (json.data && json.data.message) || SDAdminSettingsConfig.i18n.saveSuccess,
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.saveError + ' ' + err.message, 'error');
                })
                .finally(() => {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = saveBtn.dataset.originalText || saveBtn.textContent;
                    }
                });
        },

        /**
         * Delete a provider profile via AJAX (wp_ajax_sd_provider_delete) with
         * a two-step confirmation. On success the sidebar + content are swapped
         * and the active section follows the server-provided default.
         *
         * @param {string} id
         */
        deleteProfile(id) {
            if (!window.confirm(SDAdminSettingsConfig.i18n.confirmDelete)) {
                return;
            }

            const body = new URLSearchParams();
            body.append('action', 'sd_provider_delete');
            body.append('nonce', SDAdminSettingsConfig.providerNonce);
            body.append('id', String(id));

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.deleteError,
                            'error'
                        );
                        return;
                    }

                    const data = json.data || {};
                    this.applyPayload(data);
                    this.showNotice(
                        (json.data && json.data.message) || SDAdminSettingsConfig.i18n.deleteSuccess,
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.deleteError + ' ' + err.message, 'error');
                });
        },

        /**
         * Wire the Tools-tab purge buttons (db-optimize panel) and user-limits form.
         * Idempotent: elements already bound carry a dataset marker.
         */
        bindToolsPanels() {
            if (!this.contentEl) {
                return;
            }

            const clearForm = this.contentEl.querySelector('form#sd-clear-restrictions-form');
            if (clearForm && clearForm.dataset.sdClearBound !== '1') {
                clearForm.dataset.sdClearBound = '1';
                clearForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.clearUserRestrictions(clearForm);
                });
            }

            this.contentEl.querySelectorAll('[data-sd-tools-purge]').forEach((btn) => {
                if (btn.dataset.sdToolsBound === '1') {
                    return;
                }
                btn.dataset.sdToolsBound = '1';
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const confirmMsg = btn.dataset.sdToolsConfirm || SDAdminSettingsConfig.i18n.purgeError;
                    if (!window.confirm(confirmMsg)) {
                        return;
                    }
                    this.purgeTools(btn.dataset.sdToolsPurge);
                });
            });
        },

        /**
         * Clear rate-limit and quota restrictions for a specific User ID or IP address.
         *
         * @param {HTMLFormElement} form
         */
        clearUserRestrictions(form) {
            const input = form.querySelector('input[name="target"]');
            const target = input ? input.value.trim() : '';

            if (!target) {
                this.showNotice(SDAdminSettingsConfig.i18n.purgeError || 'شناسه کاربر یا آدرس IP الزامی است.', 'error');
                return;
            }

            const btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                btn.dataset.originalText = btn.textContent;
                btn.textContent = SDAdminSettingsConfig.i18n.saving || 'در حال پردازش…';
            }

            const body = new URLSearchParams();
            body.append('action', 'sd_clear_user_restrictions');
            body.append('nonce', SDAdminSettingsConfig.nonce);
            body.append('target', target);

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.purgeError,
                            'error'
                        );
                        return;
                    }

                    if (input) {
                        input.value = '';
                    }

                    this.showNotice(
                        (json.data && json.data.message) || 'عملیات با موفقیت انجام شد.',
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.purgeError + ' ' + err.message, 'error');
                })
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = btn.dataset.originalText || btn.textContent;
                    }
                });
        },

        /**
         * Run a maintenance purge via AJAX (wp_ajax_sd_tools_purge). On
         * success the fresh db-optimize panel is swapped in BEFORE the
         * success notice is injected (same ordering as the other panels).
         *
         * @param {string} target
         */
        purgeTools(target) {
            const body = new URLSearchParams();
            body.append('action', 'sd_tools_purge');
            body.append('nonce', SDAdminSettingsConfig.nonce);
            body.append('target', target);

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice(
                            (json.data && json.data.message) || SDAdminSettingsConfig.i18n.purgeError,
                            'error'
                        );
                        return;
                    }

                    const data = json.data || {};
                    this.applyPayload(data);
                    this.showNotice(
                        (json.data && json.data.message) || SDAdminSettingsConfig.i18n.purgeSuccess,
                        'success'
                    );
                })
                .catch((err) => {
                    console.error('[SD Settings]', err);
                    this.showNotice(SDAdminSettingsConfig.i18n.purgeError + ' ' + err.message, 'error');
                });
        },

        resetCurrentSection() {
            if (!window.confirm(SDAdminSettingsConfig.i18n.confirmReset)) {
                return;
            }

            const formData = new URLSearchParams();
            formData.append('action', 'sd_settings_reset');
            formData.append('nonce', SDAdminSettingsConfig.nonce);
            formData.append('tab', this.state.tab);
            formData.append('section', this.state.section);

            fetch(SDAdminSettingsConfig.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: formData.toString()
            })
                .then((r) => r.json())
                .then((json) => {
                    if (!json.success) {
                        this.showNotice((json.data && json.data.message) || SDAdminSettingsConfig.i18n.loadError, 'error');
                        return;
                    }

                    const data = json.data || {};
                    if (this.sidebarEl && typeof data.sidebar === 'string') {
                        this.sidebarEl.innerHTML = data.sidebar;
                    }
                    if (this.contentEl && typeof data.content === 'string') {
                        this.contentEl.innerHTML = data.content;
                    }
                    if (this.titleEl && typeof data.title === 'string') {
                        this.titleEl.textContent = data.title;
                    }
                    this.updateActiveSidebar(this.state.section);
                    this.rebindPanels();
                    this.markClean();

                    // Inject success notice after the DOM swap so it is
                    // visible in the freshly-rendered panel.
                    this.showNotice(SDAdminSettingsConfig.i18n.resetSuccess, 'success');
                })
                .catch((err) => {
                    this.showNotice(SDAdminSettingsConfig.i18n.loadError + ' ' + err.message, 'error');
                });
        }
    };

    window.SDAdminSettings = SDAdminSettings;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => SDAdminSettings.init());
    } else {
        SDAdminSettings.init();
    }
})();
