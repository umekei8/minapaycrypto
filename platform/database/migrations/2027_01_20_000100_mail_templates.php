<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Operator's wording for a system mail; a null part keeps the built-in text. */
    public function up(): void
    {
        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('mail', 64);
            $table->string('variant', 32);
            $table->string('locale', 5)->default('ja');
            $table->string('subject')->nullable();
            $table->text('intro')->nullable();
            $table->text('outro')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['mail', 'variant', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_templates');
    }
};
