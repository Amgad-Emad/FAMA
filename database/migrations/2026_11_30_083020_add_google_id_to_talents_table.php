<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Sign-In for talents: `google_id` holds Google's stable account id
 * (the `sub` claim), unique so one Google account maps to one talent. The
 * password becomes nullable because a talent created through Google has none
 * until they set one through "Forgot password".
 */
return new class extends Migration
{
    /**
     * Add the nullable unique google_id and make password nullable.
     */
    public function up(): void
    {
        Schema::table('talents', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->string('password')->nullable()->change();
        });
    }

    /**
     * Drop google_id. The password column stays nullable on purpose: Google-only
     * talents have no password, so restoring NOT NULL would fail on their rows.
     */
    public function down(): void
    {
        Schema::table('talents', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
        });
    }
};
