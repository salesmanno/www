'use strict';

(function initPublicOffersShowcase() {
    const section = document.getElementById('tilbud');
    const grid = document.getElementById('publicOffersGrid');
    const filtersWrap = document.getElementById('publicOffersFilters');
    const statusEl = document.getElementById('publicOffersStatus');
    if (!section || !grid || !filtersWrap) return;

    const TYPE_ORDER = ['event', 'rental', 'membership', 'reservation', 'announcement'];
    const state = {
        offers: [],
        activeType: 'all'
    };

    function isSafeExternalUrl(url) {
        return typeof url === 'string' && /^https:\/\/[a-z0-9-]+\.salesman\.no\//i.test(url);
    }

    function renderFilters() {
        filtersWrap.replaceChildren();
        const presentTypes = TYPE_ORDER.filter((t) => state.offers.some((o) => o.type === t));
        if (presentTypes.length <= 1) {
            filtersWrap.hidden = true;
            return;
        }
        filtersWrap.hidden = false;

        const items = [{ value: 'all', label: 'Alle (' + state.offers.length + ')' }];
        presentTypes.forEach((type) => {
            const matching = state.offers.filter((o) => o.type === type);
            const label = matching[0] ? matching[0].type_label : type;
            items.push({ value: type, label: label + ' (' + matching.length + ')' });
        });

        items.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'offer-filter-btn' + (state.activeType === item.value ? ' is-active' : '');
            btn.setAttribute('aria-pressed', state.activeType === item.value ? 'true' : 'false');
            btn.textContent = item.label;
            btn.addEventListener('click', () => {
                state.activeType = item.value;
                renderFilters();
                renderCards();
            });
            filtersWrap.appendChild(btn);
        });
    }

    function renderCards() {
        grid.replaceChildren();
        const visible = state.activeType === 'all'
            ? state.offers
            : state.offers.filter((o) => o.type === state.activeType);

        visible.forEach((offer) => {
            if (!isSafeExternalUrl(offer.url)) return;

            const card = document.createElement('a');
            card.className = 'offer-card';
            card.href = offer.url;
            card.setAttribute('aria-label', offer.title + ' hos ' + offer.company_name);

            if (typeof offer.image_url === 'string' && /^https:\/\//i.test(offer.image_url)) {
                const media = document.createElement('div');
                media.className = 'offer-media';
                const img = document.createElement('img');
                img.src = offer.image_url;
                img.alt = offer.title;
                img.loading = 'lazy';
                img.decoding = 'async';
                img.addEventListener('error', () => {
                    media.remove();
                });
                media.appendChild(img);
                card.appendChild(media);
            }

            const body = document.createElement('div');
            body.className = 'offer-body';

            const top = document.createElement('div');
            top.className = 'offer-top';

            const badge = document.createElement('span');
            badge.className = 'offer-badge offer-badge-' + offer.type;
            badge.textContent = offer.type_label || offer.type;
            top.appendChild(badge);

            const host = document.createElement('span');
            host.className = 'offer-company';
            host.textContent = offer.company_name || offer.subdomain;
            top.appendChild(host);

            body.appendChild(top);

            const title = document.createElement('h3');
            title.className = 'offer-title';
            title.textContent = offer.title;
            body.appendChild(title);

            if (offer.meta) {
                const meta = document.createElement('p');
                meta.className = 'offer-meta';
                meta.textContent = offer.meta;
                body.appendChild(meta);
            }

            if (offer.summary) {
                const summary = document.createElement('p');
                summary.className = 'offer-summary';
                summary.textContent = offer.summary;
                body.appendChild(summary);
            }

            const foot = document.createElement('div');
            foot.className = 'offer-foot';

            const sub = document.createElement('span');
            sub.className = 'offer-host';
            sub.textContent = offer.subdomain + '.salesman.no';
            foot.appendChild(sub);

            const cta = document.createElement('span');
            cta.className = 'offer-cta';
            cta.textContent = 'Gå til tilbud →';
            foot.appendChild(cta);

            body.appendChild(foot);
            card.appendChild(body);
            grid.appendChild(card);
        });
    }

    async function load() {
        const seedEl = document.getElementById('publicOffersSeed');
        if (seedEl && seedEl.textContent) {
            try {
                const seeded = JSON.parse(seedEl.textContent);
                const validSeeded = Array.isArray(seeded) ? seeded.filter((o) => isSafeExternalUrl(o && o.url)) : [];
                if (validSeeded.length) {
                    state.offers = validSeeded;
                    if (statusEl) statusEl.hidden = true;
                    section.hidden = false;
                    renderFilters();
                    return;
                }
            } catch (_ignore) {
                // Fall back to live API fetch
            }
        }
        try {
            const res = await fetch('/api/public_offers.php', {
                method: 'GET',
                headers: { Accept: 'application/json' }
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            const offers = Array.isArray(data && data.offers) ? data.offers.filter((o) => isSafeExternalUrl(o && o.url)) : [];
            if (!offers.length) {
                section.hidden = true;
                return;
            }
            state.offers = offers;
            if (statusEl) statusEl.hidden = true;
            section.hidden = false;
            renderFilters();
            renderCards();
        } catch (_err) {
            section.hidden = true;
        }
    }

    load();
})();
