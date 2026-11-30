{{-- THE "Privacy Policy" link — one home for every footer and bare page (Google's
     OAuth consent screen needs it reachable site-wide). route('privacy') carries
     the current locale; rescue() keeps the error pages rendering if routing is
     degraded. Pass styling as attributes: <x-privacy-link class="…" />. --}}
<a {{ $attributes }} href="{{ rescue(fn () => route('privacy'), url('privacy-policy'), false) }}">{{ __('Privacy Policy') }}</a>
