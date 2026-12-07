<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * On the production server (explicit_defaults_for_timestamp off) the first NOT NULL
 * TIMESTAMP of a table silently gets DEFAULT/ON UPDATE CURRENT_TIMESTAMP, so updating a
 * login challenge (a wrong attempt) reset its expiry to "now". DATETIME has no such rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_challenges', fn (Blueprint $t) => $t->dateTime('expires_at')->change());
        Schema::table('trusted_browsers', fn (Blueprint $t) => $t->dateTime('expires_at')->change());
        Schema::table('term_consents', fn (Blueprint $t) => $t->dateTime('agreed_at')->change());
    }

    public function down(): void
    {
        // Not reversible on purpose: going back would bring the bug back.
    }
};
