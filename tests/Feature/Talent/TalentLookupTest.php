<?php

use App\Models\Speciality;
use App\Models\Talent;
use App\Models\TalentSocialHandle;
use App\Models\TalentType;
use App\Queries\TalentLookup;
use App\Support\TalentLookupTerm;
use Database\Seeders\SpecialitySeeder;
use Database\Seeders\TalentTypeSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Nav "find a talent" search (ADR-AU): GET /search/talents?q= — signed-in
 * talents search PUBLIC profiles by name, @username, Fama/social link, skill,
 * speciality or place (App\Support\TalentLookupTerm + App\Queries\TalentLookup).
 */

beforeEach(fn () => $this->seed([TalentTypeSeeder::class, SpecialitySeeder::class]));

/**
 * A Live talent with a fixed name/place and, optionally, one skill.
 */
function lookupTalent(string $slug, string $name, array $extra = [], ?string $skill = null): Talent
{
    $talent = Talent::factory()->create(['slug' => $slug, 'display_name' => $name,
        'base_city' => 'Cairo', 'base_country' => 'Egypt', 'headline' => ['en' => 'Creative', 'ar' => 'مبدع'], ...$extra]);

    if ($skill !== null) {
        $talent->talentTypes()->attach(TalentType::where('slug', $skill)->value('id'), ['is_primary' => true, 'position' => 0]);
    }

    return $talent;
}

/**
 * Search as a signed-in talent; returns the result usernames in order.
 *
 * @return list<string>
 */
function lookup(string $q): array
{
    $viewer = Talent::where('slug', 'the-viewer')->first() ?? lookupTalent('the-viewer', 'Zz Viewer', ['base_city' => 'Oslo', 'base_country' => 'Norway']);

    // Switching talents mid-test: start a fresh session (EnsureTalentSessionIsCurrent).
    test()->flushSession();
    app('auth')->forgetGuards();

    return test()->actingAs($viewer, 'talent')
        ->getJson(route('talents.lookup', ['q' => $q]))
        ->assertOk()
        ->json('data.results.*.username') ?? [];
}

// ----- The input parser ---------------------------------------------------------

it('reads Fama links (any host, scheme, locale or project path), @handles and social links', function () {
    $cases = [
        'https://fama.test/layla' => ['layla', null, null],
        'fama.so/layla?skill=photography' => ['layla', null, null],
        'https://www.fama.test/ar/layla/work/12' => ['layla', null, null],
        '@layla.h' => ['layla.h', 'layla.h', null],
        'instagram.com/layla.h/' => [null, 'layla.h', 'instagram'],
        'https://www.tiktok.com/@layla' => [null, 'layla', 'tiktok'],
        'linkedin.com/in/layla-hassan' => [null, 'layla-hassan', 'linkedin'],
    ];

    foreach ($cases as $input => [$username, $handle, $platform]) {
        $term = TalentLookupTerm::parse($input);
        expect([$term->username, $term->socialHandle, $term->socialPlatform])->toBe([$username, $handle, $platform], $input);
    }
});

it('treats plain text as words — including a dotted word that is not a link', function () {
    expect(TalentLookupTerm::parse('  Layla   Photographer, Cairo ')->tokens)->toBe(['layla', 'photographer', 'cairo'])
        ->and(TalentLookupTerm::parse('dr.webster')->tokens)->toBe(['dr.webster'])
        ->and(TalentLookupTerm::parse('dr.webster')->isExact())->toBeFalse()
        ->and(TalentLookupTerm::parse('a b c d e f')->tokens)->toHaveCount(TalentLookupTerm::MAX_TOKENS)
        ->and(TalentLookupTerm::parse('   ')->isEmpty())->toBeTrue();
});

// ----- What it finds ---------------------------------------------------------------

it('finds a talent by username, display name, profile link and @handle — exact username first', function () {
    lookupTalent('layla-hassan-2', 'Layla Two');
    lookupTalent('layla', 'Layla Hassan');

    expect(lookup('layla')[0])->toBe('layla')
        ->and(lookup('Hassan')[0])->toBe('layla') // name word beats a username fragment
        ->and(lookup('https://fama.test/ar/layla/work/3'))->toBe(['layla'])
        ->and(lookup('@layla')[0])->toBe('layla')
        ->and(lookup('layla'))->toContain('layla-hassan-2');
});

it('finds a talent by a social link or handle and says which account matched', function () {
    $talent = lookupTalent('nour', 'Nour El-Sherif');
    TalentSocialHandle::create(['talent_id' => $talent->id, 'platform' => 'instagram', 'handle' => 'nour.shoots', 'url' => 'https://instagram.com/nour.shoots', 'position' => 0]);

    $this->actingAs($talent, 'talent')
        ->getJson(route('talents.lookup', ['q' => 'https://instagram.com/nour.shoots/']))
        ->assertOk()
        ->assertJsonPath('data.results.0.username', 'nour')
        ->assertJsonPath('data.results.0.matched.key', 'social')
        ->assertJsonPath('data.results.0.matched.value', 'Instagram @nour.shoots');

    expect(lookup('nour.sh'))->toBe(['nour']);

    // Same handle on ANOTHER platform: no exact match, so it falls back to the handle as a
    // word — and the row is honest about which account matched (people reuse handles).
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($talent, 'talent')
        ->getJson(route('talents.lookup', ['q' => 'tiktok.com/@nour.shoots']))
        ->assertJsonPath('data.results.0.username', 'nour')
        ->assertJsonPath('data.results.0.matched.value', 'Instagram @nour.shoots');
});

