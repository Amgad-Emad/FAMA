<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-visit profile analytics (ADR-AV): one row per public-profile visit with
 * WHERE it came from and the visitor's country, for the admin talent stats.
 *
 * Privacy by design: no IP address and no cookie is stored. `visitor_hash`
 * is sha256(app key + date + IP + user agent), so a visitor is recognisable
 * within one day only (unique visitors are counted per day) and the raw IP
 * can't be recovered. Country comes from Cloudflare's CF-IPCountry header.
 *
 * `talent_profile_views` (daily buckets) and `talents.view_count` stay as
 * they are — this table adds the WHERE/WHO, from today on (no backfill).
 */
return new class extends Migration
{
    /**
     * Create the visits table.
     */
    public function up(): void
    {
        Schema::create('talent_profile_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_id')->constrained('talents')->cascadeOnDelete();
            $table->timestamp('visited_at');
            // internal = from a Fama page · direct = opened their link (no referrer) · external = another site/app
            $table->string('channel', 16);
            // fama_feed · fama_search · fama_profile · facebook · instagram · google · whatsapp … · other
            $table->string('source', 40);
            $table->string('referrer_host', 255)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 16)->nullable(); // mobile · tablet · desktop
            $table->char('visitor_hash', 64);

            $table->index(['talent_id', 'visited_at']);
            $table->index(['talent_id', 'channel', 'source']);
            $table->index(['talent_id', 'country']);
            $table->index('visited_at'); // retention prune
        });
    }

    /**
     * Drop the visits table.
     */
    public function down(): void
    {
        Schema::dropIfExists('talent_profile_visits');
    }
};
