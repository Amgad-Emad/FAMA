{{--
    Profile-visit statistics panel (ADR-AV): who visited and from where. Used by
    - the talent drawer (one talent): GET /admin/moderation/talents/{id}/stats, adminModeration
    - the admin dashboard (every talent, or one picked): GET /admin/dashboard/visits, adminVisits
    Both components spread visitStatsMixin (resources/js/admin.js) and define statsRange(range).
    The overall view adds `top_talents` (Most visited) — rows call pick(talent).
    Owners' own visits, staff previews and bots are never counted.
    Pass ['wide' => true] for a page-width layout (two columns from lg).
--}}
@php($wide = $wide ?? false)
<section class="{{ $wide ? '' : 'rounded-xl border border-line' }}" aria-labelledby="talentStatsTitle">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line {{ $wide ? 'px-5 py-4 sm:px-7' : 'px-4 py-3' }}">
        @if ($wide)
            <p id="talentStatsTitle" class="font-mono text-[10px] uppercase tracking-wider text-subtle" x-text="talent ? (talent.display_name || '@' + talent.slug) : '{{ __('All talents') }}'"></p>
        @else
            <p id="talentStatsTitle" class="font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Profile visits') }}</p>
        @endif
        <div class="flex gap-1" role="group" aria-label="{{ __('Period') }}">
            @foreach (['7d' => __('7 days'), '30d' => __('30 days'), '90d' => __('90 days'), '365d' => __('1 year'), 'all' => __('All')] as $key => $label)
                <button type="button" @click="statsRange('{{ $key }}')" :aria-pressed="(stats.range === '{{ $key }}').toString()"
                        class="rounded-pill px-2.5 py-1 text-xs font-medium transition"
                        :class="stats.range === '{{ $key }}' ? 'bg-ink text-surface' : 'text-muted hover:bg-elevated hover:text-ink'">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <div class="space-y-5 {{ $wide ? 'p-5 sm:p-7' : 'p-4' }}" :class="stats.loading && stats.data ? 'opacity-60 transition-opacity' : ''">
        <template x-if="stats.loading && !stats.data">
            <div class="space-y-3"><div class="h-16 animate-pulse rounded-lg bg-elevated"></div><div class="h-24 animate-pulse rounded-lg bg-elevated"></div></div>
        </template>
        <template x-if="stats.error">
            <p class="text-sm text-danger" x-text="stats.error"></p>
        </template>

        <template x-if="stats.data">
            <div class="space-y-5">
                {{-- Headline numbers --}}
                <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-lg border border-line bg-line text-center">
                    <div class="bg-surface p-3">
                        <dt class="font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Visits') }}</dt>
                        <dd class="mt-0.5 font-display text-2xl text-ink" x-text="stats.data.visits.toLocaleString()"></dd>
                    </div>
                    <div class="bg-surface p-3">
                        <dt class="font-mono text-[10px] uppercase tracking-wider text-subtle" title="{{ __('Distinct visitors per day — no cookies, so someone who comes back another day counts again.') }}">{{ __('Unique visitors') }}</dt>
                        <dd class="mt-0.5 font-display text-2xl text-ink" x-text="stats.data.unique_visitors.toLocaleString()"></dd>
                    </div>
                    <div class="bg-surface p-3">
                        <dt class="font-mono text-[10px] uppercase tracking-wider text-subtle" :title="stats.data.scope === 'platform' ? '{{ __('Every profile view of every talent since launch, before source tracking began too.') }}' : '{{ __('Every profile view since the account was created, before source tracking began too.') }}'">{{ __('All-time views') }}</dt>
                        <dd class="mt-0.5 font-display text-2xl text-ink" x-text="stats.data.lifetime_views.toLocaleString()"></dd>
                    </div>
                </dl>

                <template x-if="stats.data.visits === 0">
                    <p class="rounded-lg bg-elevated px-3 py-4 text-center text-sm text-muted">{{ __('No visits recorded in this period.') }}</p>
                </template>

                <template x-if="stats.data.visits > 0">
                    <div class="{{ $wide ? 'grid gap-x-10 gap-y-6 lg:grid-cols-2' : 'space-y-5' }}">
                        {{-- Visits over time: HTML columns, one per bucket, hover shows the count --}}
                        <div class="lg:col-span-2">
                            <div class="flex {{ $wide ? 'h-40' : 'h-24' }} items-end gap-px" role="img" :aria-label="'{{ __('Visits over time') }}'">
                                <template x-for="p in stats.data.series.points" :key="p.date">
                                    <div class="group relative flex h-full flex-1 items-end">
                                        <div class="w-full rounded-t-sm bg-accent/70 transition-colors group-hover:bg-accent" :style="`height:${statsBar(p.visits)}%`"></div>
                                        <span class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 -translate-x-1/2 whitespace-nowrap rounded bg-ink px-1.5 py-0.5 text-[10px] text-surface opacity-0 group-hover:opacity-100" x-text="`${p.label}: ${p.visits}`"></span>
                                    </div>
                                </template>
                            </div>
                            <div class="mt-1 flex justify-between font-mono text-[10px] text-subtle">
                                <span x-text="stats.data.series.points[0]?.label"></span>
                                <span x-text="stats.data.series.points[stats.data.series.points.length - 1]?.label"></span>
                            </div>
                        </div>

                        {{-- Where they came from: the three channels as one bar + legend --}}
                        <div class="lg:col-span-2">
                            <p class="mb-2 font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('How they arrived') }}</p>
                            <div class="flex h-2.5 overflow-hidden rounded-pill bg-elevated">
                                <template x-for="c in stats.data.channels" :key="c.key">
                                    <div :style="`width:${c.pct}%`" :class="statsTone(c.key)"></div>
                                </template>
                            </div>
                            <ul class="mt-2 grid grid-cols-3 gap-2">
                                <template x-for="c in stats.data.channels" :key="c.key">
                                    <li class="rounded-lg border border-line p-2">
                                        <span class="flex items-center gap-1.5 text-xs text-muted"><span class="h-2 w-2 shrink-0 rounded-full" :class="statsTone(c.key)"></span><span x-text="c.label"></span></span>
                                        <span class="mt-0.5 block text-ink"><b class="font-semibold" x-text="c.visits.toLocaleString()"></b> <span class="text-xs text-subtle" x-text="`${c.pct}%`"></span></span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        {{-- Overall view only: the most-visited talents; a row narrows the panel to that talent --}}
                        <template x-if="stats.data.top_talents && stats.data.top_talents.length">
                            <div class="lg:col-span-2">
                                <p class="mb-2 font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Most visited talents') }} <span class="normal-case tracking-normal">· {{ __('click one to see their numbers') }}</span></p>
                                <ul class="grid gap-x-10 gap-y-1 lg:grid-cols-2">
                                    <template x-for="(t, i) in stats.data.top_talents" :key="t.id">
                                        <li>
                                            <button type="button" @click="pick(t)" class="grid w-full grid-cols-[1.25rem_auto_1fr_auto] items-center gap-x-2.5 rounded-lg px-2 py-1.5 text-start transition hover:bg-elevated">
                                                <span class="text-xs tabular-nums text-subtle" x-text="i + 1"></span>
                                                <span class="grid h-7 w-7 place-items-center overflow-hidden rounded-pill bg-accent-weak text-[10px] font-semibold text-accent-ink">
                                                    <template x-if="t.avatar_url"><img :src="t.avatar_url" alt="" class="h-full w-full object-cover"></template>
                                                    <template x-if="!t.avatar_url"><span x-text="initials(t.display_name)"></span></template>
                                                </span>
                                                <span class="min-w-0"><span class="block truncate text-sm text-ink" x-text="t.display_name || t.slug"></span><span class="block truncate font-mono text-[11px] text-subtle" x-text="'@' + t.slug"></span></span>
                                                <span class="text-xs tabular-nums text-muted"><b class="font-semibold text-ink" x-text="t.visits.toLocaleString()"></b> · <span x-text="`${t.pct}%`"></span></span>
                                            </button>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>

                        {{-- Sources (Fama pages, the direct link, each site/app) --}}
                        <div>
                            <p class="mb-2 font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Sources') }}</p>
                            <ul class="space-y-1.5">
                                <template x-for="s in stats.data.sources" :key="s.key">
                                    <li class="grid grid-cols-[1fr_auto] items-center gap-x-3">
                                        <span class="flex min-w-0 items-center gap-1.5 text-ink"><span class="h-2 w-2 shrink-0 rounded-full" :class="statsTone(s.channel)"></span><span class="truncate" x-text="s.label"></span></span>
                                        <span class="text-xs tabular-nums text-muted"><b class="font-semibold text-ink" x-text="s.visits.toLocaleString()"></b> · <span x-text="`${s.pct}%`"></span></span>
                                        <span class="col-span-2 mt-0.5 h-1 overflow-hidden rounded-pill bg-elevated"><span class="block h-full rounded-pill" :class="statsTone(s.channel)" :style="`width:${s.pct}%`"></span></span>
                                    </li>
                                </template>
                            </ul>
                            <template x-if="stats.data.sites.length">
                                <details class="mt-3 rounded-lg border border-line px-3 py-2">
                                    <summary class="cursor-pointer text-xs font-medium text-muted">{{ __('Referring websites') }}</summary>
                                    <ul class="mt-2 space-y-1">
                                        <template x-for="site in stats.data.sites" :key="site.host">
                                            <li class="flex justify-between gap-3 text-xs"><span dir="ltr" class="truncate font-mono text-ink" x-text="site.host"></span><span class="tabular-nums text-muted" x-text="site.visits"></span></li>
                                        </template>
                                    </ul>
                                </details>
                            </template>
                        </div>

                        {{-- Countries --}}
                        <div>
                            <p class="mb-2 font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Countries') }}</p>
                            <ul class="space-y-1.5">
                                <template x-for="c in stats.data.countries" :key="c.code || 'unknown'">
                                    <li class="grid grid-cols-[auto_1fr_auto] items-center gap-x-2">
                                        <span class="grid h-4 w-6 place-items-center overflow-hidden rounded-sm bg-elevated">
                                            <template x-if="c.flag_url"><img :src="c.flag_url" alt="" class="h-full w-full object-cover"></template>
                                        </span>
                                        <span class="truncate text-ink" x-text="c.name"></span>
                                        <span class="text-xs tabular-nums text-muted"><b class="font-semibold text-ink" x-text="c.visits.toLocaleString()"></b> · <span x-text="`${c.pct}%`"></span></span>
                                        <span class="col-span-3 mt-0.5 h-1 overflow-hidden rounded-pill bg-elevated"><span class="block h-full rounded-pill bg-ink/70" :style="`width:${c.pct}%`"></span></span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        {{-- Devices --}}
                        <div class="flex flex-wrap items-center gap-1.5 lg:col-span-2">
                            <p class="me-1 font-mono text-[10px] uppercase tracking-wider text-subtle">{{ __('Devices') }}</p>
                            <template x-for="d in stats.data.devices" :key="d.key">
                                <span class="rounded-pill bg-elevated px-2.5 py-1 text-xs text-muted"><span x-text="d.label"></span> <b class="font-semibold text-ink" x-text="`${d.pct}%`"></b></span>
                            </template>
                        </div>
                    </div>
                </template>

                <p class="text-xs text-subtle" x-show="stats.data.tracking_since" x-text="'{{ __('Sources and countries are tracked since') }} ' + stats.data.tracking_since + '.'"></p>
                <p class="text-xs text-subtle" x-show="!stats.data.tracking_since">{{ __('No visits tracked yet — sources and countries are recorded from now on.') }}</p>
            </div>
        </template>
    </div>
</section>
