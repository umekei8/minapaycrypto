<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision (2026-12-23): merchants already on the online-only plan before the online fees were
 * introduced also pay the monthly fee, from January 2027. No initial fee and no live block for them.
 * Only merchants without a fee month yet are touched, so a month an operator already set is kept.
 */
return new class extends Migration
{
    public const FROM = '2027-01-01';

    public function up(): void
    {
        $ids = DB::table('merchants')->where('usage', 'online')->whereNull('online_fees_from')->pluck('id');
        foreach ($ids as $id) {
            DB::table('merchants')->where('id', $id)->update(['online_fees_from' => self::FROM, 'online_fees_until' => null]);
            DB::table('audit_logs')->insert([
                'actor_type' => 'system', 'action' => 'merchant.online_fees_updated',
                'subject_type' => 'Merchant', 'subject_id' => $id,
                'before' => json_encode(['online_fees_from' => null]),
                'after' => json_encode(['online_fees_from' => self::FROM]),
                'reason' => '既存のオンラインのみの加盟店にも2027年1月分から月額費用を適用（運営判断 2026-12-23）',
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('audit_logs')->where('action', 'merchant.online_fees_updated')->where('actor_type', 'system')
            ->where('after', json_encode(['online_fees_from' => self::FROM]))->pluck('subject_id');
        DB::table('merchants')->whereIn('id', $ids)->where('online_fees_from', self::FROM)->update(['online_fees_from' => null]);
    }
};
