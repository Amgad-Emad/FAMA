<?php

namespace App\Http\Resources;

use App\Models\Talent;
use Illuminate\Http\Request;

/**
 * One row of the nav talent search (ADR-AU): who they are, where to go, and —
 * when it isn't obvious from the name — what the search matched.
 *
 * Wraps the array {talent, matched} produced by App\Queries\TalentLookup. The
 * talent arrives with talentTypes (primary first) + media eager-loaded.
 */
class TalentLookupResource extends BaseResource
{
    /** Label per "matched by" key (the value is shown after it). */
    private const MATCH_LABELS = [
        'link' => 'Profile link',
        'social' => 'Social',
        'skill' => 'Skill',
        'speciality' => 'Speciality',
        'place' => 'Based in',
        'headline' => 'Headline',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Talent $talent */
        $talent = $this->resource['talent'];
        $matched = $this->resource['matched'];
        $skill = $talent->talentTypes->first();

        return [
            'id' => $talent->id,
            'username' => $talent->slug,
            'display_name' => $talent->display_name ?: $talent->slug,
            'avatar_url' => $talent->avatar_url,
            'skill' => $skill?->name,
            'place' => collect([$talent->base_city, $talent->base_country])->filter()->implode(', ') ?: null,
            'is_verified' => (bool) $talent->is_verified,
            // ADR-AV: tagged so the visit counts as "Fama search" (search.js strips it from the address bar).
            'url' => url($talent->slug).'?via=search',
            'matched' => $matched ? [
                'key' => $matched['key'],
                'label' => __(self::MATCH_LABELS[$matched['key']] ?? 'Match'),
                'value' => $matched['value'],
            ] : null,
        ];
    }
}
