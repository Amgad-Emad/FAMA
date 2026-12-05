<?php

namespace App\Console\Commands;

use App\Models\TalentProfileVisit;
use Illuminate\Console\Command;

/**
 * Deletes profile-visit rows older than `analytics.retention_days` (ADR-AV) so
 * the raw visit log doesn't grow for ever. Scheduled daily (routes/console.php).
 * Chunked by id so a large backlog never locks the table for long.
 */
class PruneProfileVisits extends Command
{
    protected $signature = 'analytics:prune-visits';

    protected $description = 'Delete profile visits older than the analytics retention window';

    /**
     * Run the prune.
     */
    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('analytics.retention_days')));
        $deleted = 0;

        do {
            $batch = TalentProfileVisit::query()->where('visited_at', '<', $cutoff)->limit(5000)->delete();
            $deleted += $batch;
        } while ($batch > 0);

        $this->info("Deleted {$deleted} profile visit(s) older than {$cutoff->toDateString()}.");

        return self::SUCCESS;
    }
}
