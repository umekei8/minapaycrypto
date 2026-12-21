<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** MasterSeeder runs on every deploy: it must not undo what the operator changed in the admin portal. */
class MasterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_keeps_settings_changed_in_the_admin_portal(): void
    {
        $this->seed(MasterSeeder::class);
        $this->assertSame(10000, (int) Setting::get('cashback_min_payout'));
        Setting::where('key', 'cashback_min_payout')->update(['value' => json_encode(5000)]);
        $this->seed(MasterSeeder::class);   // the next deploy
        $this->assertSame(5000, (int) Setting::get('cashback_min_payout'));
    }
}
