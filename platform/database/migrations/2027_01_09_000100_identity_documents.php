<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which photo ID was sent (license, passport, mynumber); null for other documents.
        Schema::table('application_documents', function (Blueprint $table) {
            $table->string('id_type', 16)->nullable()->after('kind');
        });

        // Documents of merchants / agents registered by an admin (proxy registration) or added later.
        Schema::create('registration_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->nullable()->constrained();
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->string('kind', 24);                       // identity, identity_back, registration
            $table->string('id_type', 16)->nullable();
            $table->string('path');                           // private disk
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->unsignedBigInteger('uploaded_by')->nullable(); // admins.id
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_documents');
        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropColumn('id_type');
        });
    }
};
