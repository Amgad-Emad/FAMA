<?php

namespace App\Listeners;

use App\Events\TalentProfileViewed;
use App\Models\TalentProfileVisit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Stores one classified visit per public-profile view (ADR-AV) for the admin
 * talent statistics. Bots and link-preview fetchers are skipped. A failure is
 * logged to the `analytics` channel and swallowed — analytics must never
 * break a public profile page. Owners and staff never reach here (the
 * controller doesn't dispatch the event for them).
 */
class RecordProfileVisit
{
    public function handle(TalentProfileViewed $event): void
    {
        $visit = $event->visit;

        if ($visit === null || $visit->isBot || ! config('analytics.enabled')) {
            return;
        }

        try {
            TalentProfileVisit::create([
                'talent_id' => $event->talent->getKey(),
                'visited_at' => now(),
                'channel' => $visit->channel,
                'source' => $visit->source,
                'referrer_host' => $visit->referrerHost !== null ? mb_substr($visit->referrerHost, 0, 255) : null,
                'country' => $visit->country,
                'device' => $visit->device,
                'visitor_hash' => $visit->visitorHash,
            ]);
        } catch (Throwable $e) {
            Log::channel('analytics')->error('profile visit not recorded', [
                'talent_id' => $event->talent->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
