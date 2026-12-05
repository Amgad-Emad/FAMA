<?php

namespace App\Support;

use App\Data\Analytics\ProfileVisitData;
use Illuminate\Http\Request;

/**
 * Classifies a public-profile visit (ADR-AV) — THE one home of "where did this
 * visitor come from". Three channels:
 *
 *  - internal  from a Fama page (feed, search, another profile, a project, a post …)
 *  - direct    opened the talent's link with no referring page (typed, bookmarked,
 *              pasted from a chat or an app that strips the referrer)
 *  - external  another site or app (Facebook, Instagram, Google, WhatsApp …)
 *
 * Signals, strongest first: our own `?via=` tag (the nav search adds via=search),
 * `utm_source`, the Referer header (web or android-app://), then the in-app
 * browser's user agent (Instagram/Facebook/TikTok open links without a referrer
 * but say who they are). Country = the CDN's geo header (no IP lookup, no IP
 * stored). Crawlers and link-preview fetchers are flagged as bots.
 */
final class VisitSource
{
    /** Referrer host suffix → source. */
    public const HOSTS = [
        // Webmail first: mail.google.com must not read as Google search.
        'mail.google.com' => 'email', 'outlook.live.com' => 'email', 'outlook.office.com' => 'email', 'mail.yahoo.com' => 'email',
        'facebook.com' => 'facebook', 'fb.com' => 'facebook', 'fb.me' => 'facebook', 'messenger.com' => 'facebook',
        'instagram.com' => 'instagram', 'instagr.am' => 'instagram',
        'tiktok.com' => 'tiktok',
        'x.com' => 'x', 'twitter.com' => 'x', 't.co' => 'x',
        'linkedin.com' => 'linkedin', 'lnkd.in' => 'linkedin',
        'whatsapp.com' => 'whatsapp', 'wa.me' => 'whatsapp',
        't.me' => 'telegram', 'telegram.org' => 'telegram',
        'snapchat.com' => 'snapchat',
        'pinterest.com' => 'pinterest', 'pin.it' => 'pinterest',
        'youtube.com' => 'youtube', 'youtu.be' => 'youtube',
        'behance.net' => 'behance', 'dribbble.com' => 'dribbble', 'vimeo.com' => 'vimeo',
        'reddit.com' => 'reddit', 'threads.net' => 'threads',
        'google.com' => 'google', 'bing.com' => 'bing', 'yahoo.com' => 'yahoo',
        'duckduckgo.com' => 'duckduckgo', 'yandex.ru' => 'yandex', 'yandex.com' => 'yandex',
    ];

    /** android-app://<package> referrers → source. */
    private const ANDROID_APPS = [
        'com.instagram.android' => 'instagram', 'com.facebook.katana' => 'facebook', 'com.facebook.orca' => 'facebook',
        'com.whatsapp' => 'whatsapp', 'org.telegram.messenger' => 'telegram', 'com.zhiliaoapp.musically' => 'tiktok',
        'com.ss.android.ugc.trill' => 'tiktok', 'com.twitter.android' => 'x', 'com.linkedin.android' => 'linkedin',
        'com.snapchat.android' => 'snapchat', 'com.google.android.gm' => 'email', 'com.google.android.googlequicksearchbox' => 'google',
        'com.pinterest' => 'pinterest',
    ];

    /** In-app browser user-agent markers → source (they often send no referrer). */
    private const IN_APP = [
        '/\bInstagram\b/i' => 'instagram', '/FBAN|FBAV|FB_IAB|FBIOS/' => 'facebook', '/musical_ly|BytedanceWebview|TikTok/i' => 'tiktok',
        '/Snapchat/i' => 'snapchat', '/LinkedInApp/i' => 'linkedin', '/Twitter/i' => 'x', '/Pinterest/i' => 'pinterest',
        '/Telegram/i' => 'telegram',
    ];

    /** utm_source / via values people actually use → source. */
    private const ALIASES = [
        'fb' => 'facebook', 'facebook' => 'facebook', 'ig' => 'instagram', 'insta' => 'instagram', 'instagram' => 'instagram',
        'tt' => 'tiktok', 'tiktok' => 'tiktok', 'twitter' => 'x', 'x' => 'x', 'linkedin' => 'linkedin', 'li' => 'linkedin',
        'whatsapp' => 'whatsapp', 'wa' => 'whatsapp', 'telegram' => 'telegram', 'snapchat' => 'snapchat', 'pinterest' => 'pinterest',
        'youtube' => 'youtube', 'google' => 'google', 'email' => 'email', 'newsletter' => 'email', 'behance' => 'behance',
    ];

    /** Crawlers, uptime checks and the link-preview fetchers that hit a profile whenever its link is shared. */
    private const BOTS = '/bot\b|bot\/|crawl|spider|slurp|facebookexternalhit|facebookcatalog|WhatsApp\/|Discordbot|TelegramBot|'
        .'Twitterbot|LinkedInBot|Slackbot|Embedly|Pinterestbot|SkypeUriPreview|HeadlessChrome|python-requests|curl\/|wget|'
        .'Lighthouse|PageSpeed|preview|monitor|uptime/i';

