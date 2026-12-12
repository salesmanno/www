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

    const state = {
        loaded: false,
        loading: false,
        saving: false,
        saved: null,
        draft: {
            navigation_style: 'top',
            header_bg_alpha: 1,
            nav_bg_alpha: 1,
            nav_style: 'line'
        },
        preview: {
            company_name: '',
            site_title: '',
            logo_url: '',
            primary_color: '#28635c',
            secondary_color: '#4a7c73',
            header_bg_color: '#ffffff',
            nav_bg_color: '#f8faf8',
            header_bg_image: '',
            has_header_bg_image: false
        },
        missingFields: []
    };

    const el = {
        tab: document.getElementById('website-tab'),
        pane: document.getElementById('website'),
        form: document.getElementById('companyWebsiteForm'),
        status: document.getElementById('websiteEditorStatus'),
        schemaWarning: document.getElementById('websiteSchemaWarning'),
        saveBtn: document.getElementById('websiteSaveBtn'),
        resetBtn: document.getElementById('websiteResetBtn'),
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
        previewCanvas: document.getElementById('websitePreviewCanvas'),
        previewShell: document.getElementById('websitePreviewShell'),
        previewHeader: document.getElementById('websitePreviewHeader'),
        previewNav: document.getElementById('websitePreviewNav'),
        previewBrand: document.getElementById('websitePreviewBrand'),
        previewImageNote: document.getElementById('websitePreviewImageNote'),
        presetBtns: document.querySelectorAll('[data-alpha-preset]')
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
        if (d.navigation_style === 'header') {
            const m = Math.min(d.header_bg_alpha, d.nav_bg_alpha);
            return { header: m, nav: m };
        }
        return { header: d.header_bg_alpha, nav: d.nav_bg_alpha };
    }

    function isDirty() {
        if (!state.saved) return false;
        return (
            state.draft.navigation_style !== state.saved.navigation_style ||
            state.draft.header_bg_alpha !== state.saved.header_bg_alpha ||
            state.draft.nav_bg_alpha !== state.saved.nav_bg_alpha ||
            state.draft.nav_style !== state.saved.nav_style
        );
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
                if (state.saving || state.missingFields.includes('nav_style')) return;
                state.draft.nav_style = style.key;
                render();
            });
            el.navStyleGrid.appendChild(btn);
        });
    }

    function renderPreview() {
        const d = state.draft;
        const p = state.preview;
        const eff = effectiveAlphas(d);

        el.previewShell.dataset.placement = d.navigation_style;
        el.previewShell.dataset.navStyle = d.nav_style;
        el.previewShell.style.setProperty('--ws-primary', p.primary_color || '#28635c');
        el.previewShell.style.setProperty('--ws-header-alpha', String(eff.header));
        el.previewShell.style.setProperty('--ws-nav-alpha', String(eff.nav));

        // Header background respects effective alpha; logo/title/icons remain opacity: 1
        el.previewHeader.style.backgroundColor = rgba(p.header_bg_color, eff.header, [255, 255, 255]);
        el.previewHeader.style.borderBottomColor = `rgba(41, 60, 64, ${(eff.header * 0.14).toFixed(2)})`;

        // Navigation background follows effective nav alpha across all 13 styles (including stepped_arch, split_brutalist, frosted_gallery)
        if (d.navigation_style === 'header') {
            el.previewNav.style.backgroundColor = 'transparent';
            el.previewNav.style.backdropFilter = 'none';
            el.previewNav.style.webkitBackdropFilter = 'none';
        } else if (d.nav_style === 'split_brutalist') {
            el.previewNav.style.backgroundColor = `rgba(24, 24, 27, ${eff.nav})`;
            el.previewNav.style.backdropFilter = 'none';
            el.previewNav.style.webkitBackdropFilter = 'none';
        } else if (d.nav_style === 'frosted_gallery') {
            el.previewNav.style.backgroundColor = rgba(p.nav_bg_color, eff.nav, [255, 255, 255]);
            const blurPx = eff.nav > 0 ? (eff.nav * 10).toFixed(1) : '0';
            el.previewNav.style.backdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
            el.previewNav.style.webkitBackdropFilter = blurPx === '0' ? 'none' : `blur(${blurPx}px)`;
        } else {
            el.previewNav.style.backgroundColor = rgba(p.nav_bg_color, eff.nav, [248, 250, 248]);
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

        el.previewBrand.textContent = p.site_title || p.company_name || 'Bedriftsnavn';

        if (p.has_header_bg_image) {
            el.previewImageNote.hidden = false;
        } else {
            el.previewImageNote.hidden = true;
        }
    }

    function render() {
        const d = state.draft;
        const eff = effectiveAlphas(d);

        el.placementInputs.forEach((input) => {
            input.checked = input.value === d.navigation_style;
            input.disabled = state.saving || state.missingFields.includes('navigation_style');
        });

        el.headerSlider.value = String(d.header_bg_alpha);
        el.headerNumber.value = d.header_bg_alpha.toFixed(2);
        el.headerPct.textContent = Math.round(d.header_bg_alpha * 100) + '%';
        const headerDisabled = state.saving || state.missingFields.includes('header_bg_alpha');
        el.headerSlider.disabled = headerDisabled;
        el.headerNumber.disabled = headerDisabled;

        el.navSlider.value = String(d.nav_bg_alpha);
        el.navNumber.value = d.nav_bg_alpha.toFixed(2);
        el.navPct.textContent = Math.round(d.nav_bg_alpha * 100) + '%';
        const navDisabled = state.saving || state.missingFields.includes('nav_bg_alpha');
        el.navSlider.disabled = navDisabled;
        el.navNumber.disabled = navDisabled;

        if (d.navigation_style === 'header') {
            el.placementNote.hidden = false;
            el.effectiveBadge.hidden = false;
            el.effectiveBadge.textContent =
                'Effektiv header-bakgrunn: min(' +
                d.header_bg_alpha.toFixed(2) + ', ' +
                d.nav_bg_alpha.toFixed(2) + ') = ' +
                Math.round(eff.header * 100) + '%';
        } else {
            el.placementNote.hidden = true;
            el.effectiveBadge.hidden = true;
        }

        el.navStyleGrid.querySelectorAll('.ws-style-card').forEach((card) => {
            const selected = card.dataset.navStyle === d.nav_style;
            card.classList.toggle('is-selected', selected);
            card.setAttribute('aria-checked', String(selected));
            card.disabled = state.saving || state.missingFields.includes('nav_style');
        });

        if (state.missingFields.length > 0) {
            el.schemaWarning.hidden = false;
            el.schemaWarning.textContent =
                'Databasen mangler kolonnene ' + state.missingFields.join(', ') +
                ' i tenant_website_general. Disse feltene kan ikke lagres før kolonnene er opprettet.';
        } else {
            el.schemaWarning.hidden = true;
            el.schemaWarning.textContent = '';
        }

        const dirty = isDirty();
        el.saveBtn.disabled = state.saving || !state.loaded || !dirty;
        el.resetBtn.disabled = state.saving || !state.loaded || !dirty;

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
            state.saved = {
                navigation_style: data.settings.navigation_style,
                header_bg_alpha: clampAlpha(data.settings.header_bg_alpha),
                nav_bg_alpha: clampAlpha(data.settings.nav_bg_alpha),
                nav_style: data.settings.nav_style
            };
            state.draft = Object.assign({}, state.saved);
            state.preview = Object.assign({}, state.preview, data.preview || {});
            state.missingFields = Array.isArray(data.schema?.missing_fields) ? data.schema.missing_fields : [];
            state.loaded = true;
            setStatus('', '');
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

        const payload = {
            company_id: companyId,
            csrf_token: portalCsrf
        };
        ['navigation_style', 'header_bg_alpha', 'nav_bg_alpha', 'nav_style'].forEach((field) => {
            if (!state.missingFields.includes(field)) {
                payload[field] = state.draft[field];
            }
        });

        state.saving = true;
        render();
        setStatus('Lagrer website-innstillinger…', 'info');

        try {
            const data = await portalRequest('/saas_portal/api/company_website.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            state.saved = {
                navigation_style: data.settings.navigation_style,
                header_bg_alpha: clampAlpha(data.settings.header_bg_alpha),
                nav_bg_alpha: clampAlpha(data.settings.nav_bg_alpha),
                nav_style: data.settings.nav_style
            };
            state.draft = Object.assign({}, state.saved);
            setStatus(data.message || 'Website-innstillingene er lagret.', 'success');
        } catch (err) {
            setStatus(err.message || 'Kunne ikke lagre website-innstillingene.', 'danger');
        } finally {
            state.saving = false;
            render();
        }
    }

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
            if (target === 'header' && !state.missingFields.includes('header_bg_alpha')) {
                state.draft.header_bg_alpha = val;
                render();
            } else if (target === 'nav' && !state.missingFields.includes('nav_bg_alpha')) {
                state.draft.nav_bg_alpha = val;
                render();
            }
        });
    });

    el.resetBtn.addEventListener('click', () => {
        if (!state.saved) return;
        state.draft = Object.assign({}, state.saved);
        setStatus('', '');
        render();
    });

    el.form.addEventListener('submit', saveWebsiteSettings);

    el.tab.addEventListener('shown.bs.tab', () => {
        if (!state.loaded) {
            loadWebsiteSettings();
        }
    });

    buildNavStyleCards();
    render();
    if (el.pane && el.pane.classList.contains('active')) {
        loadWebsiteSettings();
    }
})();
