<?php

namespace App\Queries;

use App\Models\Talent;
use App\Support\TalentLookupTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The nav "find a talent" search (ADR-AU) — THE one place that decides who a
 * search can find and in what order.
 *
 * Only PUBLIC profiles (is_published = Live) are ever returned: a Draft,
 * Private or Suspended profile, or a deleted account, can't be found — the
 * same rule as the public profile page. Matching:
 *
 *  - a Fama link / @handle  → that exact username first (falls back to words)
 *  - a social link          → the talent who listed that handle on that platform
 *  - words                  → EVERY word must match one of: username, display
 *                             name, social handle, skill, speciality, city or
 *                             country, headline (EN or AR)
 *
 * Ranking is one SQL score (exact username ≫ username/name prefix ≫ social
 * handle ≫ name/username contains ≫ skill/speciality ≫ place ≫ headline), then
 * verified, then most viewed. Results are eager-loaded (skills, specialities,
 * social handles, media) — a fixed query count whatever the result size.
 */
class TalentLookup
{
    /** Results returned. */
    public const LIMIT = 8;

    /**
     * Find talents for a parsed term.
     *
     * @return Collection<int, array{talent: Talent, matched: array{key: string, value: string}|null}>
     */
    public function search(TalentLookupTerm $term, int $limit = self::LIMIT): Collection
    {
        if ($term->isEmpty()) {
            return collect();
        }

        $talents = $term->isExact() ? $this->exact($term, $limit) : collect();

        // A link or @handle that names nobody public still deserves a best effort on its words.
        if ($talents->isEmpty() && $term->tokens !== []) {
            $talents = $this->byWords($term->tokens, $limit);
        }

        return $talents->map(fn (Talent $talent) => [
            'talent' => $talent,
            'matched' => $this->reason($talent, $term),
        ])->values();
    }

    /**
     * The account a link or @handle points at: the Fama username and/or the
     * social handle (on its platform when the link named one).
     *
     * @return Collection<int, Talent>
     */
    private function exact(TalentLookupTerm $term, int $limit): Collection
    {
        return $this->base()
            ->where(function (Builder $q) use ($term) {
                if ($term->username !== null) {
                    $q->orWhere('talents.slug', $term->username);
                }
                if ($term->socialHandle !== null) {
                    $q->orWhereHas('socialHandles', fn (Builder $h) => $h
                        ->where('handle', $term->socialHandle)
                        ->when($term->socialPlatform, fn (Builder $p, string $platform) => $p->where('platform', $platform)));
                }
            })
            ->orderByRaw('talents.slug = ? desc', [(string) $term->username])
            ->orderByDesc('talents.is_verified')
            ->orderByDesc('talents.view_count')
            ->limit($limit)
            ->get();
    }

    /**
     * Every word must match at least one field; the score adds up what matched.
     *
     * @param  list<string>  $tokens
     * @return Collection<int, Talent>
     */
    private function byWords(array $tokens, int $limit): Collection
    {
        $query = $this->base();
        $scoreSql = [];
        $scoreBindings = [];

        foreach ($tokens as $token) {
            $conditions = $this->conditions($token);

            $query->where(function (Builder $q) use ($conditions) {
                foreach ($conditions as [$sql, $bindings]) {
                    $q->orWhereRaw($sql, $bindings);
                }
            });

            foreach ($conditions as [$sql, $bindings, $weight]) {
                $scoreSql[] = "(CASE WHEN {$sql} THEN {$weight} ELSE 0 END)";
                array_push($scoreBindings, ...$bindings);
            }
        }

        // Several words that read as the start of the display name ("layla has…") rank first.
        if (count($tokens) > 1) {
            $scoreSql[] = '(CASE WHEN talents.display_name LIKE ? THEN 60 ELSE 0 END)';
            $scoreBindings[] = $this->escape(implode(' ', $tokens)).'%';
        }

        return $query
            ->orderByRaw('('.implode(' + ', $scoreSql).') desc', $scoreBindings)
            ->orderByDesc('talents.is_verified')
            ->orderByDesc('talents.view_count')
            ->orderBy('talents.id')
            ->limit($limit)
            ->get();
    }

