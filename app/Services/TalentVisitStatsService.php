<?php

namespace App\Services;

use App\Models\Talent;
use App\Models\TalentProfileVisit;
use App\Support\Locations;
use App\Support\VisitSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read-only profile-visit statistics (ADR-AV) for one talent — the admin
 * talent drawer's Statistics panel — or for every talent at once — the admin
 * dashboard's Profile visits section, which can also switch to one talent. One grouped query per breakdown, so the
 * query count is fixed whatever the traffic:
 *
 *  totals (visits + unique visitors) · channel × source · other-site hosts ·
 *  countries · devices · a zero-filled time series · when tracking began.
 *
 * "Unique visitors" counts distinct one-day fingerprints (no cookie, no IP is
 * stored), so a person who visits on three days counts three times.
 */
class TalentVisitStatsService
{
    /** Range key => days back (null = since tracking began). */
    public const RANGES = ['7d' => 7, '30d' => 30, '90d' => 90, '365d' => 365, 'all' => null];

    /** How many most-visited talents the platform view lists. */
    public const TOP_TALENTS = 10;

    private const CHANNEL_LABELS = ['internal' => 'Inside Fama', 'direct' => 'Direct link', 'external' => 'Other sites & apps'];

    private const DEVICE_LABELS = ['mobile' => 'Mobile', 'desktop' => 'Desktop', 'tablet' => 'Tablet'];

    /**
     * Everything the Statistics panel shows for one range.
     *
     * @return array<string, mixed>
     */
    public function forTalent(Talent $talent, string $range = '30d'): array
    {
        return $this->build($talent, $range);
    }

    /**
     * The same statistics across EVERY talent (the admin dashboard's overall
     * view), plus the most-visited talents in the period. Unique visitors are
     * per talent per day here too: one person reading two profiles counts twice.
     *
     * @return array<string, mixed>
     */
    public function platform(string $range = '30d'): array
    {
        $stats = $this->build(null, $range);

        $top = TalentProfileVisit::query()->where('visited_at', '>=', CarbonImmutable::parse($stats['from'])->startOfDay())
            ->select('talent_id', DB::raw('COUNT(*) AS visits'))
            ->groupBy('talent_id')->orderByDesc('visits')->limit(self::TOP_TALENTS)->get();
        $talents = Talent::withTrashed()->with('media')->whereIn('id', $top->pluck('talent_id'))->get()->keyBy('id');

        $stats['top_talents'] = $top->map(fn ($row) => [
            'id' => (int) $row->talent_id,
            'display_name' => $talents[$row->talent_id]?->display_name,
            'slug' => $talents[$row->talent_id]?->slug,
            'avatar_url' => $talents[$row->talent_id]?->avatar_url ?: null,
            'visits' => (int) $row->visits,
            'pct' => $stats['visits'] > 0 ? round($row->visits * 100 / $stats['visits'], 1) : 0.0,
        ])->filter(fn ($t) => $t['slug'] !== null)->values();

        return $stats;
    }

    /**
     * Totals, breakdowns and series for one talent, or every talent when null.
     *
     * @return array<string, mixed>
     */
    private function build(?Talent $talent, string $range): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : '30d';
        $today = CarbonImmutable::today();
        $base = fn (): Builder => TalentProfileVisit::query()
            ->when($talent, fn (Builder $q) => $q->where('talent_id', $talent->id));
        $firstVisit = $base()->min('visited_at');
        $trackingSince = $firstVisit ? CarbonImmutable::parse($firstVisit)->startOfDay() : null;

        $days = self::RANGES[$range];
        $from = $days !== null ? $today->subDays($days - 1) : ($trackingSince ?? $today);
        $scope = fn (): Builder => $base()->where('visited_at', '>=', $from->startOfDay());

        // Platform-wide, a "unique visitor" is one fingerprint per talent per day.
        $unique = $talent ? 'COUNT(DISTINCT visitor_hash)' : 'COUNT(DISTINCT talent_id, visitor_hash)';
        $totals = $scope()->selectRaw("COUNT(*) AS visits, {$unique} AS visitors")->first();
        $visits = (int) ($totals->visits ?? 0);

