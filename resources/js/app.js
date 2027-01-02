import Alpine from 'alpinejs';
import { initSearchableSelects, matchesSearch } from './searchable-select';

window.Alpine = Alpine;
Alpine.data('appShell', () => ({
    sidebarOpen: false,
    sidebarCollapsed: document.documentElement.dataset.sidebar === 'collapsed',
    init() { this.updateLinkTitles(); },
    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        const state = this.sidebarCollapsed ? 'collapsed' : 'expanded';
        document.documentElement.dataset.sidebar = state;
        this.updateLinkTitles();
        try { localStorage.setItem('sidebar', state); } catch { /* The choice then lasts until the next page. */ }
    },
    // Only icons are visible while collapsed, so each link shows its name on hover.
    updateLinkTitles() {
        document.querySelectorAll('#desktop-sidebar [data-sidebar-nav] a').forEach((link) => {
            link.title = this.sidebarCollapsed ? link.querySelector('svg + span').textContent.trim() : '';
        });
    },
}));
Alpine.data('reportMenu', () => ({
    open: false,
    query: '',
    matches(label) { return matchesSearch(label, this.query); },
    toggle() {
        this.query = '';
        this.open = !this.open;
        if (this.open) this.$nextTick(() => {
            const { panel, trigger, search } = this.$refs;
            const right = trigger.getBoundingClientRect().right;
            panel.style.right = Math.min(0, right - panel.offsetWidth - 16) + 'px';
            search.focus();
        });
    },
}));
Alpine.start();
initSearchableSelects();

const fieldModule = document.querySelector('.field-module');
if (fieldModule) {
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    status.className = 'field-loading';
    fieldModule.prepend(status);
    fieldModule.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        if (event.target.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }
        event.target.setAttribute('aria-busy', 'true');
        status.textContent = event.target.method === 'get' ? 'Memuat data…' : 'Menyimpan perubahan…';
    });
    window.addEventListener('pageshow', () => {
        status.textContent = '';
        fieldModule.querySelectorAll('form[aria-busy]').forEach(form => form.removeAttribute('aria-busy'));
    });
}
