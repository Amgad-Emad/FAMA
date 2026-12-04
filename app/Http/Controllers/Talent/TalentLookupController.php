<?php

namespace App\Http\Controllers\Talent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Talent\TalentLookupRequest;
use App\Http\Resources\TalentLookupResource;
use App\Queries\TalentLookup;
use App\Support\TalentLookupTerm;
use Illuminate\Http\JsonResponse;

/**
 * GET /search/talents?q= — the nav "find a talent" search (ADR-AU). Thin: the
 * parsing lives in TalentLookupTerm, who can be found and the order in
 * App\Queries\TalentLookup.
 */
class TalentLookupController extends Controller
{
    /**
     * Search public talent profiles by name, username, link, social handle,
     * skill, speciality or place.
     */
    public function __invoke(TalentLookupRequest $request, TalentLookup $lookup): JsonResponse
    {
        $term = TalentLookupTerm::parse($request->term());

        return response()->success([
            'query' => $term->raw,
            'results' => TalentLookupResource::collection($lookup->search($term))->resolve($request),
        ]);
    }
}