        return [
            'scope' => $talent ? 'talent' : 'platform',
            'range' => $range,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'tracking_since' => $trackingSince?->toDateString(),
            'lifetime_views' => $talent ? (int) $talent->view_count : (int) Talent::query()->sum('view_count'),
            'visits' => $visits,
            'unique_visitors' => (int) ($totals->visitors ?? 0),
            ...$this->breakdowns($scope, $visits),
            'series' => $this->series($scope, $from, $today),
        ];
    }

    /**
     * Channel, source, other-site, country and device breakdowns.
     *
     * @param  callable(): Builder  $scope
     * @return array<string, mixed>
     */
    private function breakdowns(callable $scope, int $visits): array
    {
        $pct = fn (int $n): float => $visits > 0 ? round($n * 100 / $visits, 1) : 0.0;

        $bySource = $scope()->select('channel', 'source', DB::raw('COUNT(*) AS visits'))
            ->groupBy('channel', 'source')->orderByDesc('visits')->get();

        $channels = collect(self::CHANNEL_LABELS)->map(function (string $label, string $key) use ($bySource, $pct) {
            $n = (int) $bySource->where('channel', $key)->sum('visits');

            return ['key' => $key, 'label' => __($label), 'visits' => $n, 'pct' => $pct($n)];
        })->values();

        $sources = $bySource->map(fn ($row) => [
            'key' => $row->source,
            'channel' => $row->channel,
            'label' => __(VisitSource::LABELS[$row->source] ?? ucfirst($row->source)),
            'visits' => (int) $row->visits,
            'pct' => $pct((int) $row->visits),
        ])->values();

        $sites = $scope()->whereNotNull('referrer_host')->where('channel', 'external')
            ->select('referrer_host', DB::raw('COUNT(*) AS visits'))
            ->groupBy('referrer_host')->orderByDesc('visits')->limit(10)->get()
            ->map(fn ($row) => ['host' => $row->referrer_host, 'visits' => (int) $row->visits, 'pct' => $pct((int) $row->visits)])
            ->values();

        $names = array_column(Locations::countries(), 'name', 'code');
        $countries = $scope()->select('country', DB::raw('COUNT(*) AS visits'))
            ->groupBy('country')->orderByDesc('visits')->get()
            ->map(fn ($row) => [
                'code' => $row->country,
                'name' => $row->country ? ($names[$row->country] ?? $row->country) : __('Unknown'),
                'flag_url' => $row->country && is_file(public_path('fama-ui/img/flags/'.strtolower($row->country).'.svg'))
                    ? asset('fama-ui/img/flags/'.strtolower($row->country).'.svg') : null,
                'visits' => (int) $row->visits,
                'pct' => $pct((int) $row->visits),
            ])
            // Known countries first by visits; "Unknown" last.
            ->sortBy(fn ($c) => [$c['code'] === null ? 1 : 0, -$c['visits']])
            ->values();

        $devices = $scope()->whereNotNull('device')->select('device', DB::raw('COUNT(*) AS visits'))
            ->groupBy('device')->orderByDesc('visits')->get()
            ->map(fn ($row) => ['key' => $row->device, 'label' => __(self::DEVICE_LABELS[$row->device] ?? ucfirst($row->device)),
                'visits' => (int) $row->visits, 'pct' => $pct((int) $row->visits)])
            ->values();

        return compact('channels', 'sources', 'sites', 'countries', 'devices');
    }

    /**
     * Visits over time, zero-filled: daily up to 90 days, weekly up to a year,
     * monthly beyond.
     *
     * @param  callable(): Builder  $scope
     * @return array{bucket: string, points: list<array{label: string, date: string, visits: int}>}
     */
    private function series(callable $scope, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $span = (int) $from->diffInDays($to) + 1;
        $bucket = $span <= 90 ? 'day' : ($span <= 366 ? 'week' : 'month');

        $counts = $scope()->selectRaw('DATE(visited_at) AS d, COUNT(*) AS visits')->groupBy('d')->pluck('visits', 'd');

        $points = [];
        $cursor = match ($bucket) {
            'day' => $from,
            'week' => $from->startOfWeek(),
            'month' => $from->startOfMonth(),
        };
        while ($cursor->lte($to)) {
            $next = match ($bucket) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
            };
            $sum = 0;
            for ($d = $cursor; $d->lt($next); $d = $d->addDay()) {
                $sum += (int) ($counts[$d->toDateString()] ?? 0);
            }
            $points[] = [
                'label' => $bucket === 'month' ? $cursor->translatedFormat('M Y') : $cursor->translatedFormat('j M'),
                'date' => $cursor->toDateString(),
                'visits' => $sum,
            ];
            $cursor = $next;
        }

        return ['bucket' => $bucket, 'points' => $points];
    }
}
