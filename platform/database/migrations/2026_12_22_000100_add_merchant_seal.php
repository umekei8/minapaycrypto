<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Seal (店印) image printed on the merchant's invoices; a file on the private disk.
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('seal_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn('seal_path');
        });
    }
};