    /** Every source label an admin can see, in display order (channel => sources). */
    public const LABELS = [
        'fama_feed' => 'Fama feed', 'fama_search' => 'Fama search', 'fama_profile' => 'A Fama profile',
        'fama_project' => 'A Fama project page', 'fama_post' => 'A Fama post', 'fama_notifications' => 'Fama notifications',
        'fama_dashboard' => 'Fama dashboard', 'fama_other' => 'Elsewhere on Fama',
        'direct' => 'Direct link',
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'x' => 'X (Twitter)', 'linkedin' => 'LinkedIn',
        'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'snapchat' => 'Snapchat', 'pinterest' => 'Pinterest',
        'youtube' => 'YouTube', 'behance' => 'Behance', 'dribbble' => 'Dribbble', 'vimeo' => 'Vimeo', 'reddit' => 'Reddit',
        'threads' => 'Threads', 'google' => 'Google', 'bing' => 'Bing', 'yahoo' => 'Yahoo', 'duckduckgo' => 'DuckDuckGo',
        'yandex' => 'Yandex', 'email' => 'Email', 'other' => 'Other websites',
    ];

    /**
     * Classify the current request as a profile visit.
     */
    public static function fromRequest(Request $request): ProfileVisitData
    {
        $ua = (string) $request->userAgent();
        [$channel, $source, $host] = self::classify(
            (string) $request->headers->get('referer', ''),
            (string) ($request->query('via') ?? ''),
            (string) ($request->query('utm_source') ?? ''),
            $ua,
            self::ownHosts($request),
        );

        return new ProfileVisitData(
            channel: $channel,
            source: $source,
            referrerHost: $host,
            country: self::country($request),
            device: self::device($ua),
            visitorHash: hash('sha256', config('app.key').'|'.now()->toDateString().'|'.$request->ip().'|'.$ua),
            isBot: $ua === '' || preg_match(self::BOTS, $ua) === 1,
        );
    }

    /**
     * The pure classification (testable without a request).
     *
     * @param  list<string>  $ownHosts  hosts that are Fama itself
     * @return array{0: string, 1: string, 2: ?string} [channel, source, referrer host]
     */
    public static function classify(string $referer, string $via, string $utm, string $ua, array $ownHosts): array
    {
        if (mb_strtolower($via) === 'search') {
            return ['internal', 'fama_search', null];
        }

        $utm = mb_strtolower(trim($utm));
        if ($utm !== '') {
            if (in_array($utm, ['fama', 'fama.so'], true)) {
                return ['internal', 'fama_other', null];
            }

            return ['external', self::ALIASES[$utm] ?? 'other', null];
        }

        if ($referer !== '') {
            $parts = parse_url($referer);
            $scheme = mb_strtolower($parts['scheme'] ?? '');
            $host = mb_strtolower(preg_replace('/^www\./', '', $parts['host'] ?? ''));

            if ($scheme === 'android-app') {
                return ['external', self::ANDROID_APPS[$host] ?? 'other', $host ?: null];
            }
            if ($host !== '' && in_array($host, $ownHosts, true)) {
                return ['internal', self::internalSource($parts['path'] ?? '/'), null];
            }
            if ($host !== '') {
                return ['external', self::sourceForHost($host), $host];
            }
        }

        foreach (self::IN_APP as $pattern => $source) {
            if (preg_match($pattern, $ua) === 1) {
                return ['external', $source, null];
            }
        }

        return ['direct', 'direct', null];
    }

    /** The Fama page a visitor came from, by its path. */
    private static function internalSource(string $path): string
    {
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if ($segments && in_array($segments[0], ['en', 'ar'], true)) {
            array_shift($segments);
        }
        $first = $segments[0] ?? '';

        return match (true) {
            $first === '' || $first === 'feed' => 'fama_feed',
            $first === 'posts' => 'fama_post',
            $first === 'search' || $first === 'discover' => 'fama_search',
            $first === 'notifications' => 'fama_notifications',
            $first === 'talent' => 'fama_dashboard',
            in_array($first, ['login', 'register', 'privacy-policy', 'forgot-password', 'reset-password', 'auth'], true) => 'fama_other',
            ($segments[1] ?? null) === 'work' => 'fama_project',
            count($segments) === 1 => 'fama_profile',
            default => 'fama_other',
        };
    }

    /** The source for an external referrer host (google.co.uk → google, l.facebook.com → facebook). */
    private static function sourceForHost(string $host): string
    {
        foreach (self::HOSTS as $suffix => $source) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return $source;
            }
        }
        // Country Google/Bing/Yahoo domains: google.com.eg, google.co.uk …
        if (preg_match('/(^|\.)(google|bing|yahoo|yandex)\.[a-z.]+$/', $host, $m)) {
            return $m[2];
        }

        return 'other';
    }

    /**
     * Hosts that are Fama itself: the app URL's host and the host serving this request.
     *
     * @return list<string>
     */
    private static function ownHosts(Request $request): array
    {
        $hosts = [parse_url((string) config('app.url'), PHP_URL_HOST), $request->getHost()];

        return array_values(array_unique(array_filter(array_map(
            fn ($h) => $h ? preg_replace('/^www\./', '', mb_strtolower($h)) : null, $hosts,
        ))));
    }

    /** ISO country from the CDN header; "XX" (unknown) and "T1" (Tor) count as unknown. */
    private static function country(Request $request): ?string
    {
        $code = strtoupper(trim((string) $request->headers->get((string) config('analytics.country_header'), '')));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, ['XX', 'T1'], true) ? $code : null;
    }

    /** mobile · tablet · desktop, from the user agent. */
    private static function device(string $ua): ?string
    {
        if ($ua === '') {
            return null;
        }

        return match (true) {
            preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua) === 1 => 'tablet',
            preg_match('/Mobi|iPhone|iPod|Android|BlackBerry|IEMobile|Opera Mini/i', $ua) === 1 => 'mobile',
            default => 'desktop',
        };
    }
}
