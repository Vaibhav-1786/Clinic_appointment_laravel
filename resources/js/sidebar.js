// Vertical navigation shell. Desktop (>= 992px): the sidebar is docked and can be collapsed to an icon rail
// (remembered per account in localStorage). Below that it is a slide-out panel with a scrim, closed by the
// scrim, Escape, or choosing a link. Markup contract: #ccSidebar, [data-sidebar-toggle], [data-sidebar-scrim].
const DESKTOP = window.matchMedia('(min-width: 992px)');

export function initSidebar() {
    const sidebar = document.getElementById('ccSidebar');
    if (!sidebar) return;
    const root = document.documentElement;
    const scrim = document.querySelector('[data-sidebar-scrim]');
    const toggles = document.querySelectorAll('[data-sidebar-toggle]');
    const storeKey = 'cc-sidebar-' + (sidebar.dataset.sidebarOwner || 'guest');

    const setExpandedAttr = (open) => toggles.forEach((t) => t.setAttribute('aria-expanded', open ? 'true' : 'false'));
    const isOpen = () => root.classList.contains('cc-sidebar-open');

    function openDrawer() {
        root.classList.add('cc-sidebar-open');
        if (scrim) scrim.hidden = false;
        setExpandedAttr(true);
        sidebar.querySelector('a, button')?.focus({ preventScroll: true });
    }
    function closeDrawer(returnFocus = true) {
        root.classList.remove('cc-sidebar-open');
        if (scrim) scrim.hidden = true;
        setExpandedAttr(false);
        if (returnFocus) toggles[0]?.focus({ preventScroll: true });
    }
    function setCollapsed(collapsed) {
        root.classList.toggle('cc-sidebar-collapsed', collapsed);
        try { localStorage.setItem(storeKey, collapsed ? '1' : '0'); } catch { /* storage unavailable */ }
        setExpandedAttr(!collapsed);
    }

    // initial aria state
    setExpandedAttr(DESKTOP.matches ? !root.classList.contains('cc-sidebar-collapsed') : false);

    toggles.forEach((t) => t.addEventListener('click', () => {
        if (DESKTOP.matches) setCollapsed(!root.classList.contains('cc-sidebar-collapsed'));
        else if (isOpen()) closeDrawer(); else openDrawer();
    }));
    scrim?.addEventListener('click', () => closeDrawer());
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && isOpen()) closeDrawer(); });
    // Choosing a destination closes the slide-out (the next page also loads closed).
    sidebar.addEventListener('click', (e) => {
        if (!DESKTOP.matches && e.target.closest('a[href]')) closeDrawer(false);
    });
    // In the icon rail a group button first widens the sidebar so its sub-links are reachable.
    sidebar.querySelectorAll('[data-side-group]').forEach((btn) => btn.addEventListener('click', () => {
        if (DESKTOP.matches && root.classList.contains('cc-sidebar-collapsed')) setCollapsed(false);
    }));
    DESKTOP.addEventListener('change', () => {
        closeDrawer(false);
        setExpandedAttr(DESKTOP.matches ? !root.classList.contains('cc-sidebar-collapsed') : false);
    });
}
