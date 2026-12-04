{{--
    Nav "find a talent" search (ADR-AU) — ONE dialog for both bars. Opened by the side bar's
    Search entry, the top bar's search button, ⌘K / Ctrl+K, or "/" (outside a text field).
    A native <dialog> (top layer, Esc, focus return); the input is an ARIA combobox over a
    listbox of results. Data: GET /search/talents?q= (App\Queries\TalentLookup — public
    profiles only). Behaviour: `famaTalentSearch` in resources/js/ui/search.js.
--}}
<div x-data="famaTalentSearch({ url: @js(route('talents.lookup')), strings: @js([
         'empty' => __('No public profile matches “:q”.'),
         'busy' => __('Too many searches — wait a moment.'),
         'failed' => __('Search failed. Try again.'),
     ]) })" @fama-search.window="show()" @keydown.window="shortcut($event)">
    <dialog class="dlg wide fx-find" x-ref="d" aria-labelledby="fxFindLabel" @close="onClose()" @click="if ($event.target === $refs.d) $refs.d.close()">
        <div class="fx-find-bar">
            <label id="fxFindLabel" for="fxFindInput" class="vh">{{ __('Find a talent') }}</label>
            <svg class="fx-icon" aria-hidden="true"><use href="#fx-i-search"/></svg>
            <input id="fxFindInput" x-ref="q" type="text" autocomplete="off" spellcheck="false" maxlength="200"
                   placeholder="{{ __('Name, @username, profile link, skill or city') }}"
                   role="combobox" aria-autocomplete="list" aria-controls="fxFindList"
                   :aria-expanded="(results.length > 0).toString()"
                   :aria-activedescendant="active >= 0 ? 'fxFindOpt' + active : null"
                   x-model="q" @input="queue()"
                   @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                   @keydown.enter.prevent="go()" @keydown.escape.prevent.stop="$refs.d.close()">
            <span class="fx-find-spin" x-show="loading" x-cloak aria-hidden="true"></span>
            <button type="button" class="fx-find-x" @click="$refs.d.close()" aria-label="{{ __('Close') }}"><svg class="fx-icon" aria-hidden="true"><use href="#fx-i-x"/></svg></button>
        </div>

        <ul class="fx-find-list" id="fxFindList" role="listbox" aria-label="{{ __('Talent') }}" x-show="results.length" x-cloak>
            <template x-for="(r, i) in results" :key="r.id">
                <li role="option" :id="'fxFindOpt' + i" :aria-selected="(i === active).toString()" @mousemove="active = i">
                    <a :href="r.url" class="fx-find-row" tabindex="-1">
                        <span class="fx-av fx-av-s" aria-hidden="true">
                            <template x-if="r.avatar_url"><img :src="r.avatar_url" alt=""></template>
                            <template x-if="!r.avatar_url"><span x-text="initials(r.display_name)"></span></template>
                        </span>
                        <span class="fx-find-who">
                            <span class="fx-find-name"><b x-text="r.display_name"></b>
                                <svg class="fx-icon fx-find-ok" x-show="r.is_verified" aria-label="{{ __('Verified') }}"><use href="#fx-i-check"/></svg></span>
                            <span class="fx-find-meta"><span dir="ltr" x-text="'@' + r.username"></span><template x-for="m in [r.skill, r.place].filter(Boolean)"><span x-text="' · ' + m"></span></template></span>
                        </span>
                        <span class="tag fx-find-why" x-show="r.matched" x-text="r.matched ? r.matched.label + ': ' + r.matched.value : ''"></span>
                    </a>
                </li>
            </template>
        </ul>

        <p class="fx-find-note" role="status" aria-live="polite" x-show="note" x-text="note" x-cloak></p>
    </dialog>
</div>
