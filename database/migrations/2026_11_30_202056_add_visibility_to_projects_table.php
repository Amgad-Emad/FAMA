<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project visibility (ADR-AT, 2026-11-30): draft (owners only) · link (anyone
 * with the URL, never listed) · public (on the profile). Every existing project
 * was public by construction, so the column defaults to `public`.
 */
return new class extends Migration
{
    /**
     * Add `visibility` + an index for the "public projects of this talent" reads.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('visibility', 10)->default('public')->after('position');
            $table->index(['talent_id', 'visibility']);
        });
    }

    /**
     * Drop the index, then the column.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['talent_id', 'visibility']);
            $table->dropColumn('visibility');
        });
    }
};