it('finds talents by skill (English or Arabic), speciality and place', function () {
    lookupTalent('omar', 'Omar Khaled', [], 'photography');
    $sara = lookupTalent('sara', 'Sara Fathy', ['base_city' => 'Riyadh', 'base_country' => 'Saudi Arabia'], 'modeling');
    $speciality = Speciality::where('talent_type_id', TalentType::where('slug', 'modeling')->value('id'))->first();
    $sara->specialities()->attach($speciality->id, ['position' => 0]);

    $arabic = TalentType::where('slug', 'photography')->first()->getTranslation('name', 'ar');

    expect(lookup('photography'))->toBe(['omar'])
        ->and(lookup($arabic))->toBe(['omar'])
        ->and(lookup(mb_strtolower($speciality->getTranslation('name', 'en'))))->toContain('sara')
        ->and(lookup('riyadh'))->toBe(['sara']);

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($sara, 'talent')->getJson(route('talents.lookup', ['q' => 'photography']))
        ->assertJsonPath('data.results.0.matched.key', 'skill')
        ->assertJsonPath('data.results.0.skill', 'Photography');
});

it('needs EVERY word to match something, so words narrow the search', function () {
    lookupTalent('omar', 'Omar Khaled', [], 'photography');
    lookupTalent('tarek', 'Tarek Sobhy', ['base_city' => 'Riyadh', 'base_country' => 'Saudi Arabia'], 'photography');

    expect(lookup('photography cairo'))->toBe(['omar'])
        ->and(lookup('photography'))->toEqualCanonicalizing(['omar', 'tarek']);
});

it('treats dots, dashes, underscores and spaces alike (dr.webster finds Dr. Webster)', function () {
    lookupTalent('dr-webster-doyle-0827', 'Dr. Webster Doyle');

    expect(lookup('dr.webster'))->toBe(['dr-webster-doyle-0827'])
        ->and(lookup('dr webster'))->toBe(['dr-webster-doyle-0827'])
        ->and(lookup('webster_doyle'))->toBe(['dr-webster-doyle-0827']);
});

// ----- Privacy -----------------------------------------------------------------------

it('never finds a profile that is not public: draft, private, suspended or deleted', function () {
    lookupTalent('hidden-draft', 'Hidden Person', ['is_published' => false, 'status' => 'draft']);
    lookupTalent('hidden-private', 'Hidden Person', ['is_published' => false, 'status' => 'unpublished']);
    lookupTalent('hidden-suspended', 'Hidden Person', ['is_published' => false, 'status' => 'suspended']);
    lookupTalent('hidden-deleted', 'Hidden Person')->delete();
    lookupTalent('shown', 'Hidden Person');

    expect(lookup('hidden person'))->toBe(['shown'])
        ->and(lookup('https://fama.test/hidden-private'))->toBe([])
        ->and(lookup('@hidden-draft'))->toBe([]);
});

it('is for signed-in talents only', function () {
    $this->getJson(route('talents.lookup', ['q' => 'layla']))->assertUnauthorized();
});

// ----- Robustness ----------------------------------------------------------------------

it('escapes LIKE wildcards and answers empty input with no results', function () {
    lookupTalent('layla', 'Layla Hassan');

    expect(lookup('%'))->toBe([])
        ->and(lookup('_'))->toBe([])
        ->and(lookup(''))->toBe([]);
});

it('returns at most eight rows with a fixed number of queries', function () {
    foreach (range(1, 12) as $i) {
        $t = lookupTalent("model-{$i}", "Model Person {$i}", [], 'modeling');
        TalentSocialHandle::create(['talent_id' => $t->id, 'platform' => 'instagram', 'handle' => "model{$i}", 'url' => "https://instagram.com/model{$i}", 'position' => 0]);
    }

    DB::enableQueryLog();
    $results = app(TalentLookup::class)->search(TalentLookupTerm::parse('model'));
    $queries = count(DB::getQueryLog());

    expect($results)->toHaveCount(TalentLookup::LIMIT)
        ->and($queries)->toBeLessThanOrEqual(5); // talents + skills + specialities + handles + media
});

it('puts the search in the signed-in talent nav, and nowhere for guests', function () {
    $talent = lookupTalent('layla', 'Layla Hassan');

    $this->get(route('feed'))->assertDontSee('fxFindInput', false);

    $this->actingAs($talent, 'talent')->get(route('talent.projects'))
        ->assertOk()
        ->assertSee('fxFindInput', false)
        ->assertSee(str_replace('/', '\\/', route('talents.lookup')), false)
        ->assertSee('fama-ui/css/search.css', false);
});
