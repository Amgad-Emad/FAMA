{{--
    The project's story as free-form blocks (ADR-AN) — port of fama-ui project-editor.js `blockBody()` /
    `storyHTML()`. Every word types where it shows; every picture has its own Replace; lists (pieces, numbers,
    people) add and remove in place. Each block carries the "+" that inserts a block ABOVE it; the last "+"
    ("Add a block") is the story's last child, as project-editor.css expects.
    Scope: famaProjectEdit. Pictures resolve through picUrl(m, s): a saved media id, or a file staged
    in the page (before Publish, or while it uploads).
--}}
<template x-for="(b, i) in blocks" :key="b.key">
    <div class="pe-b" :class="['pe-' + b.t, b.t === 'heading' ? 'ch' : '', active === b.key ? 'is-on' : '', dragFrom === i ? 'pe-dragging' : '']" :data-i="i" :data-key="b.key">
        <div class="pe-ins pe-ins-above"><button type="button" data-act="add" tabindex="-1" @click.stop="openAddMenu($el, i)" aria-label="{{ __('Add a block here') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-plus"/></svg></button></div>
        @include('talent.partials.project-edit-tools')

        {{-- Text: one paragraph; the first before any heading is the opening line --}}
        <template x-if="b.t === 'text'">
            <p contenteditable="true" spellcheck="true" role="textbox" data-f="v"
               :class="leadKey === b.key ? 'lead pe-lead' : 'txt'"
               :data-ph="leadKey === b.key ? @js(__('Open with one line about the project')) : @js(__('Write, or type / to add a block'))"
               :aria-label="leadKey === b.key ? @js(__('Open with one line about the project')) : @js(__('Text'))"
               x-init="$el.textContent = b.v || ''" @input="onText($el, b, i)" @keydown="onTextKey($event, b, i)" @paste="onPaste($event, b, i)"></p>
        </template>

        {{-- Heading: starts a new section (no "CHAPTER 01" numbering — owner, 2026-11-30) --}}
        <template x-if="b.t === 'heading'">
            <div class="ch-h">
                <h2 contenteditable="true" spellcheck="true" role="textbox" data-f="v" data-ph="{{ __('Add a heading') }}" aria-label="{{ __('Heading') }}"
                    x-init="$el.textContent = b.v || ''" @input="b.v = plainOf($el); changed('blocks')" @keydown="onTextKey($event, b, i)" @paste="onPaste($event)"></h2></div>
        </template>

        {{-- Quote --}}
        <template x-if="b.t === 'quote'">
            <blockquote class="quote">
                <span class="pe-q" contenteditable="true" role="textbox" data-f="v" data-ph="{{ __('What was said') }}" aria-label="{{ __('What was said') }}"
                      x-init="$el.textContent = b.v || ''" @input="b.v = plainOf($el); changed('blocks')" @keydown="onTextKey($event, b, i)" @paste="onPaste($event)"></span>
                <cite contenteditable="true" role="textbox" data-ph="{{ __('Who said it, and their role') }}" aria-label="{{ __('Who said it, and their role') }}"
                      x-init="$el.textContent = b.by || ''" @input="b.by = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></cite>
            </blockquote>
        </template>

        {{-- Image: full width; text right after it sits beside it on the page --}}
        <template x-if="b.t === 'image' && (!picUrl(b.m, b.s))">
            <button type="button" class="pe-drop" @click="pick(b, 'm')"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg><b>{{ __('Add an image') }}</b><small>{{ __('Pick one of yours, or upload from your device') }}</small></button>
        </template>
        <template x-if="b.t === 'image' && (picUrl(b.m, b.s))">
            <figure class="full"><div class="pe-frame"><div class="ph-img" :style="bg(b.m, b.s)"></div>
                <span class="pe-pic-acts">
                    <button type="button" class="pe-pic" @click="pick(b, 'm')"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg><span x-text="busy(b.s) ? strings.uploading : @js(__('Replace'))"></span></button>
                    <button type="button" class="pe-pic pe-pic-rm" @click="clearPic(b, 'm')" :disabled="busy(b.s)" aria-label="{{ __('Remove the image') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-trash"/></svg><span>{{ __('Remove') }}</span></button>
                </span></div>
                <figcaption class="pe-cap"><span contenteditable="true" role="textbox" data-ph="{{ __('Add a caption') }}" aria-label="{{ __('Caption') }}"
                      x-init="$el.textContent = b.cap || ''" @input="b.cap = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></span></figcaption></figure>
        </template>

        {{-- Photos (owner, 2026-11-30): the editor lays the pictures out the way the page will
             (App\Support\ProjectStory — galleryMode() mirrors it) and shows the rules, the current one lit. --}}
        <template x-if="b.t === 'gallery'">
            <div class="pe-gal">
                <div class="pe-gal-h">
                    <p><svg class="pe-i" aria-hidden="true"><use href="#e-images"/></svg><b x-text="fmt(strings.gallery.title, { n: b.items.length })"></b><span x-text="galleryNote(b, i)"></span></p>
                    <ul class="pe-rules" x-show="galleryMode(b) !== 'grid'" aria-label="{{ __('How photos sit on the page') }}">
                        <template x-for="r in galleryRules" :key="r.k">
                            <li :class="{ on: galleryMode(b) === r.k }" x-text="r.label"></li>
                        </template>
                    </ul>
                </div>
                <ol class="pe-strip" :class="'lay-' + galleryMode(b)">
                    <template x-for="(it, k) in b.items" :key="it.key">
                        <li class="pe-ph">
                            <div class="pe-ph-img" :style="isVideo(it.m, it.s) ? {} : bg(it.m, it.s)" role="img" :aria-label="@js(__('Picture')) + ' ' + (k + 1)">
                                <template x-if="isVideo(it.m, it.s)"><video :src="picUrl(it.m, it.s)" muted playsinline preload="metadata"></video></template>
                                <span class="pe-ph-n" x-text="busy(it.s) ? '…' : String(k + 1).padStart(2, '0')"></span>
                                <span class="pe-ph-acts">
                                    <button type="button" x-show="k > 0" @click="moveItem(b, k, -1)" :aria-label="@js(__('Move picture :n earlier')).replace(':n', k + 1)"><svg class="pe-i" aria-hidden="true"><use href="#e-left"/></svg></button>
                                    <button type="button" x-show="k < b.items.length - 1" @click="moveItem(b, k, 1)" :aria-label="@js(__('Move picture :n later')).replace(':n', k + 1)"><svg class="pe-i" aria-hidden="true"><use href="#e-right"/></svg></button>
                                    <button type="button" @click="pick(it, 'm', { gallery: true })" :aria-label="@js(__('Replace picture :n')).replace(':n', k + 1)"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg></button>
                                    <button type="button" @click="removeItem(b, k)" :aria-label="@js(__('Remove picture :n')).replace(':n', k + 1)"><svg class="pe-i" aria-hidden="true"><use href="#e-x"/></svg></button>
                                </span>
                            </div>
                            <p class="pe-ph-cap" contenteditable="true" role="textbox" data-ph="{{ __('Caption') }}" :aria-label="@js(__('Caption')) + ' ' + (k + 1)"
                               x-init="$el.textContent = it.cap || ''" @input="it.cap = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></p>
                        </li>
                    </template>
                    <li class="pe-ph add" x-show="b.items.length < 24"><button type="button" @click="pickMany(b)"><svg class="pe-i" aria-hidden="true"><use href="#e-plus"/></svg><b>{{ __('Add pictures') }}</b><small>{{ __('Pick or upload') }}</small></button></li>
                </ol>
            </div>
        </template>

        {{-- Before / After: one frame twice, with a line to drag --}}
        <template x-if="b.t === 'beforeafter' && (!picUrl(b.ma, b.sa) && !picUrl(b.mb, b.sb))">
            <button type="button" class="pe-drop" @click="pickBeforeAfter(b)"><svg class="pe-i" aria-hidden="true"><use href="#e-split"/></svg><b>{{ __('Add the before and after') }}</b><small>{{ __('The same frame twice works best') }}</small></button>
        </template>
        <template x-if="b.t === 'beforeafter' && (picUrl(b.ma, b.sa) || picUrl(b.mb, b.sb))">
            <figure class="ba"><div class="ba-box" style="--p:50%" @pointerdown="onBaDown($event)">
                <div class="ph-img ba-after" :style="bg(b.ma, b.sa) || bg(b.mb, b.sb)"></div>
                <div class="ph-img ba-before real" :style="bg(b.mb, b.sb) || bg(b.ma, b.sa)"></div>
                <span class="ba-tag l" contenteditable="true" role="textbox" data-ph="{{ __('Before') }}" aria-label="{{ __('Before') }}" x-init="$el.textContent = b.lb || ''" @input="b.lb = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></span>
                <span class="ba-tag r" contenteditable="true" role="textbox" data-ph="{{ __('After') }}" aria-label="{{ __('After') }}" x-init="$el.textContent = b.la || ''" @input="b.la = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></span>
                <div class="ba-line" aria-hidden="true"><span class="ba-knob">‹ ›</span></div>
                <span class="pe-ba-acts">
                    <button type="button" class="pe-pic" @click="pick(b, 'mb')"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg>{{ __('Before') }}</button>
                    <button type="button" class="pe-pic" @click="pick(b, 'ma')"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg>{{ __('After') }}</button>
                </span></div>
                <figcaption><span contenteditable="true" role="textbox" data-ph="{{ __('Say what changed') }}" aria-label="{{ __('Caption') }}" x-init="$el.textContent = b.cap || ''" @input="b.cap = plainOf($el); changed('blocks')" @keydown.enter.prevent @paste="onPaste($event)"></span></figcaption></figure>
        </template>

        {{-- Look with tags: numbered pieces on a photo --}}
        <template x-if="b.t === 'look' && (!picUrl(b.m, b.s))">
            <button type="button" class="pe-drop" @click="pick(b, 'm')"><svg class="pe-i" aria-hidden="true"><use href="#e-tags"/></svg><b>{{ __('Add the look’s photo') }}</b><small>{{ __('Then click on each piece to tag it') }}</small></button>
        </template>
        <template x-if="b.t === 'look' && (picUrl(b.m, b.s))">
            <div class="look pe-look" @pointerover="lightPiece($event)">
                <figure class="look-img" data-look @pointerdown="onLookDown($event, b)">
                    <div class="ph-img" :style="bg(b.m, b.s)"></div>
                    <template x-for="(x, k) in b.items" :key="x.key">
                        <button type="button" class="dot" :data-dot="k" :style="{ left: x.x + '%', top: x.y + '%' }" @keydown="onDotKey($event, x)"
                                :aria-label="(k + 1) + '. ' + (x.n || @js(__('piece'))) + '. ' + @js(__('Arrow keys move it'))" x-text="k + 1"></button>
                    </template>
                    <span class="pe-pic-acts">
                        <button type="button" class="pe-pic" @click="pick(b, 'm')"><svg class="pe-i" aria-hidden="true"><use href="#e-image"/></svg>{{ __('Replace photo') }}</button>
                        <button type="button" class="pe-pic pe-pic-rm" @click="clearPic(b, 'm')" aria-label="{{ __('Remove the photo') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-trash"/></svg><span>{{ __('Remove') }}</span></button>
                    </span>
                    <p class="pe-look-tip" x-text="touch ? @js(__('Tap the photo to add a piece · drag a number onto its piece')) : @js(__('Click the photo to add a piece · drag a number onto its piece'))"></p>
                </figure>
                {{-- The editing side as plain labelled fields (owner, 2026-11-30) — the page still shows the
                     prototype's look list; this is only how you fill it in. --}}
                <div class="look-list pe-form">
                    <label class="f"><span>{{ __('Look name') }}</span>
                        <input class="in" maxlength="80" x-model="b.title" @input="changed('blocks')" placeholder="{{ __('e.g. Look 04') }}"></label>
                    <p class="pe-form-k">{{ __('Pieces') }}</p>
                    <ol class="pe-pieces">
                        <template x-for="(x, k) in b.items" :key="x.key">
                            <li :data-tag="k + 1">
                                <div class="pe-piece-f">
                                    <input class="in" maxlength="80" :data-piece="x.key" x-model="x.n" @input="changed('blocks')" placeholder="{{ __('Piece, e.g. Overshirt') }}" :aria-label="@js(__('Piece')) + ' ' + (k + 1)">
                                    <input class="in in-sm" maxlength="120" x-model="x.d" @input="changed('blocks')" placeholder="{{ __('Brand, material, colour') }}" :aria-label="@js(__('Details for piece')) + ' ' + (k + 1)">
                                </div>
                                <span class="pe-piece-acts">
                                    <button type="button" x-show="k > 0" @click="movePiece(b, k)" aria-label="{{ __('Move up') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-up"/></svg></button>
                                    <button type="button" @click="removePiece(b, k)" :aria-label="@js(__('Remove')) + ' ' + (x.n || @js(__('this piece')))"><svg class="pe-i" aria-hidden="true"><use href="#e-trash"/></svg></button>
                                </span>
                            </li>
                        </template>
                    </ol>
                    <button type="button" class="btn btn-2 pe-form-add" x-show="b.items.length < 8" @click="addPiece(b)"><svg class="pe-i" aria-hidden="true"><use href="#e-plus"/></svg>{{ __('Add a piece') }}</button>
                </div>
            </div>
        </template>

        {{-- Video: a YouTube or Vimeo link — a labelled field, a live preview once the link works, a caption. --}}
        <template x-if="b.t === 'video'">
            <div class="pe-form pe-card">
                <div class="f"><label class="lbl" :for="'pv' + b.key">{{ __('Video link') }}<small x-show="videoHost(b.url)" x-cloak x-text="videoHost(b.url)"></small></label>
                    <div class="pe-url"><svg class="pe-i" aria-hidden="true"><use href="#e-video"/></svg>
                        <input type="url" :id="'pv' + b.key" dir="ltr" maxlength="2048" x-model.lazy="b.url" @change="changed('blocks')" placeholder="https://youtube.com/watch?v=…"></div></div>
                <p class="pe-form-err" x-show="(b.url || '').trim() && !videoPlayer(b.url)" x-cloak>{{ __('Paste a YouTube or Vimeo link.') }}</p>
                <template x-if="videoPlayer(b.url)">
                    <div class="pe-vid"><iframe :src="videoPlayer(b.url)" title="{{ __('Video preview') }}" loading="lazy" allow="encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
                </template>
                <label class="f"><span>{{ __('Caption') }}<small>{{ __('Optional') }}</small></span>
                    <input class="in" maxlength="160" x-model="b.cap" @input="changed('blocks')" placeholder="{{ __('e.g. Behind the scenes') }}"></label>
            </div>
        </template>

        {{-- Social post: Instagram, TikTok, Behance or YouTube Shorts — one labelled field + what was recognised. --}}
        <template x-if="b.t === 'embed'">
            <div class="pe-form pe-card">
                <div class="f"><label class="lbl" :for="'pe' + b.key">{{ __('Social post link') }}<small>{{ __('Instagram, TikTok, Behance or YouTube Shorts') }}</small></label>
                    <div class="pe-url"><svg class="pe-i" aria-hidden="true"><use href="#e-link"/></svg>
                        <input type="url" :id="'pe' + b.key" dir="ltr" maxlength="2048" x-model.lazy="b.url" @change="changed('blocks')" placeholder="https://instagram.com/reel/…"></div></div>
                <template x-if="(b.url || '').trim()">
                    <p class="pe-emb-ok" :class="{ bad: !platformOf(b.url) }">
                        <template x-if="platformOf(b.url)"><span><svg class="pe-i" aria-hidden="true"><use href="#e-reel"/></svg><b x-text="platformOf(b.url)"></b> · <span x-text="'@' + handleOf(b.url)"></span></span></template>
                        <template x-if="!platformOf(b.url)"><span>{{ __('That link isn’t from Instagram, TikTok, Behance or YouTube Shorts.') }}</span></template>
                    </p>
                </template>
            </div>
        </template>

        {{-- Results: up to four numbers (the project's rows) --}}
        {{-- Results (owner, 2026-11-30): one CARD per number, in the page's own grid (3 across, 2×2 for four).
             The top of each card is the number as visitors see it (the page's .res styles; a faded example
             until it is filled); its fields sit underneath. --}}
        <template x-if="b.t === 'results'">
            <div class="res pe-res-cards" :class="{ four: form.results.length + (form.results.length < 4 ? 1 : 0) >= 4 }">
                <template x-for="(r, k) in form.results" :key="r.key">
                    <div class="pe-res-card">
                        <div class="pe-res-pv" :class="resultClass(shownResult(r, k).value)" aria-hidden="true">
                            <b><template x-if="resultKind(shownResult(r, k).value) === 'change'"><span class="ar"><svg viewBox="0 0 24 24"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg></span></template><span :class="{ 'is-ex': !(r.value || '').trim() }" x-text="shownResult(r, k).value"></span></b>
                            <span class="pe-res-l" :class="{ 'is-ex': !(r.label || '').trim() }" x-text="shownResult(r, k).label"></span>
                            <template x-if="resultKind(shownResult(r, k).value) === 'percent'"><div class="bar"><i :style="{ width: pctOf(shownResult(r, k).value) + '%' }"></i></div></template>
                            <template x-if="resultKind(shownResult(r, k).value) === 'change' && (shownResult(r, k).compare || '').trim()"><small :class="{ 'is-ex': !(r.compare || '').trim() }" x-text="shownResult(r, k).compare"></small></template>
                            <span class="pe-res-tag" x-show="resultKindLabel(r.value)" x-cloak x-text="resultKindLabel(r.value)"></span>
                            <button type="button" class="pe-res-x" @click="removeResult(k)" aria-label="{{ __('Remove this number') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-trash"/></svg></button>
                        </div>
                        <div class="pe-res-f">
                            <div class="pe-res-row">
                                <div><label class="lbl" :for="'rn' + r.key">{{ __('Number') }}</label>
                                    <input class="in" :id="'rn' + r.key" data-res-n maxlength="16" x-model="r.value" @input="changed('results')" placeholder="1.2M"></div>
                                <div><label class="lbl" :for="'rl' + r.key">{{ __('What it measures') }}</label>
                                    <input class="in" :id="'rl' + r.key" maxlength="60" x-model="r.label" @input="changed('results')" placeholder="{{ __('e.g. Views on the film') }}"></div>
                            </div>
                            <template x-if="resultKind(r.value) === 'change'">
                                <div><label class="lbl" :for="'rc' + r.key">{{ __('Compared with') }} <small>· {{ __('Optional') }}</small></label>
                                <input class="in" :id="'rc' + r.key" maxlength="60" x-model="r.compare" @input="changed('results')" placeholder="{{ __('e.g. last season') }}"></div>
                            </template>
                        </div>
                    </div>
                </template>
                <button type="button" class="pe-res-add" x-show="form.results.length < 4" @click="addResult()"><span class="pe-res-plus"><svg class="pe-i" aria-hidden="true"><use href="#e-plus"/></svg></span><b>{{ __('Add a number') }}</b><small>{{ __('Up to four') }}</small></button>
            </div>
        </template>
        <template x-if="b.t === 'results' && errors.results">
            <p class="pe-err" role="alert" x-text="errors.results"></p>
        </template>
    </div>
</template>

{{-- The last + : "Add a block" (project-editor.css draws it) --}}
<div class="pe-ins"><button type="button" data-act="add" @click.stop="openAddMenu($el, blocks.length)" aria-label="{{ __('Add a block') }}"><svg class="pe-i" aria-hidden="true"><use href="#e-plus"/></svg></button></div>
