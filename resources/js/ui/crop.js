/**
 * The picture cropper (<x-fama.crop-dialog>, 2026-12-07): ONE dialog for
 * resizing / reframing a picture before it is uploaded — the profile photo
 * (a square shown in a circle) and project covers (4:3 thumbnail, 16:9 or
 * square). No library: the picture sits in a fixed frame, the talent drags it
 * and zooms, and the framed part is drawn to a canvas.
 *
 *   const file = await window.famaCrop(fileOrUrl, {
 *       kind: 'avatar' | 'cover',   // picks the title + the shapes on offer
 *       allowOriginal: true,        // adds "Use as it is" (resolves the source untouched)
 *   });
 *   // → a JPEG File to upload, the original File ("Use as it is"), or null (cancelled)
 *
 * A URL source (re-framing the saved picture) is fetched as a blob first, so
 * the canvas is never tainted; when that fails the promise rejects and the
 * caller says so. Output is JPEG (white behind transparency), longest side
 * capped — far below the server's upload limits.
 */
/** kind → the shapes offered (first = default) and the output cap in px. */
const KINDS = {
    avatar: { aspects: [{ key: 'square', ratio: 1 }], round: true, max: 1024 },
    cover: { aspects: [{ key: 'thumb', ratio: 4 / 3 }, { key: 'wide', ratio: 16 / 9 }, { key: 'square', ratio: 1 }], round: false, max: 2400 },
};
const MAX_ZOOM = 4;

/** Open the cropper; see the file docblock. */
window.famaCrop = (source, opts = {}) => new Promise((resolve, reject) => {
    window.dispatchEvent(new CustomEvent('fama-crop', { detail: { source, opts, resolve, reject } }));
});

