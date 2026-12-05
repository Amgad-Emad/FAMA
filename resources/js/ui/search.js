/**
 * Nav "find a talent" search (ADR-AU) — `famaTalentSearch`, the one dialog both
 * bars open (components/fama/partials/talent-search.blade.php).
 *
 * Type a name, @username, a Fama or social link, a skill, a speciality or a
 * city; results come from GET /search/talents?q= (public profiles only, ranked
 * server-side by App\Queries\TalentLookup). Keyboard: ⌘K / Ctrl+K or "/" opens,
 * ↑/↓ move, Enter opens the highlighted profile, Esc closes (native <dialog>).
 */
import { get } from '../http';

/** Fewer characters than this (for plain words) don't search — too broad to be useful. */
const MIN_CHARS = 2;
const DEBOUNCE_MS = 180;

// A profile opened from the search carries ?via=search so the visit is counted as "Fama search"
// (ADR-AV). Drop it from the address bar once loaded, so a copied link doesn't carry it on.
if (new URLSearchParams(window.location.search).has('via')) {
    const clean = new URL(window.location.href);
    clean.searchParams.delete('via');
    window.history.replaceState(window.history.state, '', clean.pathname + clean.search + clean.hash);
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('famaTalentSearch', ({ url, strings = {} }) => ({
        q: '',
        results: [],
        active: -1,
        loading: false,
        note: '',
        _timer: null,
        _seq: 0,

        /** Open the dialog with the box focused (and any previous text selected). */
        show() {
            const d = this.$refs.d;
            if (!d.open) d.showModal();
            this.$nextTick(() => { this.$refs.q.focus(); this.$refs.q.select(); });
        },

        /** ⌘K / Ctrl+K anywhere, or "/" when not typing in a field, opens the search. */
        shortcut(e) {
            const typing = e.target.closest?.('input, textarea, select, [contenteditable=""], [contenteditable="true"]');
            if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey) && !e.altKey) {
                e.preventDefault();
                this.show();
            } else if (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) {
                e.preventDefault();
                this.show();
            }
        },

        /** Debounce typing into one request. */
        queue() {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.search(), DEBOUNCE_MS);
        },

        /**
         * Ask the server. A sequence number drops answers that arrive after a newer
         * request was sent, so a slow early reply never overwrites fresher results.
         */
        async search() {
            const q = this.q.trim();
            const seq = ++this._seq;
            const exact = q.startsWith('@') || q.includes('/') || q.includes('.');
            if (q.length < (exact ? 2 : MIN_CHARS)) {
                this.results = []; this.active = -1; this.loading = false; this.note = '';
                return;
            }
            this.loading = true;
            try {
                const { data } = await get(`${url}?q=${encodeURIComponent(q)}`);
                if (seq !== this._seq) return;
                this.results = data.results || [];
                this.active = this.results.length ? 0 : -1;
                this.note = this.results.length ? '' : (strings.empty || 'No public profile matches “:q”.').replace(':q', q);
            } catch (e) {
                if (seq !== this._seq) return;
                this.results = []; this.active = -1;
                this.note = e?.status === 429 ? (strings.busy || 'Too many searches — wait a moment.') : (strings.failed || 'Search failed. Try again.');
            } finally {
                if (seq === this._seq) this.loading = false;
            }
        },

        /** Move the highlight (wraps), keeping the row in view. */
        move(step) {
            if (!this.results.length) return;
            this.active = (this.active + step + this.results.length) % this.results.length;
            this.$nextTick(() => document.getElementById(`fxFindOpt${this.active}`)?.scrollIntoView({ block: 'nearest' }));
        },

        /** Enter: open the highlighted profile. */
        go() {
            const r = this.results[this.active];
            if (r) window.location.assign(r.url);
        },

        /** Two initials for a talent without a photo. */
        initials(name) {
            return String(name || '').trim().split(/\s+/).slice(0, 2).map((w) => w.charAt(0).toUpperCase()).join('');
        },

        /** Closing keeps the text (reopen shows the same results) but cancels a pending request. */
        onClose() {
            clearTimeout(this._timer);
            this._seq++;
            this.loading = false;
        },
    }));
});
