{{--
    The picture cropper (2026-12-07): ONE dialog for reframing a picture before it
    uploads — the profile photo (square, shown in a circle) and project covers
    (4:3 thumbnail · 16:9 · square). Opened with window.famaCrop(fileOrUrl, { kind,
    allowOriginal }) → a JPEG File, the original File, or null (resources/js/ui/crop.js,
    `famaCropper`). Drag to move; slider, wheel, pinch or + / - to zoom; arrows nudge.
    Signed-in talents only (the fama layout mounts it). Styles: .fx-crop in app-bridge.css.
--}}
@php
    $cropStrings = [
        'avatar' => __('Adjust your photo'),
        'cover' => __('Adjust your cover'),
        'thumb' => __('Thumbnail 4:3'),
        'wide' => __('Wide 16:9'),
        'square' => __('Square'),
    ];
@endphp
<div x-data="famaCropper()">
    <dialog class="dlg wide fx-crop" x-ref="dlg" @cancel.prevent="cancel()" aria-labelledby="fxCropTitle">
        <form method="dialog" @submit.prevent="apply()">
            <h2 id="fxCropTitle" x-text="@js($cropStrings)[kind]">{{ $cropStrings['avatar'] }}</h2>
            <div class="fx-crop-shapes" role="group" aria-label="{{ __('Shape') }}" x-show="aspects.length > 1" x-cloak>
                <template x-for="a in aspects" :key="a.key">
                    <button type="button" class="chip" :class="{ on: aspect === a.key }" :aria-pressed="(aspect === a.key).toString()"
                            @click="setAspect(a.key)" x-text="@js($cropStrings)[a.key]"></button>
                </template>
            </div>
            <div class="fx-crop-stage">
                <div class="fx-crop-frame" x-ref="frame" tabindex="0" role="img" aria-label="{{ __('Drag to move the picture. Use the slider to zoom.') }}"
                     :class="{ round: round, 'is-ready': ready }" :style="`aspect-ratio:${ratio};--fx-crop-r:${ratio}`"
                     @pointerdown.prevent="onDown($event)" @pointermove="onMove($event)" @pointerup="onUp($event)" @pointercancel="onUp($event)"
                     @wheel.prevent="onWheel($event)" @keydown="onKey($event)">
                    <img x-ref="img" alt="" draggable="false" :style="imgStyle">
                    <i class="fx-crop-ring" x-show="round" aria-hidden="true"></i>
                </div>
            </div>
            <label class="fx-crop-zoom">
                <span>{{ __('Zoom') }}</span>
                <input type="range" min="1" max="4" step="0.01" :value="zoom" @input="onSlider($event.target.value)" aria-label="{{ __('Zoom') }}">
            </label>
            <div class="acts">
                <button type="button" class="btn btn-text" x-show="allowOriginal" x-cloak @click="useOriginal()" :disabled="busy">{{ __('Use as it is') }}</button>
                <button type="button" class="btn btn-2" @click="cancel()" :disabled="busy">{{ __('Cancel') }}</button>
                <button type="submit" class="btn" :disabled="busy || !ready">{{ __('Apply') }}</button>
            </div>
        </form>
    </dialog>
</div>
