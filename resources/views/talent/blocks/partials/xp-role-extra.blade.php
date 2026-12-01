{{-- One role's experience lines (one per line, drawn as points) — FAMA_EXP hl(). Skills are no longer drawn (2026-11-30). --}}
@php
    $lines = collect(preg_split('/\n/', (string) $r['hl']))->map(fn ($l) => trim(preg_replace('/^[\s·\-•]+/u', '', $l)))->filter()->values();
@endphp
@if ($lines->isNotEmpty())
    <ul class="xp-hl">@foreach ($lines as $line)<li>{{ $line }}</li>@endforeach</ul>
@endif
