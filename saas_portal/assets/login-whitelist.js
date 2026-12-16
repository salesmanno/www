'use strict';

(function initLoginWhitelistPage() {
    const state = {
        busy: false,
        data: null
    };

    const el = {
        alert: document.getElementById('whitelistAlert'),
        statusBadge: document.getElementById('whitelistStatusBadge'),
        enabledToggle: document.getElementById('whitelistEnabledToggle'),
        currentIpText: document.getElementById('currentIpText'),
        currentIpBadge: document.getElementById('currentIpBadge'),
        addCurrentIpBtn: document.getElementById('addCurrentIpBtn'),
        currentDeviceBadge: document.getElementById('currentDeviceBadge'),
        trustDeviceForm: document.getElementById('trustDeviceForm'),
        deviceLabelInput: document.getElementById('deviceLabelInput'),
        trustDeviceBtn: document.getElementById('trustDeviceBtn'),
        addIpForm: document.getElementById('addIpForm'),
        ipValueInput: document.getElementById('ipValueInput'),
        ipLabelInput: document.getElementById('ipLabelInput'),
        addIpBtn: document.getElementById('addIpBtn'),
        count: document.getElementById('whitelistCount'),
        tbody: document.getElementById('whitelistTableBody')
    };

    if (!el.tbody) return;

    function showAlert(message, type) {
        el.alert.replaceChildren();
        if (!message) return;
        const div = document.createElement('div');
        div.className = 'alert alert-' + (type || 'info') + ' py-2 small mb-3';
        div.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        div.textContent = message;
        el.alert.appendChild(div);
    }

    async function apiCall(payload) {
        const isPost = Boolean(payload);
        const res = await fetch('/saas_portal/api/login_whitelist.php', isPost ? {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(Object.assign({ csrf_token: portalCsrf }, payload))
        } : {
            method: 'GET',
            credentials: 'same-origin'
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok || !body.success) {
            throw new Error(body.message || 'Forespørselen feilet.');
        }
        return body;
    }

    function typeLabel(type) {
        if (type === 'cidr') return 'CIDR';
        if (type === 'device') return 'Enhet';
        return 'IP';
    }

    function typeBadgeClass(type) {
        if (type === 'cidr') return 'text-bg-info';
        if (type === 'device') return 'text-bg-primary';
        return 'text-bg-secondary';
    }

    function render() {
        const d = state.data;
        if (!d) return;

        el.statusBadge.className = 'badge ' + (d.enabled ? 'text-bg-success' : 'text-bg-secondary');
        el.statusBadge.textContent = d.enabled ? 'Whitelist: AKTIV' : 'Whitelist: AV';
        el.enabledToggle.checked = Boolean(d.enabled);
        el.enabledToggle.disabled = state.busy;

        el.currentIpText.textContent = d.current_ip || 'Ukjent';
        el.currentIpBadge.className = 'badge ' + (d.current_ip_allowed ? 'text-bg-success' : 'text-bg-light border text-dark');
        el.currentIpBadge.textContent = d.current_ip_allowed ? 'Godkjent IP' : 'Ikke i listen';
        el.addCurrentIpBtn.disabled = state.busy || !d.current_ip || d.current_ip_allowed;

        el.currentDeviceBadge.className = 'badge ' + (d.current_device_trusted ? 'text-bg-success' : 'text-bg-light border text-dark');
        el.currentDeviceBadge.textContent = d.current_device_trusted ? 'Klarert enhet' : 'Ikke klarert';
        el.trustDeviceBtn.disabled = state.busy;
        el.addIpBtn.disabled = state.busy;

        const entries = Array.isArray(d.entries) ? d.entries : [];
        el.count.textContent = entries.length === 1 ? '1 regel' : `${entries.length} regler`;
        el.tbody.replaceChildren();

        if (!entries.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'text-muted small py-3 text-center';
            td.textContent = 'Ingen regler lagt til ennå. Legg til din nåværende IP eller klarer denne enheten før du aktiverer whitelisting.';
            tr.appendChild(td);
            el.tbody.appendChild(tr);
            return;
        }

        entries.forEach((entry) => {
            const tr = document.createElement('tr');

            const tdType = document.createElement('td');
            const badge = document.createElement('span');
            badge.className = 'badge ' + typeBadgeClass(entry.entry_type);
            badge.textContent = typeLabel(entry.entry_type);
            tdType.appendChild(badge);

            const tdVal = document.createElement('td');
            const code = document.createElement('code');
            code.textContent = entry.display_value;
            tdVal.appendChild(code);
            if (entry.is_current_device) {
                const tag = document.createElement('span');
                tag.className = 'badge text-bg-success ms-2';
                tag.textContent = 'Denne enheten';
                tdVal.appendChild(tag);
            } else if (entry.matches_current_ip) {
                const tag = document.createElement('span');
                tag.className = 'badge text-bg-success ms-2';
                tag.textContent = 'Din IP';
                tdVal.appendChild(tag);
            }

            const tdLabel = document.createElement('td');
            tdLabel.className = 'small';
            tdLabel.textContent = entry.label || '–';

            const tdUsed = document.createElement('td');
            tdUsed.className = 'small text-muted';
            tdUsed.textContent = entry.last_used_at ? entry.last_used_at + ' UTC' : 'Aldri';

            const tdStatus = document.createElement('td');
            const sw = document.createElement('div');
            sw.className = 'form-check form-switch mb-0';
            const chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.className = 'form-check-input';
            chk.checked = Boolean(entry.is_active);
            chk.disabled = state.busy;
            chk.setAttribute('aria-label', 'Aktiver eller deaktiver regel');
            chk.addEventListener('change', () => runAction({ action: 'toggle_entry', id: entry.id, is_active: chk.checked }));
            sw.appendChild(chk);
            tdStatus.appendChild(sw);

            const tdAct = document.createElement('td');
            tdAct.className = 'text-end';
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-outline-danger btn-sm';
            delBtn.disabled = state.busy;
            delBtn.textContent = 'Slett';
            delBtn.addEventListener('click', () => {
                if (!confirm('Slette denne regelen fra innloggings-whitelisten?')) return;
                runAction({ action: 'delete_entry', id: entry.id });
            });
            tdAct.appendChild(delBtn);

            tr.append(tdType, tdVal, tdLabel, tdUsed, tdStatus, tdAct);
            el.tbody.appendChild(tr);
        });
    }

    async function load() {
        state.busy = true;
        try {
            state.data = await apiCall(null);
            showAlert('', '');
        } catch (err) {
            showAlert(err.message || 'Kunne ikke laste innloggings-whitelist.', 'danger');
        } finally {
            state.busy = false;
            render();
        }
    }

    async function runAction(payload, onSuccess) {
        if (state.busy) return;
        state.busy = true;
        render();
        try {
            const res = await apiCall(payload);
            state.data = res;
            showAlert(res.message || 'Oppdatert.', 'success');
            if (onSuccess) onSuccess();
        } catch (err) {
            showAlert(err.message || 'Kunne ikke utføre handlingen.', 'danger');
        } finally {
            state.busy = false;
            render();
        }
    }

    el.enabledToggle.addEventListener('change', () => {
        runAction({ action: 'toggle_enabled', enabled: el.enabledToggle.checked });
    });

    el.addCurrentIpBtn.addEventListener('click', () => {
        if (!state.data || !state.data.current_ip) return;
        runAction({ action: 'add_ip', value: state.data.current_ip, label: 'Min nåværende IP' });
    });

    el.addIpForm.addEventListener('submit', (e) => {
        e.preventDefault();
        runAction({
            action: 'add_ip',
            value: el.ipValueInput.value.trim(),
            label: el.ipLabelInput.value.trim()
        }, () => {
            el.ipValueInput.value = '';
            el.ipLabelInput.value = '';
        });
    });

    el.trustDeviceForm.addEventListener('submit', (e) => {
        e.preventDefault();
        runAction({
            action: 'trust_current_device',
            label: el.deviceLabelInput.value.trim()
        }, () => {
            el.deviceLabelInput.value = '';
        });
    });

    load();
})();
