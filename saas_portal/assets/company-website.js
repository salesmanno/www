'use strict';

(function initCompanyWebsiteEditor() {
    const NAV_STYLES = [
        { key: 'line', label: 'Understrek', desc: 'Standard understrek under aktiv fane' },
        { key: 'none', label: 'Ingen indikator', desc: 'Ingen aktiv markering; navigasjonen vises normalt' },
        { key: 'micro_dot', label: 'Mikroprikk', desc: 'Liten prikk under aktiv fane' },
        { key: 'top_accent', label: 'Topplinje', desc: 'Kort fargelinje over aktiv fane' },
        { key: 'outline_capsule', label: 'Kapsel', desc: 'Omriss rundt aktiv fane' },
        { key: 'tonal_backdrop', label: 'Tonal bakgrunn', desc: 'Svak bakgrunn på aktiv fane' },
        { key: 'recessed_brackets', label: 'Hjørneklammer', desc: 'Hjørneklammer rundt aktiv fane' },
        { key: 'slim_underline', label: 'Tynn understrek', desc: 'Tynn linje på tekstbredden' },
        { key: 'editorial_offset', label: 'Redaksjonell', desc: 'Redaksjonell linje- og markørstil' },
        { key: 'stepped_arch', label: 'Trinn / arkiv', desc: 'Trinnformet arkivfane; bakgrunn følger alpha' },
        { key: 'split_brutalist', label: 'Split brutalist', desc: 'Delt mørk/lys flate; bakgrunn følger alpha' },
        { key: 'minimalist_index', label: 'Indeks', desc: 'Nummererte faner med skillelinjer' },
        { key: 'frosted_gallery', label: 'Frostet galleri', desc: 'Halvgjennomsiktig galleristil; følger alpha' }
    ];

    const CORE_FIELDS = ['navigation_style', 'header_bg_alpha', 'nav_bg_alpha', 'nav_style'];

    const state = {
        loaded: false,
        loading: false,
        saving: false,
        activeSection: 'chrome',
        saved: {},
        draft: {
            navigation_style: 'top',
            nav_position: 'center',
            nav_style: 'line',
            header_layout: 'standard',
            logo_position: 'left',
            header_mode: 'dynamic',
            footer_mode: 'dynamic',
            footer_layout: 'standard',
            socials_position: 'footer',
            header_bg_alpha: 1,
            nav_bg_alpha: 1,
            header_bg_color: '#FFFFFF',
            body_bg_color: '#FFFFFF',
            primary_color: '#28635C',
            header_text_color: '#111827',
            button_style: 'rounded'
        },
        savedExtra: {},
        draftExtra: {},
        extraMeta: [],
        availableFields: new Set(CORE_FIELDS),
        missingCoreFields: [],
        preview: {
            company_name: '',
            site_title: '',
            primary_color: '#28635C',
            header_bg_color: '#FFFFFF',
            header_text_color: '#111827',
            body_bg_color: '#FFFFFF',
            backdrop_image_url: ''
        }
    };

    const el = {
        tab: document.getElementById('website-tab'),
        pane: document.getElementById('website'),
        form: document.getElementById('companyWebsiteForm'),
        status: document.getElementById('websiteEditorStatus'),
        schemaWarning: document.getElementById('websiteSchemaWarning'),
        dirtyCount: document.getElementById('websiteDirtyCount'),
        saveBtn: document.getElementById('websiteSaveBtn'),
        resetBtn: document.getElementById('websiteResetBtn'),
        subnavBtns: document.querySelectorAll('[data-ws-section]'),
        panels: document.querySelectorAll('[data-ws-panel]'),
        placementInputs: document.querySelectorAll('input[name="website_navigation_style"]'),
        placementNote: document.getElementById('websitePlacementNote'),
        headerSlider: document.getElementById('websiteHeaderAlphaSlider'),
        headerNumber: document.getElementById('websiteHeaderAlphaNumber'),
        headerPct: document.getElementById('websiteHeaderAlphaPct'),
        navSlider: document.getElementById('websiteNavAlphaSlider'),
        navNumber: document.getElementById('websiteNavAlphaNumber'),
        navPct: document.getElementById('websiteNavAlphaPct'),
        effectiveBadge: document.getElementById('websiteEffectiveAlphaBadge'),
        navStyleSelect: document.getElementById('ws_nav_style'),
        navStyleDesc: document.getElementById('websiteNavStyleDesc'),
        previewCanvas: document.getElementById('websitePreviewCanvas'),
        previewShell: document.getElementById('websitePreviewShell'),
        previewHeader: document.getElementById('websitePreviewHeader'),
        previewNav: document.getElementById('websitePreviewNav'),
        previewBrand: document.getElementById('websitePreviewBrand'),
        previewSocialsHeader: document.getElementById('websitePreviewSocialsHeader'),
        previewSocialsNav: document.getElementById('websitePreviewSocialsNav'),
        previewBackdropNote: document.getElementById('websitePreviewBackdropNote'),
        presetBtns: document.querySelectorAll('[data-alpha-preset]'),
        fieldWraps: document.querySelectorAll('[data-ws-field-wrap]'),
        fieldInputs: document.querySelectorAll('[data-ws-field]'),
        colorPickers: document.querySelectorAll('[data-ws-color-picker]'),
        extraWrap: document.getElementById('websiteExtraFieldsWrap'),
        extraGrid: document.getElementById('websiteExtraFieldsGrid')
    };

    if (!el.tab || !el.form) return;

    function clampAlpha(value) {
        let num = Number(value);
        if (!Number.isFinite(num)) return 1;
        if (num > 1 && num <= 100) num = num / 100;
        return Math.round(Math.min(1, Math.max(0, num)) * 100) / 100;
    }

    function hexToRgb(hex, fallback) {
        const raw = typeof hex === 'string' ? hex.trim() : '';
        const match = /^#?([0-9a-f]{6}|[0-9a-f]{3})$/i.exec(raw);
        if (!match) return fallback;
        let h = match[1];
        if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
    }

    function rgba(hex, alpha, fallbackRgb) {
        const [r, g, b] = hexToRgb(hex, fallbackRgb);
        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    function effectiveAlphas(d) {
        const h = clampAlpha(d.header_bg_alpha);
        const n = clampAlpha(d.nav_bg_alpha);
        if (d.navigation_style === 'header') {
            const m = Math.min(h, n);
            return { header: m, nav: m };
        }
        return { header: h, nav: n };
    }

    function getChangedSettings() {
        const changed = {};
        Object.keys(state.draft).forEach((key) => {
            if (!state.availableFields.has(key)) return;
            if (String(state.draft[key] ?? '') !== String(state.saved[key] ?? '')) {
                changed[key] = state.draft[key];
            }
        });
        return changed;
    }

    function getChangedExtra() {
        const changed = {};
        Object.keys(state.draftExtra).forEach((key) => {
            if (String(state.draftExtra[key] ?? '') !== String(state.savedExtra[key] ?? '')) {
                changed[key] = state.draftExtra[key];
            }
        });
        return changed;
    }

    function dirtyCount() {
        return Object.keys(getChangedSettings()).length + Object.keys(getChangedExtra()).length;
    }

    function setStatus(message, type) {
        el.status.replaceChildren();
        if (!message) return;
        const box = document.createElement('div');
        box.className = 'alert alert-' + (type || 'info') + ' py-2 mb-3 small';
        box.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        box.textContent = message;
        el.status.appendChild(box);
    }

    function switchSection(sectionKey) {
        state.activeSection = sectionKey;
        el.subnavBtns.forEach((btn) => {
            const active = btn.dataset.wsSection === sectionKey;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
        });
        el.panels.forEach((panel) => {
            panel.hidden = panel.dataset.wsPanel !== sectionKey;
        });
    }

    function buildNavStyleOptions() {
        el.navStyleSelect.replaceChildren();
        NAV_STYLES.forEach((style) => {
            const opt = document.createElement('option');
            opt.value = style.key;
            opt.textContent = `${style.label} (${style.key})`;
            el.navStyleSelect.appendChild(opt);
        });
    }

    function buildExtraFields() {
        el.extraGrid.replaceChildren();
        if (!state.extraMeta.length) {
            el.extraWrap.hidden = true;
            return;
        }
        el.extraWrap.hidden = false;
        state.extraMeta.forEach((field) => {
            const col = document.createElement('div');
            col.className = field.kind === 'textarea' ? 'col-12' : 'col-md-6';

            const label = document.createElement('label');
            label.className = 'form-label small fw-semibold mb-1';
            label.htmlFor = 'ws_extra_' + field.name;
            label.textContent = field.name;

            if (field.kind === 'bool') {
                const wrap = document.createElement('div');
                wrap.className = 'form-check form-switch mt-1';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.className = 'form-check-input';
                input.id = 'ws_extra_' + field.name;
                input.checked = state.draftExtra[field.name] === '1' || state.draftExtra[field.name] === 1;
                input.disabled = state.saving;
                input.addEventListener('change', () => {
                    state.draftExtra[field.name] = input.checked ? '1' : '0';
                    renderDirtyState();
                });
                label.className = 'form-check-label small';
                wrap.append(input, label);
                col.appendChild(wrap);
            } else if (field.kind === 'textarea') {
                const input = document.createElement('textarea');
                input.className = 'form-control form-control-sm font-monospace';
                input.rows = 2;
                input.id = 'ws_extra_' + field.name;
                input.value = state.draftExtra[field.name] ?? '';
                input.disabled = state.saving;
                input.addEventListener('input', () => {
                    state.draftExtra[field.name] = input.value;
                    renderDirtyState();
                });
                col.append(label, input);
            } else {
                const input = document.createElement('input');
                input.type = field.kind === 'number' ? 'number' : 'text';
                if (field.kind === 'number') input.step = 'any';
                input.className = 'form-control form-control-sm';
                input.id = 'ws_extra_' + field.name;
                input.value = state.draftExtra[field.name] ?? '';
                input.disabled = state.saving;
                input.addEventListener('input', () => {
                    state.draftExtra[field.name] = input.value;
                    renderDirtyState();
                });
                col.append(label, input);
            }
            el.extraGrid.appendChild(col);
        });
    }

    function renderPreview() {
        const d = state.draft;
        const eff = effectiveAlphas(d);
        const primaryColor = d.primary_color || state.preview.primary_color || '#28635C';
        const headerBgColor = d.header_bg_color || state.preview.header_bg_color || '#FFFFFF';
        const headerTextColor = d.header_text_color || state.preview.header_text_color || '#111827';
        const bodyBgColor = d.body_bg_color || state.preview.body_bg_color || '#FFFFFF';
        const backdropUrl = String(d.backdrop_image_url || state.preview.backdrop_image_url || '').trim();
        const navPos = String(d.nav_position || 'center');
        const navInSeparateHeader = d.navigation_style === 'top' && navPos.startsWith('header ');

        el.previewShell.dataset.placement = d.navigation_style || 'top';
        el.previewShell.dataset.navStyle = d.nav_style || 'line';
        el.previewShell.dataset.navPosition = navPos;
        el.previewShell.style.setProperty('--ws-primary', primaryColor);
        el.previewShell.style.setProperty('--ws-header-text', headerTextColor);
        el.previewShell.style.setProperty('--ws-header-alpha', String(eff.header));
        el.previewShell.style.setProperty('--ws-nav-alpha', String(eff.nav));
        el.previewCanvas.style.backgroundColor = bodyBgColor;

        // Alpha only affects background surfaces, never content opacity, and never applies blur
        el.previewHeader.style.backgroundColor = rgba(headerBgColor, eff.header, [255, 255, 255]);
        el.previewHeader.style.color = headerTextColor;
        el.previewHeader.style.borderBottomColor = `rgba(41, 60, 64, ${(eff.header * 0.14).toFixed(2)})`;

        if (d.navigation_style === 'header' || navInSeparateHeader) {
            el.previewNav.style.backgroundColor = 'transparent';
        } else if (d.nav_style === 'split_brutalist') {
            el.previewNav.style.backgroundColor = `rgba(24, 24, 27, ${eff.nav})`;
        } else {
            // Documented: nav background defaults to white (--navbar-bg-color) modulated by nav_bg_alpha
            el.previewNav.style.backgroundColor = `rgba(255, 255, 255, ${eff.nav})`;
        }

        // Social icons slot visibility
        const socialsPos = String(d.socials_position || 'footer');
        const showHeaderSocials = socialsPos.startsWith('header') || (d.navigation_style === 'top' && ['left', 'center', 'right'].includes(socialsPos));
        const showNavSocials = socialsPos.startsWith('nav') || (d.navigation_style !== 'top' && socialsPos !== 'footer');
        el.previewSocialsHeader.hidden = !showHeaderSocials;
        el.previewSocialsNav.hidden = !showNavSocials;

        const brandName = (d.site_title && String(d.site_title).trim()) || state.preview.site_title || state.preview.company_name || 'Bedriftsnavn';
        el.previewBrand.textContent = brandName;
        el.previewBackdropNote.hidden = backdropUrl === '';
    }

    function renderDirtyState() {
        const count = dirtyCount();
        el.saveBtn.disabled = state.saving || !state.loaded || count === 0;
        el.resetBtn.disabled = state.saving || !state.loaded || count === 0;
        if (count > 0) {
            el.dirtyCount.hidden = false;
            el.dirtyCount.textContent = count === 1 ? '1 endring' : `${count} endringer`;
        } else {
            el.dirtyCount.hidden = true;
            el.dirtyCount.textContent = '';
        }
    }

    function render() {
        const d = state.draft;
        const eff = effectiveAlphas(d);

        el.placementInputs.forEach((input) => {
            input.checked = input.value === d.navigation_style;
            input.disabled = state.saving || !state.availableFields.has('navigation_style');
        });

        const hAlpha = clampAlpha(d.header_bg_alpha);
        el.headerSlider.value = String(hAlpha);
        el.headerNumber.value = hAlpha.toFixed(2);
        el.headerPct.textContent = Math.round(hAlpha * 100) + '%';
        const headerDisabled = state.saving || !state.availableFields.has('header_bg_alpha');
        el.headerSlider.disabled = headerDisabled;
        el.headerNumber.disabled = headerDisabled;

        const nAlpha = clampAlpha(d.nav_bg_alpha);
        el.navSlider.value = String(nAlpha);
        el.navNumber.value = nAlpha.toFixed(2);
        el.navPct.textContent = Math.round(nAlpha * 100) + '%';
        const navDisabled = state.saving || !state.availableFields.has('nav_bg_alpha');
        el.navSlider.disabled = navDisabled;
        el.navNumber.disabled = navDisabled;

        if (d.navigation_style === 'header') {
            el.placementNote.hidden = false;
            el.effectiveBadge.hidden = false;
            el.effectiveBadge.textContent =
                'Samlet bar-alpha: min(' + hAlpha.toFixed(2) + ', ' + nAlpha.toFixed(2) + ') = ' + Math.round(eff.header * 100) + '%';
        } else {
            el.placementNote.hidden = true;
            el.effectiveBadge.hidden = true;
        }

        el.navStyleSelect.value = d.nav_style || 'line';
        el.navStyleSelect.disabled = state.saving || !state.availableFields.has('nav_style');
        const activeStyle = NAV_STYLES.find((s) => s.key === el.navStyleSelect.value) || NAV_STYLES[0];
        el.navStyleDesc.textContent = activeStyle ? activeStyle.desc : '';

        el.fieldWraps.forEach((wrap) => {
            const name = wrap.dataset.wsFieldWrap;
            wrap.hidden = state.loaded && !state.availableFields.has(name);
        });

        el.fieldInputs.forEach((input) => {
            const name = input.dataset.wsField;
            if (!state.availableFields.has(name)) return;
            input.disabled = state.saving;
            if (input.type === 'checkbox') {
                input.checked = Boolean(Number(d[name]));
            } else {
                const val = d[name] ?? '';
                if (input.value !== String(val)) {
                    input.value = String(val);
                }
            }
        });

        el.colorPickers.forEach((picker) => {
            const name = picker.dataset.wsColorPicker;
            picker.disabled = state.saving || !state.availableFields.has(name);
            const val = String(d[name] || '').trim();
            if (/^#[0-9a-f]{6}$/i.test(val)) {
                picker.value = val;
            }
        });

        if (state.missingCoreFields.length > 0) {
            el.schemaWarning.hidden = false;
            el.schemaWarning.textContent =
                'Databasen mangler kolonnene ' + state.missingCoreFields.join(', ') +
                ' i tenant_website_general. Disse kan ikke lagres før kolonnene er opprettet.';
        } else {
            el.schemaWarning.hidden = true;
            el.schemaWarning.textContent = '';
        }

        renderDirtyState();
        renderPreview();
    }

    async function loadWebsiteSettings() {
        if (state.loading) return;
        state.loading = true;
        setStatus('Laster website-innstillinger…', 'info');
        try {
            const data = await portalRequest(
                '/saas_portal/api/company_website.php?company_id=' + encodeURIComponent(companyId)
            );
            state.availableFields = new Set(Array.isArray(data.schema?.available_fields) ? data.schema.available_fields : []);
            state.missingCoreFields = Array.isArray(data.schema?.missing_fields) ? data.schema.missing_fields : [];

            state.saved = Object.assign({}, data.settings || {});
            state.saved.header_bg_alpha = clampAlpha(state.saved.header_bg_alpha);
            state.saved.nav_bg_alpha = clampAlpha(state.saved.nav_bg_alpha);
            state.draft = Object.assign({}, state.saved);

            state.extraMeta = Array.isArray(data.extra_fields) ? data.extra_fields : [];
            state.savedExtra = {};
            state.extraMeta.forEach((f) => {
                state.savedExtra[f.name] = f.value ?? '';
            });
            state.draftExtra = Object.assign({}, state.savedExtra);

            state.preview = Object.assign({}, state.preview, data.preview || {});
            state.loaded = true;
            setStatus('', '');
            buildExtraFields();
            render();
        } catch (err) {
            setStatus(err.message || 'Kunne ikke laste website-innstillinger.', 'danger');
        } finally {
            state.loading = false;
        }
    }

    async function saveWebsiteSettings(event) {
        event.preventDefault();
        if (state.saving || !state.loaded) return;

        const changedSettings = getChangedSettings();
        const changedExtra = getChangedExtra();
        if (!Object.keys(changedSettings).length && !Object.keys(changedExtra).length) {
            return;
        }

        const payload = {
            company_id: companyId,
            csrf_token: portalCsrf,
            settings: changedSettings,
            extra_fields: changedExtra
        };

        state.saving = true;
        render();
        setStatus('Lagrer website-innstillinger…', 'info');

        try {
            const data = await portalRequest('/saas_portal/api/company_website.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            state.availableFields = new Set(Array.isArray(data.schema?.available_fields) ? data.schema.available_fields : []);
            state.missingCoreFields = Array.isArray(data.schema?.missing_fields) ? data.schema.missing_fields : [];
            state.saved = Object.assign({}, data.settings || {});
            state.saved.header_bg_alpha = clampAlpha(state.saved.header_bg_alpha);
            state.saved.nav_bg_alpha = clampAlpha(state.saved.nav_bg_alpha);
            state.draft = Object.assign({}, state.saved);

            state.extraMeta = Array.isArray(data.extra_fields) ? data.extra_fields : [];
            state.savedExtra = {};
            state.extraMeta.forEach((f) => {
                state.savedExtra[f.name] = f.value ?? '';
            });
            state.draftExtra = Object.assign({}, state.savedExtra);
            state.preview = Object.assign({}, state.preview, data.preview || {});

            buildExtraFields();
            setStatus(data.message || 'Website-innstillingene er lagret.', 'success');
        } catch (err) {
            setStatus(err.message || 'Kunne ikke lagre website-innstillingene.', 'danger');
        } finally {
            state.saving = false;
            render();
        }
    }

    // Sub-section switching
    el.subnavBtns.forEach((btn) => {
        btn.addEventListener('click', () => switchSection(btn.dataset.wsSection));
    });

    // Header/nav placement + alpha + nav_style bindings
    el.placementInputs.forEach((input) => {
        input.addEventListener('change', () => {
            if (!input.checked) return;
            state.draft.navigation_style = input.value;
            render();
        });
    });

    el.headerSlider.addEventListener('input', () => {
        state.draft.header_bg_alpha = clampAlpha(el.headerSlider.value);
        render();
    });
    el.headerNumber.addEventListener('change', () => {
        state.draft.header_bg_alpha = clampAlpha(el.headerNumber.value);
        render();
    });

    el.navSlider.addEventListener('input', () => {
        state.draft.nav_bg_alpha = clampAlpha(el.navSlider.value);
        render();
    });
    el.navNumber.addEventListener('change', () => {
        state.draft.nav_bg_alpha = clampAlpha(el.navNumber.value);
        render();
    });

    el.presetBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.alphaTarget;
            const val = clampAlpha(btn.dataset.alphaPreset);
            if (target === 'header' && state.availableFields.has('header_bg_alpha')) {
                state.draft.header_bg_alpha = val;
                render();
            } else if (target === 'nav' && state.availableFields.has('nav_bg_alpha')) {
                state.draft.nav_bg_alpha = val;
                render();
            }
        });
    });

    el.navStyleSelect.addEventListener('change', () => {
        if (state.saving || !state.availableFields.has('nav_style')) return;
        state.draft.nav_style = el.navStyleSelect.value;
        render();
    });

    // Curated field bindings
    const previewFields = new Set([
        'site_title', 'header_layout', 'logo_position', 'nav_position', 'socials_position',
        'header_bg_color', 'body_bg_color', 'primary_color', 'header_text_color', 'backdrop_image_url'
    ]);
    el.fieldInputs.forEach((input) => {
        const eventType = input.type === 'checkbox' || input.tagName === 'SELECT' ? 'change' : 'input';
        input.addEventListener(eventType, () => {
            const name = input.dataset.wsField;
            state.draft[name] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : input.value;
            renderDirtyState();
            const picker = document.querySelector(`[data-ws-color-picker="${name}"]`);
            if (picker && /^#[0-9a-f]{6}$/i.test(String(input.value).trim())) {
                picker.value = String(input.value).trim();
            }
            if (previewFields.has(name)) {
                renderPreview();
            }
        });
    });

    el.colorPickers.forEach((picker) => {
        const name = picker.dataset.wsColorPicker;
        picker.addEventListener('input', () => {
            state.draft[name] = picker.value.toUpperCase();
            const textInput = document.querySelector(`[data-ws-field="${name}"]`);
            if (textInput) textInput.value = state.draft[name];
            renderDirtyState();
            if (previewFields.has(name)) renderPreview();
        });
    });

    el.resetBtn.addEventListener('click', () => {
        state.draft = Object.assign({}, state.saved);
        state.draftExtra = Object.assign({}, state.savedExtra);
        setStatus('', '');
        buildExtraFields();
        render();
    });

    el.form.addEventListener('submit', saveWebsiteSettings);

    el.tab.addEventListener('shown.bs.tab', () => {
        if (!state.loaded) {
            loadWebsiteSettings();
        }
    });

    buildNavStyleOptions();
    switchSection('chrome');
    render();
    if (el.pane && el.pane.classList.contains('active')) {
        loadWebsiteSettings();
    }
})();
