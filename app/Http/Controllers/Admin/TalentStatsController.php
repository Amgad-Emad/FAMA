<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TalentStatsRequest;
use App\Models\Talent;
use App\Services\TalentVisitStatsService;
use Illuminate\Http\JsonResponse;

/**
 * Profile-visit statistics (ADR-AV): per talent for the moderation drawer, and
 * overall (or one picked talent) for the admin dashboard. Thin: the
 * numbers come from TalentVisitStatsService.
 */
class TalentStatsController extends Controller
{
    /**
     * Profile-visit statistics for one talent and range.
     */
    public function __invoke(TalentStatsRequest $request, Talent $talent, TalentVisitStatsService $stats): JsonResponse
    {
        return response()->success($stats->forTalent($talent, $request->range()));
    }

    /**
     * GET /admin/dashboard/visits?range=&talent= — the dashboard's Profile visits
     * section: every talent together, or one talent when `talent` is given
     * (deleted talents included, like the drawer; unknown id → 404).
     */
    public function platform(TalentStatsRequest $request, TalentVisitStatsService $stats): JsonResponse
    {
        $id = $request->validated('talent');
        if ($id === null) {
            return response()->success($stats->platform($request->range()));
        }

        $talent = Talent::withTrashed()->with('media')->findOrFail($id);

        return response()->success([
            ...$stats->forTalent($talent, $request->range()),
            'talent' => ['id' => $talent->id, 'display_name' => $talent->display_name, 'slug' => $talent->slug, 'avatar_url' => $talent->avatar_url ?: null],
        ]);
    }
}
