<?php

use App\Actions\Feed\ShareProjectAsPost;
use App\Models\Project;
use App\Models\Talent;
use App\Models\TalentType;
use App\Notifications\Credits\ProjectCreditRequested;
use Database\Seeders\BlockTypeSeeder;
use Database\Seeders\TalentTypeSeeder;
use Illuminate\Support\Facades\Notification;

/**
 * Project visibility (ADR-AT): draft (owners only) · link (anyone with the URL,
 * never listed) · public (on the profile). Model::isListed/isShared/isViewableBy
 * are the one home; TalentProjectService::setVisibility the one writer.
 */
beforeEach(function () {
    $this->seed([TalentTypeSeeder::class, BlockTypeSeeder::class]);
    $this->skill = TalentType::where('slug', 'modeling')->firstOrFail();
    $this->owner = visTalent('owner-vis', $this->skill);
});

/** A published talent holding one skill. */
function visTalent(string $slug, TalentType $skill): Talent
{
    $talent = Talent::factory()->create(['slug' => $slug, 'is_published' => true]);
    $talent->talentTypes()->attach($skill->id, ['is_primary' => true, 'position' => 0]);

    return $talent;
}

/** Create a project through the real endpoint as the owner; returns its data. */
function visProject(string $title, ?string $visibility = null): array
{
    return test()->actingAs(test()->owner, 'talent')->postJson(route('talent.projects.store'), array_filter([
        'title' => ['en' => $title],
        'skill_ids' => [test()->skill->id],
        'visibility' => $visibility,
    ]))->assertCreated()->json('data');
}

it('saves a new project as a draft, which is never featured', function () {
    $data = visProject('Half done', 'draft');

    expect($data['visibility'])->toBe('draft')
        ->and($data['is_featured'])->toBeFalse()
        ->and(Project::find($data['id'])->visibility)->toBe('draft')
        ->and($this->owner->fresh()->featured_project_id)->toBeNull();
});

it('creates a public project when no visibility is sent (the original API contract)', function () {
    expect(visProject('Old client')['visibility'])->toBe('public');
});

it('shows a draft only to its owners — a 404 for everyone else', function () {
    $data = visProject('Secret', 'draft');
    $url = route('talent.work', ['slug' => $this->owner->slug, 'project' => $data['id']]);

    app('auth')->forgetGuards();
    $this->get($url)->assertNotFound();

    $stranger = visTalent('stranger-vis', $this->skill);
    $this->flushSession();
    $this->actingAs($stranger, 'talent')->get($url)->assertNotFound();

    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($this->owner, 'talent')->get($url)->assertOk()->assertSee(__('Only you can see this.'));
});

it('opens a link-only project for anyone, keeps it out of search, the profile and the sitemap', function () {
    $data = visProject('By link', 'link');
    $url = route('talent.work', ['slug' => $this->owner->slug, 'project' => $data['id']]);

    app('auth')->forgetGuards();
    $this->get($url)->assertOk()->assertSee('<meta name="robots" content="noindex', false);

    $project = Project::find($data['id']);
    $this->owner->load(['projects.talentTypes', 'creditedProjects']);
    expect($this->owner->portfolioProjects($this->skill->id)->pluck('id'))->not->toContain($project->id);

    $this->get('/sitemaps/projects-1.xml')->assertDontSee('/work/'.$project->id.'<', false);
});

it('lists a public project on the profile', function () {
    $data = visProject('Out there', 'public');
    $this->owner->load(['projects.talentTypes', 'creditedProjects']);

    expect($this->owner->portfolioProjects($this->skill->id)->pluck('id'))->toContain($data['id']);
});

it('asks nobody while a draft, then asks the credited people when it is shared', function () {
    Notification::fake();
    $data = visProject('Team job', 'draft');
    $peer = visTalent('peer-vis', $this->skill);

    $this->actingAs($this->owner, 'talent')->postJson(route('talent.projects.credits.store', $data['id']), [
        'talent_id' => $peer->id, 'talent_type_id' => $this->skill->id, 'role' => 'Stylist',
    ])->assertCreated()->assertJsonPath('message', __('Credit added — they’re asked when you publish.'));
    Notification::assertNothingSentTo($peer);

    // The peer's Credits page does not list a request nobody sent yet.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($peer, 'talent')->getJson(route('talent.credits.data'))->assertOk()->assertJsonCount(0, 'data.credits');

    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($this->owner, 'talent')->patchJson(route('talent.projects.visibility', $data['id']), ['visibility' => 'public'])
        ->assertOk()->assertJsonPath('data.visibility', 'public');
    Notification::assertSentTo($peer, ProjectCreditRequested::class);
});

it('never changes visibility through the autosave', function () {
    $data = visProject('Steady', 'draft');

    $this->actingAs($this->owner, 'talent')->patchJson(route('talent.projects.update', $data['id']), [
        'title' => ['en' => 'Steady'], 'skill_ids' => [$this->skill->id], 'visibility' => 'public',
    ])->assertOk();

    expect(Project::find($data['id'])->visibility)->toBe('draft');
});

it('lets only an owner change who can see it', function () {
    $data = visProject('Mine', 'draft');
    $stranger = visTalent('stranger2-vis', $this->skill);

    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($stranger, 'talent')->patchJson(route('talent.projects.visibility', $data['id']), ['visibility' => 'public'])
        ->assertForbidden();
    expect(Project::find($data['id'])->visibility)->toBe('draft');
});

it('moves the featured pick when the featured project goes back to draft', function () {
    $first = visProject('First', 'public');
    $second = visProject('Second', 'public');
    expect($this->owner->fresh()->featured_project_id)->toBe($first['id']);

    $this->actingAs($this->owner, 'talent')->patchJson(route('talent.projects.visibility', $first['id']), ['visibility' => 'draft'])->assertOk();

    expect($this->owner->fresh()->featured_project_id)->toBe($second['id']);
});

it('refuses to share a draft or link-only project to the feed', function () {
    $project = Project::find(visProject('Not yet', 'link')['id']);

    expect(fn () => app(ShareProjectAsPost::class)($this->owner, $project))
        ->toThrow(InvalidArgumentException::class);
});
