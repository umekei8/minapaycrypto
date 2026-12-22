<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Inquiries sent from the contact forms of the corporate site (www). Kept so none is lost when a mail fails. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);                  // merchant | agent | other
            $table->string('company', 191)->nullable();
            $table->string('name', 100);
            $table->string('email', 254);
            $table->string('phone', 30)->nullable();
            $table->text('message');
            $table->string('locale', 8)->default('ja');
            $table->string('page', 191)->nullable();     // the site page the form was on
            $table->string('ip', 45)->nullable();
            $table->timestamp('mailed_at')->nullable();  // when the mail server accepted the notice to support
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
