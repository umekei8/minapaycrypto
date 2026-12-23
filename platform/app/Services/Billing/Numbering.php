<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Document numbers (O-0001, BC-0001) from a locked counter row per series, so two orders placed at the same
 * moment (by different agents too) never get the same number. The counter never goes below the highest
 * number already in the table, so documents created another way (demo data, an import) are skipped over.
 */
class Numbering
{
    /**
     * The next number of a series. Runs in (or joins) a transaction: the counter row stays locked until the
     * caller's transaction ends, so the document should be created in the same transaction.
     *
     * @param  callable(): int  $highestUsed  the highest number already in the table
     */
    public static function next(string $series, callable $highestUsed): int
    {
        return DB::transaction(function () use ($series, $highestUsed) {
            DB::table('number_sequences')->insertOrIgnore(['name' => $series, 'value' => 0]);
            $current = (int) DB::table('number_sequences')->where('name', $series)->lockForUpdate()->value('value');
            $next = max($current, (int) $highestUsed()) + 1;
            DB::table('number_sequences')->where('name', $series)->update(['value' => $next]);

            return $next;
        });
    }
}
