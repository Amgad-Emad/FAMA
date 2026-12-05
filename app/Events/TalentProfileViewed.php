<?php

namespace App\Events;

use App\Data\Analytics\ProfileVisitData;
use App\Models\Talent;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when a public talent profile is viewed. Decoupled so counting (and later
 * brand_signals enrichment) happens off the request's critical path.
 *
 * `$visit` (ADR-AV) is the classified visit — channel, source, country,
 * device — recorded by RecordProfileVisit. Null when there is no request to
 * read it from (the counters still run).
 */
class TalentProfileViewed
{
    use Dispatchable;

    public function __construct(
        public readonly Talent $talent,
        public readonly ?ProfileVisitData $visit = null,
    ) {}
}
