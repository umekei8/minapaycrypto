<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One-time id carried by each application form, so a double tap makes one application. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['merchant_applications', 'agent_applications'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('submission_id', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['merchant_applications', 'agent_applications'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique($table.'_submission_id_unique');
                $t->dropColumn('submission_id');
            });
        }
    }
};
