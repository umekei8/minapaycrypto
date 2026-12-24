<?php

namespace Tests\Feature\Ops;

use App\Models\Merchant;
use App\Models\Payment;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoadTestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_refused_outside_staging(): void
    {
        config(['chains.network' => 'mainnet']);
        $this->artisan('mp:load-test', ['action' => 'setup', '--keys-file' => sys_get_temp_dir().'/lt-keys-x'])->assertFailed();
        $this->assertSame(0, Merchant::where('code', 'like', 'LT-%')->count());
    }

    public function test_setup_makes_working_test_keys_and_teardown_removes_everything(): void
    {
        $this->seed(MasterSeeder::class);
        config(['chains.network' => 'testnet']);
        $file = tempnam(sys_get_temp_dir(), 'lt');
        $this->artisan('mp:load-test', ['action' => 'setup', '--merchants' => 2, '--keys-file' => $file])->assertSuccessful();
        $keys = array_values(array_filter(explode("\n", file_get_contents($file))));
        $this->assertCount(2, $keys);
        $this->assertStringStartsWith('sk_test_', $keys[0]);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));

        $this->withToken($keys[0])->postJson('/api/v1/payments', ['amount_jpy' => 1000])->assertCreated();
        $this->assertSame(1, Payment::anyMode()->count());
        $other = Merchant::create(['code' => 'M-0001', 'business_type' => 'corp', 'company' => 'x', 'store_name' => 'x', 'industry' => 'ec',
            'usage' => 'online', 'representative' => 'x', 'email' => 'x@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['JPYC']]);

        $this->artisan('mp:load-test', ['action' => 'teardown'])->assertSuccessful();
        $this->assertSame(0, Merchant::where('code', 'like', 'LT-%')->count());
        $this->assertSame(0, Payment::anyMode()->count());
        $this->assertTrue($other->fresh() !== null);
        unlink($file);
    }
}
