<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Payment links made through the API: a public id (plink_…), test-mode links kept apart, free metadata.
        Schema::table('payment_links', function (Blueprint $table) {
            $table->string('public_id', 32)->nullable()->after('id');
            $table->boolean('livemode')->default(true)->after('merchant_id');
            $table->unsignedBigInteger('api_key_id')->nullable()->after('created_by');
            $table->json('metadata')->nullable()->after('message');
        });
        DB::table('payment_links')->whereNull('public_id')->orderBy('id')->pluck('id')
            ->each(fn ($id) => DB::table('payment_links')->where('id', $id)->update(['public_id' => 'plink_'.Str::random(20)]));
        Schema::table('payment_links', function (Blueprint $table) {
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'livemode', 'api_key_id', 'metadata']);
        });
    }
};
