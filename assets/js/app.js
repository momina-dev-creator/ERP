/**
 * Dizoora ERP - Main Application Frontend JS (Mobile Drawer & Interactions)
 */

document.addEventListener('DOMContentLoaded', () => {
    // Mobile Sidebar Drawer & Overlay Handler
    const mobileToggle = document.getElementById('mobileSidebarToggle');
    const sidebar = document.querySelector('.app-sidebar');
    
    // Create mobile backdrop overlay if not present
    let overlay = document.querySelector('.sidebar-overlay');
    if (!overlay && sidebar) {
        overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';
        document.body.appendChild(overlay);
    }

    function openSidebar() {
        if (sidebar) sidebar.classList.add('show');
        if (overlay) overlay.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
        document.body.style.overflow = '';
    }

    function isDesktop() {
        return window.innerWidth > 768;
    }

    function setToggleState() {
        if (!mobileToggle) return;
        const collapsed = isDesktop()
            ? document.documentElement.classList.contains('sidebar-collapsed')
            : !(sidebar && sidebar.classList.contains('show'));
        mobileToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }

    if (mobileToggle) {
        mobileToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            if (isDesktop()) {
                const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
                try {
                    localStorage.setItem('dzSidebarCollapsed', collapsed ? '1' : '0');
                } catch (err) {}
            } else if (sidebar && sidebar.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
            setToggleState();
        });
    }

    setToggleState();

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    // Close mobile drawer when pressing ESC or clicking menu links on mobile
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeSidebar();
    });

    document.querySelectorAll('.menu-link').forEach(link => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 768) {
                closeSidebar();
            }
        });
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 768) {
            closeSidebar();
        }
        setToggleState();
    });

    // Modal Trigger Handlers
    document.querySelectorAll('[data-modal-target]').forEach(trigger => {
        trigger.addEventListener('click', () => {
            const targetId = trigger.getAttribute('data-modal-target');
            const modal = document.getElementById(targetId);
            if (modal) {
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
            }
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach(closeBtn => {
        closeBtn.addEventListener('click', () => {
            const modal = closeBtn.closest('.modal-backdrop');
            if (modal) {
                modal.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
    });

    // Close modal when clicking on backdrop
    document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                backdrop.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
    });

    // Table Search Filter Helper
    const tableSearchInput = document.getElementById('tableSearchInput');
    if (tableSearchInput) {
        tableSearchInput.addEventListener('keyup', () => {
            const query = tableSearchInput.value.toLowerCase();
            const table = document.querySelector('.data-table');
            if (!table) return;

            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    }
});

/* ---------- Read-only record viewer (View buttons in tables) ---------- */
(function () {
    let modal = null;

    function closeView() {
        if (!modal) return;
        modal.classList.remove('show');
        document.body.style.overflow = '';
    }

    function buildView() {
        const wrap = document.createElement('div');
        wrap.className = 'modal-backdrop';
        wrap.id = 'dzRecordView';
        wrap.innerHTML = '<div class="modal-box">' +
            '<div class="modal-header"><h3 class="modal-title">Details</h3>' +
            '<button type="button" class="modal-close" data-dz-view-close>&times;</button></div>' +
            '<div class="modal-body"><div class="dz-view-grid"></div></div>' +
            '<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dz-view-close>Close</button></div>' +
            '</div>';

        const host = document.querySelector('.dash') || document.body;
        host.appendChild(wrap);

        wrap.addEventListener('click', function (e) {
            if (e.target === wrap) closeView();
        });
        wrap.querySelectorAll('[data-dz-view-close]').forEach(function (btn) {
            btn.addEventListener('click', closeView);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeView();
        });
        return wrap;
    }

    window.viewRecord = function (title, rows) {
        if (!modal) modal = buildView();

        modal.querySelector('.modal-title').textContent = title || 'Details';

        const grid = modal.querySelector('.dz-view-grid');
        grid.textContent = '';

        (rows || []).forEach(function (row) {
            const line = document.createElement('div');
            line.className = 'dz-view-row';

            const label = document.createElement('span');
            label.className = 'dz-view-label';
            label.textContent = row[0];

            const value = document.createElement('span');
            value.className = 'dz-view-value';
            const v = row[1];
            value.textContent = (v === null || v === undefined || v === '') ? '—' : String(v);

            line.appendChild(label);
            line.appendChild(value);
            grid.appendChild(line);
        });

            modal.classList.add('show');
    document.body.style.overflow = 'hidden';
    };
})();

/**
 * Hide sidebar links that the signed-in role cannot open.
 * The server still checks every page, so this is display only.
 */
(() => {
    const nav = window.DZ_NAV;
    if (!nav || !Array.isArray(nav.pages)) {
        return;
    }

    const applyRoleMenu = () => {
        document.querySelectorAll('.sidebar-menu .menu-link').forEach((link) => {
            const href = link.getAttribute('href') || '';
            const file = href.split('?')[0].split('/').pop();
            let allowed;

            if (href.includes('/finance/')) {
                allowed = !!nav.finance;
            } else if (href.includes('/platform/')) {
                allowed = !!nav.platform;
            } else {
                allowed = nav.pages.includes(file);
            }

            if (!allowed) {
                const item = link.closest('li');
                if (item) {
                    item.style.display = 'none';
                }
            }
        });

        document.querySelectorAll('.sidebar-menu .menu-category').forEach((category) => {
            let next = category.nextElementSibling;
            let hasItem = false;
            while (next && !next.classList.contains('menu-category')) {
                if (next.classList.contains('menu-item') && next.style.display !== 'none') {
                    hasItem = true;
                    break;
                }
                next = next.nextElementSibling;
            }
            if (!hasItem) {
                category.style.display = 'none';
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyRoleMenu);
    } else {
        applyRoleMenu();
    }
})();

