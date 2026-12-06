<?php

namespace App\Support;

/**
 * Usernames (talents.slug) no talent may hold, because the profile URL
 * fama.so/{username} would collide with a route, a robots.txt folder rule, a
 * locale prefix or a public directory (config/usernames.php). THE home of the
 * rule: UpdateCoreProfileRequest refuses them; Talent's auto-slug hook never
 * generates one.
 */
final class ReservedUsernames
{
    /**
     * Every reserved username, lower-case.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values(array_unique(array_map('strtolower', (array) config('usernames.reserved', []))));
    }

    /**
     * Whether $slug is reserved. Case-insensitive: slugs are looked up on a
     * case-insensitive collation, so `Admin` would collide with `admin`.
     */
    public static function isReserved(?string $slug): bool
    {
        return $slug !== null && in_array(strtolower(trim($slug)), self::all(), true);
    }
}
