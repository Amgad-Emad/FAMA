<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The Privacy Policy's "Last updated" date — one home, read by the page
 * (legal/privacy) and by the sitemap's <lastmod>. Move it whenever either
 * locale's text (legal/privacy/{en,ar}) changes.
 */
final class PrivacyPolicy
{
    /** The date the policy text last changed (Y-m-d). */
    public const UPDATED = '2026-12-06';

    /**
     * The "Last updated" date as a Carbon instance.
     */
    public static function updatedAt(): Carbon
    {
        return Carbon::parse(self::UPDATED)->startOfDay();
    }
}
