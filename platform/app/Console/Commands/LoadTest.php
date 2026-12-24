<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts for the night-time load test (.github/workflows/load-test.yml), staging only.
 *
 * setup: creates N online-only merchants LT-01… with a test API key each (the API allows 25 requests a
 * second per merchant in test mode, so several are needed) and writes the keys to a file only the
 * server account can read; teardown: removes those merchants with everything they made.
 * Test-mode payments never ask a blockchain, so the test measures the server itself.
 */
class LoadTest extends Command
{
    protected $signature = 'mp:load-test {action : setup|teardown|stats} {--merchants=8} {--keys-file=}';

    protected $description = 'Create or remove the load-test merchants (staging only)';

    private const PREFIX = 'LT-';

    public function handle(): int
    {
        if (app()->environment('production') || config('chains.network') !== 'testnet') {
            $this->error('The load test runs on staging only.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'setup' => $this->setup(),
            'teardown' => $this->teardown(),
            'stats' => $this->stats(),
            default => self::INVALID,
        };
    }

    private function merchants()
    {
        return Merchant::where('code', 'like', self::PREFIX.'%');
    }

    private function setup(): int
    {
        $this->teardown();
        $file = (string) $this->option('keys-file');
        if ($file === '') {
            $this->error('--keys-file is required.');

            return self::INVALID;
        }
        $keys = [];
        $n = max(1, min(20, (int) $this->option('merchants')));
        for ($i = 1; $i <= $n; $i++) {
            $code = self::PREFIX.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $m = Merchant::create(['code' => $code, 'business_type' => 'corp', 'company' => "負荷テスト{$code}", 'store_name' => "負荷テスト{$code}",
                'industry' => 'ec', 'usage' => 'online', 'representative' => '負荷テスト', 'email' => strtolower($code).'@loadtest.invalid',
                'phone' => '03-0000-0000', 'enabled_currencies' => ['JPYC'], 'online_initial_fee_pending' => false]);
            // Test mode never sends to this address; it only has to look like one.
            MerchantWallet::create(['merchant_id' => $m->id, 'currency' => 'JPYC', 'address' => '0x'.str_repeat('0', 39).dechex($i % 16)]);
            [, $plain] = ApiKey::issue($m, null, false);
            $keys[] = $plain;
        }
        $old = umask(0077);
        file_put_contents($file, implode("\n", $keys)."\n");
        umask($old);
        $this->info("{$n} load-test merchants ready.");

        return self::SUCCESS;
    }

    private function teardown(): int
    {
        $ids = $this->merchants()->pluck('id');
        if ($ids->isEmpty()) {
            return self::SUCCESS;
        }
        $count = Payment::anyMode()->whereIn('merchant_id', $ids)->count();
        // Every row that belongs to these merchants or their payments, whatever table it is in.
        $payments = Payment::anyMode()->whereIn('merchant_id', $ids)->select('id');
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($ids, $payments) {
                foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                    if (in_array($table, ['payments', 'merchants'], true)) {
                        continue;
                    }
                    if (Schema::hasColumn($table, 'payment_id')) {
                        DB::table($table)->whereIn('payment_id', $payments)->delete();
                    }
                    if (Schema::hasColumn($table, 'merchant_id')) {
                        DB::table($table)->whereIn('merchant_id', $ids)->delete();
                    }
                }
                DB::table('payments')->whereIn('merchant_id', $ids)->delete();
                DB::table('merchants')->whereIn('id', $ids)->delete();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $this->info("Removed {$ids->count()} load-test merchants and {$count} payments.");

        return self::SUCCESS;
    }

    private function stats(): int
    {
        $ids = $this->merchants()->pluck('id');
        $this->line('payments '.Payment::anyMode()->whereIn('merchant_id', $ids)->count());

        return self::SUCCESS;
    }
}
