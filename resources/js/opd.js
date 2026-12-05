/** OPD queue and notification screens (Milestone 8). Every value shown comes from server-rendered, escaped HTML or is inserted with textContent. */

/** Poll a server-rendered fragment into [data-opd-board]. Pauses while the tab is hidden; announces changes politely. */
export function initBoard(root = document, fetchImpl = (typeof fetch === 'function' ? fetch : null), setIntervalImpl = setInterval) {
    const board = root.querySelector('[data-opd-board]');
    if (!board || !board.dataset.boardUrl || !fetchImpl) return null;
    const seconds = Math.max(5, parseInt(board.dataset.pollSeconds || '15', 10));
    const live = root.querySelector('[data-opd-live]');
    let busy = false;
    const refresh = async () => {
        if (busy || root.visibilityState === 'hidden') return;
        busy = true;
        try {
            const res = await fetchImpl(board.dataset.boardUrl + (board.dataset.boardQuery ? '?' + board.dataset.boardQuery : ''), { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('refresh failed');
            const html = await res.text();
            if (html !== board.dataset.last) {
                board.innerHTML = html;
                board.dataset.last = html;
                if (live) live.textContent = 'Queue updated ' + new Date().toLocaleTimeString();
            }
        } catch (e) {
            if (live) live.textContent = 'Could not refresh the queue. Showing the last known state.';
        } finally { busy = false; }
    };
    return setIntervalImpl(refresh, seconds * 1000);
}

/** Patient picker for the walk-in form (uses the existing receptionist patient search). */
export function initWalkInSearch(root = document, fetchImpl = (typeof fetch === 'function' ? fetch : null)) {
    const form = root.querySelector('[data-walkin-form]');
    if (!form || !fetchImpl) return;
    const q = form.querySelector('[data-walkin-q]');
    const results = form.querySelector('[data-walkin-results]');
    const status = form.querySelector('[data-walkin-status]');
    const hidden = form.querySelector('input[name="patient_id"]');
    const chosen = form.querySelector('[data-walkin-chosen]');
    const unreg = form.querySelector('[data-walkin-unregistered]');
    let seq = 0; let timer = null;
    const choose = (r) => {
        hidden.value = r.id;
        chosen.textContent = `${r.full_name} (${r.patient_code})`;
        results.replaceChildren();
        if (unreg) unreg.hidden = true;
    };
    q.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const term = q.value.trim();
            results.replaceChildren();
            if (term.length < 3) { status.textContent = 'Type at least 3 characters (name, patient code or phone).'; return; }
            const mine = ++seq;
            status.textContent = 'Searching...';
            try {
                const res = await fetchImpl(form.dataset.searchUrl + '?' + new URLSearchParams({ q: term }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const rows = await res.json();
                if (mine !== seq) return;
                if (!res.ok) throw new Error(rows.message || 'Search failed');
                status.textContent = rows.length ? `${rows.length} match(es). Choose one:` : 'No registered patient found. You can issue an unbooked token below using a name and phone.';
                rows.forEach((r) => {
                    const b = Object.assign(document.createElement('button'), { type: 'button', className: 'list-group-item list-group-item-action' });
                    const s = document.createElement('strong'); s.textContent = r.full_name;
                    const m = document.createElement('span'); m.className = 'text-body-secondary small ms-2'; m.textContent = `${r.patient_code} · phone ${r.phone}`;
                    b.append(s, m);
                    b.addEventListener('click', () => choose(r));
                    results.append(b);
                });
            } catch (e) { if (mine === seq) status.textContent = e.message; }
        }, 300);
    });
}

/** Navbar bell: unread count + latest items. Text only (textContent), never innerHTML. */
export async function initBell(root = document, fetchImpl = (typeof fetch === 'function' ? fetch : null)) {
    const bell = root.querySelector('[data-bell]');
    if (!bell || !bell.dataset.url || !fetchImpl) return;
    const badge = bell.querySelector('[data-bell-count]');
    const list = bell.querySelector('[data-bell-list]');
    try {
        const res = await fetchImpl(bell.dataset.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const d = await res.json();
        badge.textContent = d.unread > 0 ? String(d.unread) : '';
        badge.hidden = !(d.unread > 0);
        bell.querySelector('[data-bell-label]').textContent = `Notifications, ${d.unread} unread`;
        list.replaceChildren();
        d.items.forEach((n) => {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.className = 'dropdown-item small' + (n.read ? '' : ' fw-semibold');
            a.href = n.url;
            a.textContent = (n.read ? '' : '• ') + n.title + (n.when ? ' — ' + n.when : '');
            li.append(a);
            list.append(li);
        });
        if (!d.items.length) { const li = document.createElement('li'); li.className = 'dropdown-item-text small text-body-secondary'; li.textContent = 'No notifications yet.'; list.append(li); }
    } catch (e) { /* the bell is a convenience; the notification page still works */ }
}

if (typeof document !== 'undefined' && typeof window !== 'undefined' && !globalThis.__ccTest) {
    document.addEventListener('DOMContentLoaded', () => { initBoard(); initWalkInSearch(); initBell(); });
}
