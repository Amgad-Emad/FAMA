<?php

use App\Models\Talent;
use App\Models\TalentProfileVisit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Profile visit analytics (ADR-AV): every public-profile visit is recorded with
 * how it arrived, the country and the device (no IP, no cookie), and admins see
 * the statistics in the talent drawer.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->talent = Talent::factory()->create(['slug' => 'layla']);
});

const PHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';

/**
 * Open the public profile as an anonymous visitor with the given headers.
 */
function visitProfile(array $headers = [], string $query = ''): void
{
    // The test client keeps headers between requests — start each visit clean.
    test()->flushHeaders()->withHeaders(['User-Agent' => PHONE_UA, ...$headers])->get('/layla'.$query)->assertOk();
}

/**
 * A visit row written straight to the table (for the stats endpoint).
 */
function visitRow(Talent $talent, array $attributes = []): void
{
    TalentProfileVisit::create([
        'talent_id' => $talent->id, 'visited_at' => now(), 'channel' => 'direct', 'source' => 'direct',
        'referrer_host' => null, 'country' => 'EG', 'device' => 'mobile', 'visitor_hash' => hash('sha256', (string) mt_rand()),
        ...$attributes,
    ]);
}

// ----- Recording ----------------------------------------------------------------

it('records a visit with where it came from, the country and the device — and no IP', function () {
    visitProfile(['Referer' => 'https://l.facebook.com/l.php?u=x', 'CF-IPCountry' => 'AE']);

    $visit = TalentProfileVisit::sole();
    expect($visit->only(['talent_id', 'channel', 'source', 'referrer_host', 'country', 'device']))->toBe([
        'talent_id' => $this->talent->id, 'channel' => 'external', 'source' => 'facebook',
        'referrer_host' => 'l.facebook.com', 'country' => 'AE', 'device' => 'mobile',
    ]);
    expect($visit->visitor_hash)->toHaveLength(64)
        ->and(json_encode($visit->getAttributes()))->not->toContain('127.0.0.1');
});

it('tells a Fama search visit, an inside-Fama visit and a direct link apart', function () {
    visitProfile([], '?via=search');
    visitProfile(['Referer' => url('/feed')]);
    visitProfile();

    expect(TalentProfileVisit::orderBy('id')->pluck('source')->all())->toBe(['fama_search', 'fama_feed', 'direct'])
        ->and(TalentProfileVisit::orderBy('id')->pluck('channel')->all())->toBe(['internal', 'internal', 'direct']);
});

it('treats an unknown or Tor country as unknown', function () {
    visitProfile(['CF-IPCountry' => 'XX']);
    visitProfile(['CF-IPCountry' => 'T1']);

    expect(TalentProfileVisit::whereNull('country')->count())->toBe(2);
});

it('never records bots, link previews, the owner or staff', function () {
    visitProfile(['User-Agent' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)']);
    visitProfile(['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)']);
    visitProfile(['User-Agent' => 'WhatsApp/2.23.20.0']);

    $this->actingAs($this->talent, 'talent')->get('/layla')->assertOk();
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($this->admin, 'admin')->get('/layla?staff_preview=1')->assertOk();

    expect(TalentProfileVisit::count())->toBe(0);
});

it('records nothing when analytics is switched off', function () {
    config(['analytics.enabled' => false]);
    visitProfile();

    expect(TalentProfileVisit::count())->toBe(0);
});

// ----- The admin statistics ----------------------------------------------------------

it('gives admins totals, channels, sources, sites, countries, devices and a series', function () {
    visitRow($this->talent, ['channel' => 'internal', 'source' => 'fama_feed', 'country' => 'EG', 'visitor_hash' => str_repeat('a', 64)]);
    visitRow($this->talent, ['channel' => 'internal', 'source' => 'fama_feed', 'country' => 'EG', 'visitor_hash' => str_repeat('a', 64)]);
    visitRow($this->talent, ['channel' => 'external', 'source' => 'instagram', 'referrer_host' => 'l.instagram.com', 'country' => 'AE', 'device' => 'desktop']);
    visitRow($this->talent, ['channel' => 'direct', 'source' => 'direct', 'country' => null]);
    visitRow($this->talent, ['visited_at' => now()->subDays(40)]); // outside 30d
    visitRow(Talent::factory()->create(), []); // someone else

    $data = $this->actingAs($this->admin, 'admin')
        ->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => '30d']))
        ->assertOk()->json('data');

    expect($data['visits'])->toBe(4)
        ->and($data['unique_visitors'])->toBe(3)
        ->and(collect($data['channels'])->pluck('visits', 'key')->all())->toBe(['internal' => 2, 'direct' => 1, 'external' => 1])
        ->and($data['sources'][0])->toMatchArray(['key' => 'fama_feed', 'label' => 'Fama feed', 'visits' => 2, 'pct' => 50])
        ->and($data['sites'])->toBe([['host' => 'l.instagram.com', 'visits' => 1, 'pct' => 25]])
        ->and(collect($data['countries'])->pluck('visits', 'name')->all())->toBe(['Egypt' => 2, 'United Arab Emirates' => 1, 'Unknown' => 1])
        ->and($data['countries'][0]['flag_url'])->toEndWith('fama-ui/img/flags/eg.svg')
        ->and(collect($data['devices'])->pluck('visits', 'key')->all())->toBe(['mobile' => 3, 'desktop' => 1])
        ->and($data['series']['bucket'])->toBe('day')
        ->and($data['series']['points'])->toHaveCount(30)
        ->and(array_sum(array_column($data['series']['points'], 'visits')))->toBe(4);

    $all = $this->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => 'all']))->json('data');
    expect($all['visits'])->toBe(5)
        ->and($all['tracking_since'])->toBe(now()->subDays(40)->toDateString());
});

