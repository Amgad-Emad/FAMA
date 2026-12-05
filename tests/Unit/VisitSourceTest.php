<?php

use App\Support\VisitSource;

/*
 * The visit classifier (ADR-AV) — pure, no app needed: [channel, source, referrer host].
 */

$own = ['fama.so', 'fama.test'];
$chrome = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

it('reads Fama pages as "inside Fama", by the page they came from', function () use ($own, $chrome) {
    $cases = [
        'https://fama.so/feed' => 'fama_feed',
        'https://fama.so/' => 'fama_feed',
        'https://www.fama.so/ar/posts/12' => 'fama_post',
        'https://fama.so/omar/work/4' => 'fama_project',
        'https://fama.so/omar' => 'fama_profile',
        'https://fama.so/notifications/all' => 'fama_notifications',
        'https://fama.test/talent/projects' => 'fama_dashboard',
        'https://fama.so/login' => 'fama_other',
    ];
    foreach ($cases as $referer => $source) {
        expect(VisitSource::classify($referer, '', '', $chrome, $own))->toBe(['internal', $source, null], $referer);
    }
    expect(VisitSource::classify('https://fama.so/feed', 'search', '', $chrome, $own))->toBe(['internal', 'fama_search', null]);
});

it('names other sites and apps, including country search engines and webmail', function () use ($own, $chrome) {
    $cases = [
        'https://l.facebook.com/l.php?u=x' => ['facebook', 'l.facebook.com'],
        'https://l.instagram.com/' => ['instagram', 'l.instagram.com'],
        'https://t.co/abc' => ['x', 't.co'],
        'https://www.google.com.eg/' => ['google', 'google.com.eg'],
        'https://mail.google.com/mail/u/0' => ['email', 'mail.google.com'],
        'https://web.whatsapp.com/' => ['whatsapp', 'web.whatsapp.com'],
        'https://some-blog.example/post' => ['other', 'some-blog.example'],
        'android-app://com.instagram.android/' => ['instagram', 'com.instagram.android'],
    ];
    foreach ($cases as $referer => [$source, $host]) {
        expect(VisitSource::classify($referer, '', '', $chrome, $own))->toBe(['external', $source, $host], $referer);
    }
});

it('falls back to utm_source, then the in-app browser, then "direct link"', function () use ($own, $chrome) {
    expect(VisitSource::classify('', '', 'IG', $chrome, $own))->toBe(['external', 'instagram', null])
        ->and(VisitSource::classify('', '', 'newsletter', $chrome, $own))->toBe(['external', 'email', null])
        ->and(VisitSource::classify('', '', 'mystery', $chrome, $own))->toBe(['external', 'other', null])
        ->and(VisitSource::classify('', '', '', 'Mozilla/5.0 (iPhone) Mobile/15E148 Instagram 312.0', $own))->toBe(['external', 'instagram', null])
        ->and(VisitSource::classify('', '', '', 'Mozilla/5.0 (iPhone) [FBAN/FBIOS;FBAV/450.0]', $own))->toBe(['external', 'facebook', null])
        ->and(VisitSource::classify('', '', '', $chrome, $own))->toBe(['direct', 'direct', null]);
});

it('labels every source it can produce', function () {
    $sources = array_unique([...array_values(VisitSource::HOSTS), 'direct', 'other', 'fama_feed', 'fama_search', 'fama_profile',
        'fama_project', 'fama_post', 'fama_notifications', 'fama_dashboard', 'fama_other']);
    foreach ($sources as $source) {
        expect(VisitSource::LABELS)->toHaveKey($source);
    }
});
