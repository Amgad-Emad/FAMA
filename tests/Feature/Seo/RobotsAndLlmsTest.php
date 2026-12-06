<?php

use App\Models\Talent;
use Illuminate\Support\Facades\Cache;

/**
 * robots.txt + llms.txt (ADR-AO, 2026-12-05 amendment): robots points at the
 * sitemap, keeps every crawler (AI ones included, by name) out of admin and
 * talent-area paths in both locales without blocking usernames that merely
 * start with those words; auth pages are NOT blocked — they stay fetchable so
 * crawlers see their noindex; llms.txt is plain text and links the key
 * public sections.
 */
beforeEach(function () {
    Cache::flush();
    config(['seo.indexable' => true]);
});

/**
 * The robots.txt body split into its groups: [user-agents[], rules[]].
 *
 * @return list<array{agents: list<string>, rules: list<string>}>
 */
function robotsGroups(string $body): array
{
    $groups = [];
    foreach (preg_split("/\n\s*\n/", trim($body)) as $block) {
        $lines = array_values(array_filter(explode("\n", $block), fn ($l) => $l !== '' && ! str_starts_with($l, '#')));
        $agents = array_values(array_map(fn ($l) => trim(substr($l, 11)), array_filter($lines, fn ($l) => str_starts_with($l, 'User-agent:'))));
        if ($agents !== []) {
            $groups[] = ['agents' => $agents, 'rules' => array_values(array_filter($lines, fn ($l) => ! str_starts_with($l, 'User-agent:')))];
        }
    }

    return $groups;
}

it('references the sitemap and serves plain text', function () {
    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Sitemap: '.route('seo.sitemap'), false);
});

it('disallows admin, talent-area and private paths in both locales, for every group', function () {
    $groups = robotsGroups($this->get('/robots.txt')->getContent());
    expect($groups)->toHaveCount(2);

    foreach ($groups as $group) {
        expect($group['rules'])->toContain(
            'Disallow: /admin/', 'Disallow: /ar/admin/',
            'Disallow: /talent/', 'Disallow: /ar/talent/',
            'Disallow: /notifications/', 'Disallow: /ar/notifications/',
            'Disallow: /auth/', 'Disallow: /ar/auth/',
            'Allow: /',
        );
    }
});

it('blocks ?preview and ?visitor in any parameter position', function () {
    $body = $this->get('/robots.txt')->getContent();

    expect($body)->toContain("Disallow: /*?*preview=\n")->toContain("Disallow: /*?*visitor=\n")
        ->not->toContain('Disallow: /*?preview=');

    // Google's wildcard semantics: `*` = any run of characters.
    $matches = fn (string $rule, string $url) => (bool) preg_match('#^'.str_replace('\*', '.*', preg_quote($rule, '#')).'#', $url);
    expect($matches('/*?*preview=', '/lina?preview=1'))->toBeTrue()
        ->and($matches('/*?*preview=', '/lina/work/3?skill=styling&preview=1'))->toBeTrue()
        ->and($matches('/*?*visitor=', '/lina/work/3?a=b&visitor=1'))->toBeTrue()
        ->and($matches('/*?*preview=', '/lina'))->toBeFalse();
});

it('leaves the auth pages crawlable so their noindex is seen', function () {
    $body = $this->get('/robots.txt')->getContent();

    foreach (['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/confirm-password'] as $page) {
        expect($body)->not->toContain('Disallow: '.$page)->not->toContain('Disallow: /ar'.$page);
    }
});

it('never blocks a username that merely starts with a disallowed word', function () {
    $body = $this->get('/robots.txt')->getContent();

    foreach (['/login', '/register', '/profile', '/dashboard', '/docs', '/notifications'] as $page) {
        expect($body)->not->toMatch('#^Disallow: '.preg_quote($page, '#').'$#m');   // only "/login$" or "/notifications/"
    }
});

it('welcomes the AI crawlers by name on public pages', function () {
    $groups = robotsGroups($this->get('/robots.txt')->getContent());
    $ai = $groups[1];

    expect($ai['agents'])->toContain('GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended')
        ->and($ai['rules'])->toContain('Allow: /')
        ->and($ai['rules'])->not->toContain('Disallow: /');
});

it('shuts everything on a non-indexable copy (staging, local)', function () {
    config(['seo.indexable' => false]);

    expect($this->get('/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
});

it('keeps login, register and the password pages out of search with noindex (meta + header)', function () {
    foreach ([route('login'), route('register'), route('password.request'), route('password.reset', ['token' => 'abc'])] as $url) {
        $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
});

it('serves llms.txt as plain text with the key public sections', function () {
    $live = Talent::factory()->create(['is_published' => true, 'display_name' => 'Lina Haddad']);
    Talent::factory()->create(['is_published' => false, 'display_name' => 'Hidden Person']);

    $this->get('/llms.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('# Fama', false)
        ->assertSee('[Feed]('.route('feed').')', false)
        ->assertSee('[Privacy Policy]('.route('privacy').')', false)
        ->assertSee('[Join Fama]('.route('register').')', false)
        ->assertSee('[Sitemap]('.route('seo.sitemap').')', false)
        ->assertSee(url('/').'/ar/{username}', false)
        ->assertSee('[Lina Haddad]('.route('talent.public', ['slug' => $live->slug]).')', false)
        ->assertDontSee('Hidden Person');
});