/** True when a picked file is something the cropper can open. */
export const croppable = (file) => !!file && /^image\/(jpeg|png|webp)$/.test(file.type);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('famaCropper', () => ({
        kind: 'avatar',
        aspects: KINDS.avatar.aspects,
        aspect: 'square',
        round: true,
        allowOriginal: false,
        ready: false,
        busy: false,
        src: '',
        zoom: 1,
        x: 0, // the picture's centre, in px from the frame's centre
        y: 0,
        iw: 0,
        ih: 0,
        fw: 0,
        fh: 0,
        _job: null,
        _file: null,
        _name: 'photo',
        _ptrs: new Map(),
        _pinch: 0,

        /** Listen for window.famaCrop() requests. */
        init() {
            window.addEventListener('fama-crop', (e) => this.start(e.detail));
            window.addEventListener('resize', () => { if (this.$refs.dlg.open) this.measure(); });
        },

        /** Load the source and open the dialog. */
        async start({ source, opts, resolve, reject }) {
            if (this._job) this._job.resolve(null);
            const kind = KINDS[opts.kind] ? opts.kind : 'avatar';
            Object.assign(this, {
                kind, aspects: KINDS[kind].aspects, aspect: KINDS[kind].aspects[0].key, round: KINDS[kind].round,
                allowOriginal: !!opts.allowOriginal && source instanceof Blob, ready: false, busy: false, zoom: 1, x: 0, y: 0,
            });
            this._job = { resolve, reject };
            try {
                const blob = source instanceof Blob ? source : await (await fetch(source, { credentials: 'same-origin' })).blob();
                if (!/^image\//.test(blob.type)) throw new Error('not an image');
                this._file = source instanceof File ? source : null;
                this._name = (source instanceof File ? source.name : 'photo').replace(/\.[^.]+$/, '') || 'photo';
                if (this.src) URL.revokeObjectURL(this.src);
                this.src = URL.createObjectURL(blob);
                const img = this.$refs.img;
                img.src = this.src;
                await img.decode();
                this.iw = img.naturalWidth;
                this.ih = img.naturalHeight;
                if (!this.iw || !this.ih) throw new Error('empty image');
            } catch (e) {
                this._job = null;
                reject(e);
                return;
            }
            if (!this.$refs.dlg.open) this.$refs.dlg.showModal();
            this.$nextTick(() => { this.measure(); this.ready = true; });
        },

        /** The chosen shape's width / height. */
        get ratio() { return (this.aspects.find((a) => a.key === this.aspect) || this.aspects[0]).ratio; },
        /** Scale at which the picture just covers the frame. */
        get base() { return this.iw && this.fw ? Math.max(this.fw / this.iw, this.fh / this.ih) : 1; },
        /** The picture's box inside the frame. */
        get imgStyle() {
            const s = this.base * this.zoom;
            return `width:${this.iw * s}px;height:${this.ih * s}px;transform:translate(calc(-50% + ${this.x}px), calc(-50% + ${this.y}px))`;
        },

        /** Read the frame's size (after a shape change or a window resize). */
        measure() {
            const r = this.$refs.frame.getBoundingClientRect();
            this.fw = r.width;
            this.fh = r.height;
            this.clamp();
        },
        /** Keep the frame fully covered by the picture. */
        clamp() {
            this.zoom = Math.min(MAX_ZOOM, Math.max(1, Number(this.zoom) || 1));
            const s = this.base * this.zoom;
            const mx = Math.max(0, (this.iw * s - this.fw) / 2);
            const my = Math.max(0, (this.ih * s - this.fh) / 2);
            this.x = Math.min(mx, Math.max(-mx, this.x));
            this.y = Math.min(my, Math.max(-my, this.y));
        },
        /** Pick another shape. */
        setAspect(key) {
            this.aspect = key;
            this.x = 0;
            this.y = 0;
            this.$nextTick(() => this.measure());
        },
        /** Zoom by a factor, keeping the framed centre in place. */
        zoomBy(factor) {
            const before = this.zoom;
            this.zoom = Math.min(MAX_ZOOM, Math.max(1, before * factor));
            const k = this.zoom / before;
            this.x *= k;
            this.y *= k;
            this.clamp();
        },
        /** The slider moved (same anchoring as zoomBy). */
        onSlider(value) { this.zoomBy(Number(value) / this.zoom); },
        /** Mouse wheel / trackpad zoom. */
        onWheel(e) { this.zoomBy(e.deltaY < 0 ? 1.08 : 1 / 1.08); },
        /** Arrow keys nudge the picture; + and - zoom. */
        onKey(e) {
            const step = e.shiftKey ? 40 : 10;
            const move = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] }[e.key];
            if (move) { e.preventDefault(); this.x += move[0]; this.y += move[1]; this.clamp(); return; }
            if (e.key === '+' || e.key === '=') { e.preventDefault(); this.zoomBy(1.1); }
            if (e.key === '-') { e.preventDefault(); this.zoomBy(1 / 1.1); }
        },

        // --- Drag (one pointer) and pinch (two) --------------------------------
        onDown(e) {
            e.currentTarget.setPointerCapture(e.pointerId);
            this._ptrs.set(e.pointerId, { x: e.clientX, y: e.clientY });
            this._pinch = this.spread();
        },
        onMove(e) {
            const p = this._ptrs.get(e.pointerId);
            if (!p) return;
            if (this._ptrs.size === 1) {
                this.x += e.clientX - p.x;
                this.y += e.clientY - p.y;
            }
            p.x = e.clientX;
            p.y = e.clientY;
            if (this._ptrs.size === 2) {
                const d = this.spread();
                if (this._pinch > 0 && d > 0) this.zoomBy(d / this._pinch);
                this._pinch = d;
            }
            this.clamp();
        },
        onUp(e) {
            this._ptrs.delete(e.pointerId);
            this._pinch = this.spread();
        },
        /** Distance between two touching fingers (0 with fewer). */
        spread() {
            if (this._ptrs.size !== 2) return 0;
            const [a, b] = [...this._ptrs.values()];
            return Math.hypot(a.x - b.x, a.y - b.y);
        },

        // --- Finish ------------------------------------------------------------
        /** Close and answer the caller. */
        settle(result) {
            const job = this._job;
            this._job = null;
            this._ptrs.clear();
            if (this.$refs.dlg.open) this.$refs.dlg.close();
            if (job) job.resolve(result);
        },
        cancel() { if (!this.busy) this.settle(null); },
        /** Upload the picked file untouched. */
        useOriginal() { if (!this.busy) this.settle(this._file); },
        /** Draw the framed part to a canvas and hand back a JPEG file. */
        async apply() {
            if (this.busy || !this.ready) return;
            this.busy = true;
            try {
                const s = this.base * this.zoom;
                const cw = this.fw / s;
                const ch = this.fh / s;
                const cx = this.iw / 2 - this.x / s - cw / 2;
                const cy = this.ih / 2 - this.y / s - ch / 2;
                const out = Math.min(1, KINDS[this.kind].max / Math.max(cw, ch));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(cw * out));
                canvas.height = Math.max(1, Math.round(ch * out));
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(this.$refs.img, cx, cy, cw, ch, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.92));
                if (!blob) throw new Error('could not export');
                this.settle(new File([blob], `${this._name}.jpg`, { type: 'image/jpeg' }));
            } catch (e) {
                const job = this._job;
                this._job = null;
                if (this.$refs.dlg.open) this.$refs.dlg.close();
                if (job) job.reject(e);
            } finally {
                this.busy = false;
            }
        },
    }));
});
