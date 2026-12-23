<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 代理店精算 bookkeeping:
 *  - terminal_shipments.agent_settlement_id / agent_join_fees.agent_settlement_id: the settlement that paid the
 *    terminal reward / the referrer's referral reward, so a row dated into a month that is already confirmed is
 *    carried into the next open month instead of being lost, and is never counted twice;
 *  - agents.activated_at: when the agent started (the monthly fee runs from that month on);
 *  - agent_rank_histories: the agent's rank over time (rewards use the rank in force on each event's date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terminal_shipments', function (Blueprint $table) {
            $table->foreignId('agent_settlement_id')->nullable()->after('agent_id')->constrained('agent_settlements')->nullOnDelete();
        });
        Schema::table('agent_join_fees', function (Blueprint $table) {
            // The referrer's settlement that included the referral reward (not the paying agent's).
            $table->foreignId('agent_settlement_id')->nullable()->after('referrer_agent_id')->constrained('agent_settlements')->nullOnDelete();
        });
        Schema::table('agents', function (Blueprint $table) {
            $table->dateTime('activated_at')->nullable()->after('status');
        });
        Schema::create('agent_rank_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_rank_id')->constrained();
            $table->dateTime('from');
            $table->timestamps();
            $table->index(['agent_id', 'from']);
        });

        // Settlements confirmed so far: stamp what they included (their stored details), so nothing is paid again.
        foreach (DB::table('agent_settlements')->get(['id', 'agent_id', 'details']) as $s) {
            $details = json_decode((string) $s->details, true) ?: [];
            $shipments = array_column($details['terminal'] ?? [], 'shipment');
            if ($shipments) {
                DB::table('terminal_shipments')->whereIn('number', $shipments)->where('agent_id', $s->agent_id)->whereNull('agent_settlement_id')
                    ->update(['agent_settlement_id' => $s->id]);
            }
            $fees = array_column($details['referral'] ?? [], 'join_fee');
            if ($fees) {
                DB::table('agent_join_fees')->whereIn('number', $fees)->where('referrer_agent_id', $s->agent_id)->whereNull('agent_settlement_id')
                    ->update(['agent_settlement_id' => $s->id]);
            }
        }

        // Started agents: when they were activated after waiting for the join fee (audit log), else when registered.
        $activated = DB::table('audit_logs')->where('action', 'agent.activated')->where('subject_type', 'Agent')
            ->groupBy('subject_id')->selectRaw('subject_id, min(created_at) as at')->pluck('at', 'subject_id');
        foreach (DB::table('agents')->where('status', '!=', 'awaiting_fee')->get(['id', 'created_at']) as $a) {
            DB::table('agents')->where('id', $a->id)->update(['activated_at' => $activated[$a->id] ?? $a->created_at]);
        }
        foreach (DB::table('agents')->get(['id', 'agent_rank_id', 'created_at']) as $a) {
            DB::table('agent_rank_histories')->insert(['agent_id' => $a->id, 'agent_rank_id' => $a->agent_rank_id, 'from' => $a->created_at,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_rank_histories');
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('activated_at');
        });
        foreach (['agent_join_fees', 'terminal_shipments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('agent_settlement_id');
            });
        }
    }
};
