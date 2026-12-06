<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users of the three portals, 2-step verification, consents and the audit log.
 * Polymorphic columns use user_type = admin | merchant | agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 16);                        // super, admin, reviewer, accounting, viewer
            $table->string('status', 16)->default('active');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        foreach (['merchant' => 'merchants', 'agent' => 'agents'] as $kind => $owner) {
            Schema::create("{$kind}_users", function (Blueprint $table) use ($kind, $owner) {
                $table->id();
                $table->foreignId("{$kind}_id")->constrained($owner);
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role', 16)->default('owner'); // owner, staff
                $table->string('status', 16)->default('active');
                $table->rememberToken();
                $table->timestamp('last_login_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('two_factor_settings', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 16);
            $table->unsignedBigInteger('user_id');
            $table->string('method', 8)->default('email');     // email (default), totp
            $table->text('totp_secret')->nullable();           // encrypted
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->unsignedBigInteger('totp_last_timestep')->nullable(); // blocks replay of a used code
            $table->json('backup_codes')->nullable();          // hashed
            $table->timestamps();
            $table->unique(['user_type', 'user_id']);
        });

        Schema::create('login_challenges', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 16);
            $table->unsignedBigInteger('user_id');
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['user_type', 'user_id']);
        });

        Schema::create('trusted_browsers', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 16);
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 64)->unique();
            $table->string('user_agent')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 16);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email')->nullable();
            $table->string('method', 16)->nullable();          // email, totp, backup, trusted
            $table->string('result', 16);                      // success, failed, locked
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_type', 'user_id']);
        });

        Schema::create('term_consents', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 32);                // merchant_application, agent_application, terminal_order, ...
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('terms_version_id')->constrained();
            $table->string('method', 8);                       // web, proxy
            $table->string('evidence_path')->nullable();       // proxy registration: consent document
            $table->string('ip', 45)->nullable();
            $table->timestamp('agreed_at');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 16)->nullable();      // admin, merchant, agent, system, api
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 64);
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_type', 'actor_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'term_consents', 'login_histories', 'trusted_browsers', 'login_challenges', 'two_factor_settings', 'agent_users', 'merchant_users', 'admin_users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
