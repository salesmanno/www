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
        { key: 'stepped_arch', label: 'Trinn / arkiv', desc: 'Trinnformet arkivfane; følger alpha' },
        { key: 'split_brutalist', label: 'Split brutalist', desc: 'Delt svart/hvit flate; følger alpha' },
        { key: 'minimalist_index', label: 'Indeks', desc: 'Nummererte faner med skillelinjer' },
        { key: 'frosted_gallery', label: 'Frostet galleri', desc: 'Glassaktig flate; blur følger alpha' }
    ];

    const CORE_FIELDS = ['navigation_style', 'header_bg_alpha', 'nav_bg_alpha', 'nav_style'];

    const state = {
        loaded: false,
        loading: false,
        saving: false,
        activeSection: 'header',
        saved: {},
        draft: {
            navigation_style: 'top',
            header_bg_alpha: 1,
            nav_bg_alpha: 1,
            nav_style: 'line'
        },
        savedExtra: {},
        draftExtra: {},
        extraMeta: [],
        availableFields: new Set(CORE_FIELDS),
        missingCoreFields: [],
        preview: {
            company_name: '',
            site_title: '',
            primary_color: '#28635c',
            header_bg_color: '#ffffff',
            nav_bg_color: '#f8faf8',
            header_bg_image: '',
            has_header_bg_image: false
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
        navStyleGrid: document.getElementById('websiteNavStyleGrid'),
        previewShell: document.getElementById('websitePreviewShell'),
        previewHeader: document.getElementById('websitePreviewHeader'),
        previewNav: document.getElementById('websitePreviewNav'),
        previewBrand: document.getElementById('websitePreviewBrand'),
        previewImageNote: document.getElementById('websitePreviewImageNote'),
        presetBtns: document.querySelectorAll('[data-alpha-preset]'),
        fieldWraps: document.querySelectorAll('[data-ws-field-wrap]'),
        fieldInputs: document.querySelectorAll('[data-ws-field]'),
        colorPickers: document.querySelectorAll('[data-ws-color-picker]'),
        extraWrap: document.getElementById('websiteExtraFieldsWrap'),
        extraGrid: document.getElementById('websiteExtraFieldsGrid')
    };

    if (!el.tab || !el.form) return;

    function clampAlpha(value) {
        const num = Number(value);
        if (!Number.isFinite(num)) return 1;
        return Math.round(Math.min(1, Math.max(0, num)) * 100) / 100;
    }

    function hexToRgb(hex, fallback) {
        const raw = typeof hex === 'string' ? hex.trim() : '';
        const match = /^#?([0-9a-f]{6}|[0-9a-f]{3})$/i.exec(raw);
        if (!match) return fallback;
        let h = match[1];
        if (h.length === 3) {
            h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        }
        return [
            parseInt(h.slice(0, 2), 16),
            parseInt(h.slice(2, 4), 16),
            parseInt(h.slice(4, 6), 16)
        ];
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

    function buildNavStyleCards() {
        el.navStyleGrid.replaceChildren();
        NAV_STYLES.forEach((style) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ws-style-card';
            btn.dataset.navStyle = style.key;
            btn.setAttribute('role', 'radio');
            btn.setAttribute('aria-checked', String(state.draft.nav_style === style.key));

            const swatch = document.createElement('span');
            swatch.className = 'ws-style-swatch ws-swatch-' + style.key;
            swatch.setAttribute('aria-hidden', 'true');
            const tab1 = document.createElement('span');
            tab1.className = 'ws-swatch-item';
            tab1.textContent = style.key === 'minimalist_index' ? '01' : 'Hjem';
            const tab2 = document.createElement('span');
            tab2.className = 'ws-swatch-item is-active';
            tab2.textContent = style.key === 'minimalist_index' ? '02' : 'Aktiv';
            const tab3 = document.createElement('span');
            tab3.className = 'ws-swatch-item';
            tab3.textContent = style.key === 'minimalist_index' ? '03' : 'Om';
            swatch.append(tab1, tab2, tab3);

            const copy = document.createElement('span');
            copy.className = 'ws-style-copy';
            const title = document.createElement('strong');
            title.textContent = style.label;
            const code = document.createElement('span');
            code.className = 'ws-style-key';
            code.textContent = style.key;
            const desc = document.createElement('small');
            desc.textContent = style.desc;
            copy.append(title, code, desc);

            btn.append(swatch, copy);
            btn.addEventListener('click', () => {
                if (state.saving || !state.availableFields.has('nav_style')) return;
                state.draft.nav_style = style.key;
                render();
            });
            el.navStyleGrid.appendChild(btn);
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
        const primaryColor = d.primary_color || state.preview.primary_color || '#28635c';
        const headerBgColor = d.header_bg_color || state.preview.header_bg_color || '#ffffff';
        const navBgColor = d.nav_bg_color || state.preview.nav_bg_color || headerBgColor;
        const headerBgImage = (d.header_bg_image || d.header_background_image || state.preview.header_bg_image || '').trim();

        el.previewShell.dataset.placement = d.navigation_style || 'top';
        el.previewShell.dataset.navStyle = d.nav_style || 'line';
        el.previewShell.style.setProperty('--ws-primary', primaryColor);
        el.previewShell.style.setProperty('--ws-header-alpha', String(eff.header));
        el.previewShell.style.setProperty('--ws-nav-alpha', String(eff.nav));

        el.previewHeader.style.backgroundColor = rgba(headerBgColor, eff.header, [255, 255, 255]);
        el.previewHeader.style.borderBottomColor = `rgba(41, 60, 64, ${(eff.header * 0.14).toFixed(2)})`;

        if (d.navigation_style === 'header') {
            el.previewNav.style.backgroundColor = 'transparent';
            el.previewNav.style.backdropFilter = 'none';
            el.previewNav.style.webkitBackdropFilter = 'none';
        } else if (d.nav_style === 'split_brutalist') {
            el.previewNav.style.backgroundColor = `rgba(24, 24, 27, ${eff.nav})`;
            el.previewNav.style.backdropFilter = 'none';
            el.previewNav.style.webkitBackdropFilter = 'none';
        } else if (d.nav_style === 'frosted_gallery') {
            el.previewNav.style.backgroundColor = rgba(navBgColor, eff.nav, [255, 255, 255]);
            const blurPx = eff.nav > 0 ? (eff.nav * 10).toFixed(1) : '0';
            el.previewNav.style.backdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
            el.previewNav.style.webkitBackdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
        } else {
            el.previewNav.style.backgroundColor = rgba(navBgColor, eff.nav, [248, 250, 248]);
            el.previewNav.style.backdropFilter = 'none';
            el.previewNav.style.webkitBackdropFilter = 'none';
        }

        if (d.navigation_style === 'header' && d.nav_style === 'frosted_gallery') {
            const blurPx = eff.header > 0 ? (eff.header * 10).toFixed(1) : '0';
            el.previewHeader.style.backdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
            el.previewHeader.style.webkitBackdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
        } else {
            el.previewHeader.style.backdropFilter = 'none';
            el.previewHeader.style.webkitBackdropFilter = 'none';
        }

        const brandName = (d.site_title && String(d.site_title).trim()) || state.preview.site_title || state.preview.company_name || 'Bedriftsnavn';
        el.previewBrand.textContent = brandName;
        el.previewImageNote.hidden = headerBgImage === '';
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

    function resolveFieldKey(name) {
        if (name === 'header_bg_image' && !state.availableFields.has('header_bg_image') && state.availableFields.has('header_background_image')) {
            return 'header_background_image';
        }
        return name;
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
                'Effektiv header-bakgrunn: min(' +
                hAlpha.toFixed(2) + ', ' +
                nAlpha.toFixed(2) + ') = ' +
                Math.round(eff.header * 100) + '%';
        } else {
            el.placementNote.hidden = true;
            el.effectiveBadge.hidden = true;
        }

        el.navStyleGrid.querySelectorAll('.ws-style-card').forEach((card) => {
            const selected = card.dataset.navStyle === d.nav_style;
            card.classList.toggle('is-selected', selected);
            card.setAttribute('aria-checked', String(selected));
            card.disabled = state.saving || !state.availableFields.has('nav_style');
        });

        // Show/hide optional curated fields based on active DB columns
        el.fieldWraps.forEach((wrap) => {
            const name = resolveFieldKey(wrap.dataset.wsFieldWrap);
            wrap.hidden = state.loaded ? !state.availableFields.has(name) : wrap.dataset.wsFieldWrap === 'header_bg_image';
        });

        el.fieldInputs.forEach((input) => {
            const name = resolveFieldKey(input.dataset.wsField);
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

    // Header/nav placement + alpha bindings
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

    // Curated field bindings
    el.fieldInputs.forEach((input) => {
        const eventType = input.type === 'checkbox' || input.tagName === 'SELECT' ? 'change' : 'input';
        input.addEventListener(eventType, () => {
            const name = resolveFieldKey(input.dataset.wsField);
            state.draft[name] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : input.value;
            renderDirtyState();
            if (['site_title', 'primary_color', 'header_bg_color', 'nav_bg_color', 'header_bg_image', 'header_background_image'].includes(name)) {
                const picker = document.querySelector(`[data-ws-color-picker="${name}"]`);
                if (picker && /^#[0-9a-f]{6}$/i.test(String(input.value).trim())) {
                    picker.value = String(input.value).trim();
                }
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
            renderPreview();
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

    buildNavStyleCards();
    switchSection('header');
    render();
    if (el.pane && el.pane.classList.contains('active')) {
        loadWebsiteSettings();
    }
})();