it('answers with a fixed number of queries whatever the traffic', function () {
    foreach (range(1, 60) as $i) {
        visitRow($this->talent, ['source' => ['direct', 'fama_feed', 'google'][$i % 3], 'country' => ['EG', 'AE', 'SA', 'GB'][$i % 4]]);
    }
    $this->actingAs($this->admin, 'admin');
    // Warm-up: the first request also loads the permission cache.
    $this->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => '30d']))->assertOk();

    DB::enableQueryLog();
    $this->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => '30d']))->assertOk();
    $small = count(DB::getQueryLog());

    foreach (range(1, 120) as $i) {
        visitRow($this->talent, ['source' => 'instagram', 'country' => 'FR']);
    }
    DB::flushQueryLog();
    $this->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => '30d']))->assertOk();

    expect(count(DB::getQueryLog()))->toBe($small);
});

it('is for staff who moderate content, and rejects an unknown range', function () {
    $this->getJson(route('admin.moderation.talents.stats', $this->talent))->assertUnauthorized();

    $powerless = User::factory()->create();
    $this->actingAs($powerless, 'admin')->getJson(route('admin.moderation.talents.stats', $this->talent))->assertForbidden();

    app('auth')->forgetGuards();
    $this->actingAs($this->admin, 'admin')
        ->getJson(route('admin.moderation.talents.stats', [$this->talent, 'range' => 'forever']))
        ->assertUnprocessable();
});

it('puts the Statistics panel in the talent drawer', function () {
    $this->actingAs($this->admin, 'admin')->get(route('admin.moderation.index', ['queue' => 'talents']))
        ->assertOk()->assertSee('talentStatsTitle', false)->assertSee('statsRange', false);
});

// ----- Dashboard: every talent, or one picked talent -------------------------------

it('adds up every talent on the dashboard and lists the most visited first', function () {
    $other = Talent::factory()->create(['slug' => 'omar']);
    visitRow($this->talent, ['source' => 'direct']);
    visitRow($other, ['channel' => 'external', 'source' => 'instagram', 'country' => 'AE']);
    visitRow($other, ['channel' => 'external', 'source' => 'facebook', 'country' => 'AE']);
    visitRow($other, ['visited_at' => now()->subDays(40)]); // outside 30 days

    $data = $this->actingAs($this->admin, 'admin')
        ->getJson(route('admin.dashboard.visits', ['range' => '30d']))->assertOk()->json('data');

    expect($data['scope'])->toBe('platform')
        ->and($data['visits'])->toBe(3)
        ->and(collect($data['channels'])->firstWhere('key', 'external')['visits'])->toBe(2)
        ->and(collect($data['countries'])->firstWhere('code', 'AE')['visits'])->toBe(2)
        ->and(array_column($data['top_talents'], 'slug'))->toBe(['omar', 'layla'])
        ->and($data['top_talents'][0]['visits'])->toBe(2);
});

it('narrows the dashboard to one talent, and 404s an unknown one', function () {
    $other = Talent::factory()->create(['slug' => 'omar']);
    visitRow($this->talent);
    visitRow($other);
    visitRow($other);

    $this->actingAs($this->admin, 'admin')
        ->getJson(route('admin.dashboard.visits', ['range' => '30d', 'talent' => $other->id]))
        ->assertOk()
        ->assertJsonPath('data.scope', 'talent')
        ->assertJsonPath('data.visits', 2)
        ->assertJsonPath('data.talent.slug', 'omar')
        ->assertJsonMissingPath('data.top_talents');

    $this->getJson(route('admin.dashboard.visits', ['talent' => 999999]))->assertNotFound();
});

it('keeps the dashboard visits for content moderators and shows the section', function () {
    $powerless = User::factory()->create();
    $this->actingAs($powerless, 'admin')->getJson(route('admin.dashboard.visits'))->assertForbidden();
    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('adminVisits()', false);

    app('auth')->forgetGuards();
    $this->actingAs($this->admin, 'admin')->get(route('admin.dashboard'))
        ->assertOk()->assertSee('adminVisits()', false)->assertSee('visitsTitle', false);
});

// ----- Retention -------------------------------------------------------------------

it('prunes visits older than the retention window', function () {
    config(['analytics.retention_days' => 30]);
    visitRow($this->talent, ['visited_at' => now()->subDays(31)]);
    visitRow($this->talent, ['visited_at' => now()->subDays(29)]);

    $this->artisan('analytics:prune-visits')->assertSuccessful();

    expect(TalentProfileVisit::count())->toBe(1);
});
