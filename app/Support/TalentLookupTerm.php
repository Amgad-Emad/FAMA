<?php

namespace App\Support;

/**
 * What the nav search box was given, parsed (ADR-AU). One input, four shapes:
 *
 *  - a Fama link       fama.so/layla, https://fama.test/ar/layla/work/12   → username `layla`
 *  - a social link     instagram.com/layla, tiktok.com/@layla              → that platform handle
 *  - a handle          @layla                                              → username OR social handle
 *  - plain words       "layla photographer cairo"                          → tokens, each must match
 *
 * A link to a PROJECT (/{slug}/work/{id}) resolves to its owner, so pasting any
 * Fama URL finds the person behind it. Pure value object — no queries.
 */
final class TalentLookupTerm
{
    /** Hosts whose links name a social handle, not a Fama profile — platform => host suffixes. */
    public const SOCIAL_HOSTS = [
        'instagram' => ['instagram.com', 'instagr.am'],
        'tiktok' => ['tiktok.com'],
        'behance' => ['behance.net'],
        'linkedin' => ['linkedin.com'],
        'x' => ['x.com', 'twitter.com'],
        'youtube' => ['youtube.com'],
        'vimeo' => ['vimeo.com'],
        'facebook' => ['facebook.com', 'fb.com'],
        'pinterest' => ['pinterest.com'],
        'dribbble' => ['dribbble.com'],
        'snapchat' => ['snapchat.com'],
    ];

    /** Path segments a social URL puts before the handle (linkedin.com/in/x, youtube.com/c/x). */
    private const SOCIAL_PREFIXES = ['in', 'c', 'channel', 'user', 'add', 'company'];

    /** At most this many words take part (each adds conditions to the query). */
    public const MAX_TOKENS = 4;

    /**
     * @param  list<string>  $tokens  lower-cased words, each of which must match something
     */
    private function __construct(
        public readonly string $raw,
        public readonly ?string $username,
        public readonly ?string $socialHandle,
        public readonly ?string $socialPlatform,
        public readonly array $tokens,
    ) {}

    /**
     * Parse whatever was typed or pasted.
     */
    public static function parse(string $input): self
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $input) ?? '');

        // Only a real link counts: a scheme, a path or a social host — "dr.webster" is a word.
        if (preg_match('#^(https?://)?(?:www\.)?([a-z0-9.-]+\.[a-z]{2,}|localhost)(?::\d+)?(/[^\s]*)?$#i', $raw, $m)
            && ($m[1] !== '' || ($m[3] ?? '') !== '' || self::platformFor(mb_strtolower($m[2])))) {
            $host = mb_strtolower($m[2]);
            $path = strtok($m[3] ?? '', '?#') ?: '';
            $segments = array_values(array_filter(explode('/', $path), 'strlen'));

            if ($platform = self::platformFor($host)) {
                $handle = self::socialHandleFrom($segments);

                return new self($raw, null, $handle, $platform, $handle ? [mb_strtolower($handle)] : []);
            }

            // Any other host is read as a Fama link: skip the locale, the first segment is the username.
            if ($segments && in_array(mb_strtolower($segments[0]), ['en', 'ar'], true)) {
                array_shift($segments);
            }
            $slug = isset($segments[0]) ? self::cleanHandle($segments[0]) : null;

            return new self($raw, $slug, null, null, $slug ? [mb_strtolower($slug)] : []);
        }

        // @handle — a username on Fama or a handle on a social platform.
        if (preg_match('/^@([\p{L}\p{N}._-]+)$/u', $raw, $m)) {
            $handle = self::cleanHandle($m[1]);

            return new self($raw, $handle, $handle, null, $handle ? [mb_strtolower($handle)] : []);
        }

        $tokens = array_values(array_unique(array_filter(
            explode(' ', mb_strtolower(trim(str_replace(['@', ','], ' ', $raw)))),
            // A word needs a letter or digit: "%", "_" or "-" alone would match everyone.
            fn (string $t) => preg_match('/[\p{L}\p{N}]/u', $t) === 1,
        )));

        return new self($raw, null, null, null, array_slice($tokens, 0, self::MAX_TOKENS));
    }

    /** True when there is nothing to search for. */
    public function isEmpty(): bool
    {
        return $this->tokens === [] && $this->username === null && $this->socialHandle === null;
    }

    /** True when the input pointed at one exact account (a link or an @handle). */
    public function isExact(): bool
    {
        return $this->username !== null || $this->socialHandle !== null;
    }

    /** The social platform a host belongs to, or null. */
    private static function platformFor(string $host): ?string
    {
        foreach (self::SOCIAL_HOSTS as $platform => $suffixes) {
            foreach ($suffixes as $suffix) {
                if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                    return $platform;
                }
            }
        }

        return null;
    }

    /**
     * The handle in a social URL path: the first segment, skipping a known
     * prefix (linkedin.com/in/…) and a leading "@" (tiktok.com/@…).
     *
     * @param  list<string>  $segments
     */
    private static function socialHandleFrom(array $segments): ?string
    {
        if ($segments && in_array(mb_strtolower($segments[0]), self::SOCIAL_PREFIXES, true)) {
            array_shift($segments);
        }

        return isset($segments[0]) ? self::cleanHandle(ltrim($segments[0], '@')) : null;
    }

    /** A handle reduced to the characters usernames and social handles use. */
    private static function cleanHandle(string $value): ?string
    {
        $clean = preg_replace('/[^\p{L}\p{N}._-]/u', '', urldecode($value)) ?? '';

        return $clean === '' ? null : mb_substr($clean, 0, 100);
    }
}
