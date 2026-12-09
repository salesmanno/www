'use strict';

(function initCompanyDataCleanup() {
    const cleanupCategoriesOrder = [
        { key: 'services', label: 'Tjenester', icon: 'bi-briefcase' },
        { key: 'products', label: 'Produkter', icon: 'bi-box-seam' },
        { key: 'memberships', label: 'Medlemskap', icon: 'bi-person-badge' },
        { key: 'rentals', label: 'Utleie', icon: 'bi-key' },
        { key: 'orders', label: 'Ordrer', icon: 'bi-receipt' },
        { key: 'ledger_cash', label: 'Unified Ledger (kontant)', icon: 'bi-cash-coin' }
    ];

    const cleanupCatalogKeys = ['services', 'products', 'memberships', 'rentals'];

    const state = {
        loaded: false,
        loading: false,
        deleting: false,
        activeCategory: 'services',
        categories: {},
        selectedByCategory: {},
        searchQuery: '',
        pendingAction: null
    };

    const el = {
        tab: document.getElementById('data-cleanup-tab'),
        status: document.getElementById('cleanupStatus'),
        pills: document.getElementById('cleanupCategoryPills'),
        search: document.getElementById('cleanupSearchInput'),
        selectAll: document.getElementById('cleanupSelectAll'),
        tbody: document.getElementById('cleanupTableBody'),
        truncated: document.getElementById('cleanupTruncatedNotice'),
        refreshBtn: document.getElementById('cleanupRefreshBtn'),
        deleteSelectedBtn: document.getElementById('cleanupDeleteSelectedBtn'),
        deleteCategoryAllBtn: document.getElementById('cleanupDeleteCategoryAllBtn'),
        deleteAllCatalogBtn: document.getElementById('cleanupDeleteAllCatalogBtn'),
        modalEl: document.getElementById('cleanupConfirmModal'),
        modalSummary: document.getElementById('cleanupConfirmSummary'),
        modalDetails: document.getElementById('cleanupConfirmDetails'),
        modalConfirmBtn: document.getElementById('cleanupConfirmSubmitBtn')
    };

    if (!el.tab || !el.tbody) return;

    function getSelectedSet(category) {
        if (!state.selectedByCategory[category]) {
            state.selectedByCategory[category] = new Set();
        }
        return state.selectedByCategory[category];
    }

    function setStatus(message, type) {
        el.status.replaceChildren();
        if (!message) return;
        const alert = document.createElement('div');
        alert.className = 'alert alert-' + (type || 'info') + ' py-2';
        alert.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        alert.textContent = message;
        el.status.appendChild(alert);
    }

    function formatAmount(amount, currency) {
        if (amount === null || amount === undefined || Number.isNaN(Number(amount))) return '—';
        try {
            return new Intl.NumberFormat('nb-NO', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(Number(amount)) + ' ' + (currency || 'NOK');
        } catch (_) {
            return Number(amount).toFixed(2) + ' ' + (currency || 'NOK');
        }
    }

    function formatDate(value) {
        if (!value) return '—';
        const parsed = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) return String(value);
        return parsed.toLocaleDateString('nb-NO');
    }

    function getVisibleItems() {
        const categoryData = state.categories[state.activeCategory];
        if (!categoryData || !Array.isArray(categoryData.items)) return [];
        const q = state.searchQuery.trim().toLowerCase();
        if (!q) return categoryData.items;
        return categoryData.items.filter(item => {
            const haystack = [item.title, item.subtitle, item.status, item.id, item.date]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            return haystack.includes(q);
        });
    }

    function totalCatalogCount() {
        return cleanupCatalogKeys.reduce((sum, key) => {
            const c = state.categories[key];
            return sum + (c && c.available ? Number(c.count || 0) : 0);
        }, 0);
    }

    function renderPills() {
        el.pills.replaceChildren();
        cleanupCategoriesOrder.forEach(def => {
            const cat = state.categories[def.key];
            const available = cat ? Boolean(cat.available) : true;
            const count = cat ? Number(cat.count || 0) : 0;
            const active = state.activeCategory === def.key;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm ' + (active ? 'btn-danger' : 'btn-outline-secondary');
            btn.setAttribute('role', 'tab');
            btn.setAttribute('aria-selected', String(active));

            const icon = document.createElement('i');
            icon.className = 'bi ' + def.icon + ' me-1';
            btn.appendChild(icon);
            btn.appendChild(document.createTextNode(def.label + ' '));

            const badge = document.createElement('span');
            badge.className = 'badge ' + (active ? 'bg-light text-dark' : (available ? 'text-bg-secondary' : 'text-bg-light text-muted'));
            badge.textContent = available ? String(count) : '—';
            btn.appendChild(badge);

            btn.addEventListener('click', () => {
                state.activeCategory = def.key;
                state.searchQuery = '';
                el.search.value = '';
                renderAll();
            });
            el.pills.appendChild(btn);
        });
    }

    function updateActionButtons(visibleItems) {
        const cat = state.categories[state.activeCategory];
        const selected = getSelectedSet(state.activeCategory);
        const totalCount = cat && cat.available ? Number(cat.count || 0) : 0;
        const catalogTotal = totalCatalogCount();

        el.deleteSelectedBtn.disabled = state.deleting || state.loading || selected.size === 0;
        el.deleteSelectedBtn.textContent = `Slett valgte (${selected.size})`;

        el.deleteCategoryAllBtn.disabled = state.deleting || state.loading || !cat || !cat.available || totalCount === 0;
        el.deleteCategoryAllBtn.textContent = `Slett alle i kategorien (${totalCount})`;

        el.deleteAllCatalogBtn.disabled = state.deleting || state.loading || catalogTotal === 0;
        el.deleteAllCatalogBtn.textContent = `Slett alle tjenester, produkter, medlemskap og utleie (${catalogTotal})`;

        el.refreshBtn.disabled = state.deleting || state.loading;

        if (!visibleItems.length) {
            el.selectAll.checked = false;
            el.selectAll.indeterminate = false;
            el.selectAll.disabled = true;
        } else {
            const selectedVisible = visibleItems.filter(item => selected.has(item.id)).length;
            el.selectAll.disabled = state.deleting || state.loading;
            el.selectAll.checked = selectedVisible === visibleItems.length;
            el.selectAll.indeterminate = selectedVisible > 0 && selectedVisible < visibleItems.length;
        }
    }

    function renderTable() {
        const cat = state.categories[state.activeCategory];
        const visibleItems = getVisibleItems();
        const selected = getSelectedSet(state.activeCategory);

        el.tbody.replaceChildren();
        el.truncated.hidden = !(cat && cat.truncated);
        if (cat && cat.truncated) {
            el.truncated.textContent = `Viser de 500 nyeste av totalt ${cat.count} oppføringer. "Slett alle i kategorien" sletter alle ${cat.count} oppføringer for denne bedriften.`;
        }

        if (state.loading) {
            const tr = document.createElement('tr');
            const td = portalText(tr, 'td', 'Laster data…', 'text-muted text-center py-4');
            td.colSpan = 6;
            el.tbody.appendChild(tr);
            updateActionButtons([]);
            return;
        }

        if (!cat || !cat.available) {
            const tr = document.createElement('tr');
            const td = portalText(tr, 'td', 'Tabellen for denne kategorien finnes ikke i databasen.', 'text-muted text-center py-4');
            td.colSpan = 6;
            el.tbody.appendChild(tr);
            updateActionButtons([]);
            return;
        }

        if (!visibleItems.length) {
            const tr = document.createElement('tr');
            const msg = state.searchQuery.trim()
                ? 'Ingen oppføringer samsvarer med søket.'
                : 'Ingen oppføringer registrert for denne bedriften i denne kategorien.';
            const td = portalText(tr, 'td', msg, 'text-muted text-center py-4');
            td.colSpan = 6;
            el.tbody.appendChild(tr);
            updateActionButtons([]);
            return;
        }

        visibleItems.forEach(item => {
            const tr = document.createElement('tr');

            const checkTd = document.createElement('td');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input';
            checkbox.checked = selected.has(item.id);
            checkbox.disabled = state.deleting;
            checkbox.setAttribute('aria-label', 'Velg ' + item.title);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) selected.add(item.id);
                else selected.delete(item.id);
                updateActionButtons(visibleItems);
            });
            checkTd.appendChild(checkbox);
            tr.appendChild(checkTd);

            const titleTd = document.createElement('td');
            portalText(titleTd, 'div', item.title || item.id, 'fw-semibold');
            if (item.subtitle) {
                portalText(titleTd, 'div', item.subtitle, 'small text-muted');
            }
            tr.appendChild(titleTd);

            const statusTd = document.createElement('td');
            if (item.status) {
                portalText(statusTd, 'span', item.status, 'badge text-bg-light border text-dark');
            } else {
                portalText(statusTd, 'span', '—', 'text-muted');
            }
            tr.appendChild(statusTd);

            portalText(tr, 'td', formatAmount(item.amount, item.currency), 'text-end text-nowrap');
            portalText(tr, 'td', formatDate(item.date), 'text-nowrap small text-muted');

            const actionTd = document.createElement('td');
            actionTd.className = 'text-end';
            const delBtn = portalButton(actionTd, 'Slett', () => {
                openConfirmModal({
                    category: state.activeCategory,
                    mode: 'selected',
                    ids: [item.id],
                    summary: `Slette "${item.title || item.id}" permanent?`,
                    details: 'Tilknyttede koblinger (f.eks. katalogoppføringer, ordrelinjer eller bookinger) for denne oppføringen fjernes samtidig.'
                });
            }, 'btn btn-sm btn-outline-danger');
            delBtn.disabled = state.deleting;
            tr.appendChild(actionTd);

            el.tbody.appendChild(tr);
        });

        updateActionButtons(visibleItems);
    }

    function renderAll() {
        renderPills();
        renderTable();
    }

    function openConfirmModal(action) {
        state.pendingAction = action;
        el.modalSummary.textContent = action.summary;
        el.modalDetails.textContent = action.details;
        el.modalConfirmBtn.disabled = false;
        el.modalConfirmBtn.textContent = 'Bekreft sletting';
        const modal = bootstrap.Modal.getOrCreateInstance(el.modalEl);
        modal.show();
    }

    async function loadOverview(showSpinner = true) {
        if (state.loading) return;
        state.loading = true;
        if (showSpinner) renderAll();
        try {
            const data = await portalRequest('/saas_portal/api/company_data_cleanup.php?company_id=' + encodeURIComponent(companyId));
            state.categories = data.categories || {};
            state.loaded = true;
            // Prune stale selections that no longer exist.
            Object.keys(state.selectedByCategory).forEach(catKey => {
                const validIds = new Set(((state.categories[catKey] && state.categories[catKey].items) || []).map(i => i.id));
                const current = state.selectedByCategory[catKey];
                Array.from(current).forEach(id => {
                    if (!validIds.has(id)) current.delete(id);
                });
            });
            setStatus('', '');
        } catch (error) {
            setStatus(error.message || 'Kunne ikke laste bedriftens data.', 'danger');
        } finally {
            state.loading = false;
            renderAll();
        }
    }

    async function executePendingDelete() {
        const action = state.pendingAction;
        if (!action || state.deleting) return;
        state.deleting = true;
        el.modalConfirmBtn.disabled = true;
        el.modalConfirmBtn.textContent = 'Sletter…';
        try {
            const data = await portalPost('/saas_portal/api/company_data_cleanup.php', {
                company_id: companyId,
                csrf_token: portalCsrf,
                category: action.category,
                mode: action.mode,
                ids: action.ids || [],
                confirmed: true
            });
            state.categories = data.categories || state.categories;
            if (action.category === 'all_catalog') {
                cleanupCatalogKeys.forEach(k => getSelectedSet(k).clear());
            } else {
                getSelectedSet(action.category).clear();
            }
            state.pendingAction = null;
            const modal = bootstrap.Modal.getInstance(el.modalEl);
            if (modal) modal.hide();
            setStatus(data.message || 'Data ble slettet.', 'success');
        } catch (error) {
            const modal = bootstrap.Modal.getInstance(el.modalEl);
            if (modal) modal.hide();
            setStatus(error.message || 'Slettingen feilet. Ingen endringer ble lagret.', 'danger');
        } finally {
            state.deleting = false;
            renderAll();
        }
    }

    el.tab.addEventListener('shown.bs.tab', () => {
        if (!state.loaded) {
            loadOverview(true);
        }
    });

    el.refreshBtn.addEventListener('click', () => loadOverview(true));

    el.search.addEventListener('input', () => {
        state.searchQuery = el.search.value;
        renderTable();
    });

    el.selectAll.addEventListener('change', () => {
        const visible = getVisibleItems();
        const selected = getSelectedSet(state.activeCategory);
        visible.forEach(item => {
            if (el.selectAll.checked) selected.add(item.id);
            else selected.delete(item.id);
        });
        renderTable();
    });

    el.deleteSelectedBtn.addEventListener('click', () => {
        const selected = Array.from(getSelectedSet(state.activeCategory));
        if (!selected.length) return;
        const cat = state.categories[state.activeCategory];
        const label = cat ? cat.label.toLowerCase() : state.activeCategory;
        openConfirmModal({
            category: state.activeCategory,
            mode: 'selected',
            ids: selected,
            summary: `Slette ${selected.length} valgte oppføring(er) fra ${label}?`,
            details: 'Handlingen kan ikke angres. Tilknyttede rader for de valgte oppføringene slettes samtidig.'
        });
    });

    el.deleteCategoryAllBtn.addEventListener('click', () => {
        const cat = state.categories[state.activeCategory];
        if (!cat || !cat.available || !cat.count) return;
        const extra = state.activeCategory === 'ledger_cash'
            ? 'Bare kontanttransaksjoner (cash / kontant) i unified_ledger slettes. Andre betalingsmåter forblir urørt.'
            : 'Alle oppføringer i denne kategorien og deres tilknyttede rader for bedriften slettes permanent.';
        openConfirmModal({
            category: state.activeCategory,
            mode: 'all',
            ids: [],
            summary: `Slette alle ${cat.count} oppføring(er) i "${cat.label}"?`,
            details: extra
        });
    });

    el.deleteAllCatalogBtn.addEventListener('click', () => {
        const total = totalCatalogCount();
        if (!total) return;
        openConfirmModal({
            category: 'all_catalog',
            mode: 'all',
            ids: [],
            summary: `Slette alle ${total} tjenester, produkter, medlemskap og utleieobjekter for bedriften?`,
            details: 'Ordrer og unified_ledger røres ikke av denne knappen (disse slettes i sine egne faner). Handlingen kan ikke angres.'
        });
    });

    el.modalConfirmBtn.addEventListener('click', executePendingDelete);
    el.modalEl.addEventListener('hidden.bs.modal', () => {
        if (!state.deleting) state.pendingAction = null;
    });
})();
