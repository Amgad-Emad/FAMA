<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One public-profile visit (ADR-AV): where it came from (channel + source),
 * the visitor's country and device, and a one-day visitor fingerprint (no IP,
 * no cookie). Written only by RecordProfileVisit; read by
 * TalentVisitStatsService; pruned by `analytics:prune-visits`.
 */
class TalentProfileVisit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'talent_id', 'visited_at', 'channel', 'source', 'referrer_host', 'country', 'device', 'visitor_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['visited_at' => 'datetime'];
    }

    /**
     * The talent whose profile was visited.
     */
    public function talent(): BelongsTo
    {
        return $this->belongsTo(Talent::class);
    }
}
