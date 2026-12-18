import Alpine from 'alpinejs';
import { initSearchableSelects, matchesSearch } from './searchable-select';

window.Alpine = Alpine;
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
