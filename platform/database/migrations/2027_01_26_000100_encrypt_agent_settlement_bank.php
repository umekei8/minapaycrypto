<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The agent's bank account copied onto a settlement is stored encrypted, as on merchant cashbacks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->text('bank_enc')->nullable()->after('bank'));
        DB::table('agent_settlements')->whereNotNull('bank')->orderBy('id')->each(function ($row) {
            DB::table('agent_settlements')->where('id', $row->id)->update(['bank_enc' => Crypt::encryptString($row->bank)]);
        });
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->dropColumn('bank'));
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->renameColumn('bank_enc', 'bank'));
    }

    public function down(): void
    {
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->json('bank_plain')->nullable()->after('bank'));
        DB::table('agent_settlements')->whereNotNull('bank')->orderBy('id')->each(function ($row) {
            DB::table('agent_settlements')->where('id', $row->id)->update(['bank_plain' => Crypt::decryptString($row->bank)]);
        });
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->dropColumn('bank'));
        Schema::table('agent_settlements', fn (Blueprint $t) => $t->renameColumn('bank_plain', 'bank'));
    }
};