    /**
     * The fields one word can match, as [sql, bindings, weight]. Translatable
     * JSON (skill/speciality names, headline) is read per locale and lower-cased,
     * because JSON_UNQUOTE yields a case-sensitive binary string.
     *
     * @return list<array{0: string, 1: list<string>, 2: int}>
     */
    private function conditions(string $token): array
    {
        $like = $this->escape($token);
        $prefix = $like.'%';
        $contains = '%'.$like.'%';
        $json = fn (string $col, string $locale) => "LOWER(JSON_UNQUOTE(JSON_EXTRACT({$col}, '$.{$locale}')))";

        // Usernames join words with "-", names with spaces, handles with "." or "_" —
        // "dr.webster", "dr webster" and "dr-webster" should all find Dr. Webster.
        $asSlug = '%'.$this->escape(preg_replace('/[\s._-]+/u', '-', $token)).'%';
        $asName = '%'.$this->escape(preg_replace('/[\s._-]+/u', ' ', $token)).'%';

        return [
            ['talents.slug = ?', [$token], 100],
            ['talents.slug LIKE ?', [$prefix], 60],
            ['(talents.display_name LIKE ? OR talents.display_name LIKE ?)', [$prefix, '% '.$prefix], 55],
            ['EXISTS (SELECT 1 FROM talent_social_handles h WHERE h.talent_id = talents.id AND h.handle LIKE ?)', [$prefix], 40],
            ['talents.slug LIKE ?', [$contains], 25],
            ['talents.display_name LIKE ?', [$contains], 25],
            ['(talents.slug LIKE ? OR talents.display_name LIKE ?)', [$asSlug, $asName], 20],
            ['EXISTS (SELECT 1 FROM talent_talent_type tt JOIN talent_types ty ON ty.id = tt.talent_type_id
                WHERE tt.talent_id = talents.id AND ('.$json('ty.name', 'en').' LIKE ? OR '.$json('ty.name', 'ar').' LIKE ? OR ty.slug LIKE ?))',
                [$contains, $contains, $prefix], 30],
            ['EXISTS (SELECT 1 FROM speciality_talent st JOIN specialities sp ON sp.id = st.speciality_id
                WHERE st.talent_id = talents.id AND ('.$json('sp.name', 'en').' LIKE ? OR '.$json('sp.name', 'ar').' LIKE ?))',
                [$contains, $contains], 25],
            ['(talents.base_city LIKE ? OR talents.base_country LIKE ?)', [$prefix, $prefix], 20],
            ['('.$json('talents.headline', 'en').' LIKE ? OR '.$json('talents.headline', 'ar').' LIKE ?)', [$contains, $contains], 10],
        ];
    }

    /**
     * Public profiles only, with everything a result row and its "matched by"
     * line need (one query per relation).
     */
    private function base(): Builder
    {
        return Talent::query()
            ->select('talents.*')
            ->where('talents.is_published', true)
            ->with([
                'talentTypes' => fn ($q) => $q->orderByDesc('talent_talent_type.is_primary')->orderBy('talent_talent_type.position'),
                'specialities',
                'socialHandles',
                'media',
            ]);
    }

    /**
     * Why this talent came up, for the result row — the strongest field that
     * matched (username/name need no explanation; they are on the row already).
     *
     * @return array{key: string, value: string}|null
     */
    private function reason(Talent $talent, TalentLookupTerm $term): ?array
    {
        $tokens = $term->tokens;
        $norm = fn (string $v) => preg_replace('/[\s._-]+/u', ' ', mb_strtolower($v));
        $has = fn (?string $haystack) => $haystack !== null && $tokens !== []
            && collect($tokens)->contains(fn (string $t) => str_contains(mb_strtolower($haystack), $t) || str_contains($norm($haystack), $norm($t)));

        // A pasted social link: say which account matched, even when the username is the same.
        if ($term->socialPlatform !== null) {
            $handle = $talent->socialHandles->first(fn ($h) => mb_strtolower($h->handle) === mb_strtolower((string) $term->socialHandle));
            if ($handle) {
                return ['key' => 'social', 'value' => ucfirst($handle->platform).' @'.$handle->handle];
            }
        }
        if ($term->username !== null && mb_strtolower((string) $talent->slug) === mb_strtolower($term->username)) {
            return ['key' => 'link', 'value' => '@'.$talent->slug];
        }
        if ($has($talent->slug) || $has($talent->display_name)) {
            return null;
        }

        $handle = $talent->socialHandles->first(fn ($h) => $term->socialHandle !== null
            ? mb_strtolower($h->handle) === mb_strtolower($term->socialHandle)
            : $has($h->handle));
        if ($handle) {
            return ['key' => 'social', 'value' => ucfirst($handle->platform).' @'.$handle->handle];
        }

        $skill = $talent->talentTypes->first(fn ($t) => $has($t->getTranslation('name', 'en')) || $has($t->getTranslation('name', 'ar', false)) || $has($t->slug));
        if ($skill) {
            return ['key' => 'skill', 'value' => $skill->name];
        }

        $speciality = $talent->specialities->first(fn ($s) => $has($s->getTranslation('name', 'en')) || $has($s->getTranslation('name', 'ar', false)));
        if ($speciality) {
            return ['key' => 'speciality', 'value' => $speciality->name];
        }

        if ($has($talent->base_city) || $has($talent->base_country)) {
            return ['key' => 'place', 'value' => collect([$talent->base_city, $talent->base_country])->filter()->implode(', ')];
        }

        return $has($talent->getTranslation('headline', 'en', false)) || $has($talent->getTranslation('headline', 'ar', false))
            ? ['key' => 'headline', 'value' => (string) $talent->headline]
            : null;
    }

    /** Escape LIKE wildcards in user input. */
    private function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }
}
