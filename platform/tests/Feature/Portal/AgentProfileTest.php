<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentChangeRequestMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentChangeRequest;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentProfileTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => '株式会社リンク',
            'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333', 'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
        $this->owner = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'agent@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
    }

    private function form(array $over = []): array
    {
        return array_merge(['company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1'], $over);
    }

    public function test_owner_requests_a_change_with_a_new_account_and_an_operator_approves_it(): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->actingAs($this->owner, 'agent')->get('/agent/profile')->assertOk()->assertSee('変更を申請')->assertSee('未登録');
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form())->assertSessionHasErrors('change');   // nothing changed
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['invoice_registration_number' => 'T12']))->assertSessionHasErrors('invoice_registration_number');

        $bank = ['change_bank' => '1', 'bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店', 'branch_code' => '001',
            'bank_type' => 'ordinary', 'bank_number' => '7654321', 'bank_holder' => 'カ）リンク'];
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form($bank))->assertSessionHasErrors('document');
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form($bank + ['address' => '東京都港区2-2', 'invoice_registration_number' => 'ｔ1234567890123',
            'document' => UploadedFile::fake()->create('passbook.pdf', 100, 'application/pdf')]))->assertRedirect('/agent/profile');
        $c = AgentChangeRequest::firstOrFail();
        $this->assertSame(['address', 'invoice_registration_number', 'bank_account'], array_keys($c->fields));
        $this->assertSame([null, 'T1234567890123'], $c->fields['invoice_registration_number']);
        $this->assertStringNotContainsString('7654321', (string) DB::table('agent_change_requests')->value('bank_account'));
        $this->assertStringNotContainsString('7654321', json_encode($c->fields));
        $this->actingAs($this->owner, 'agent')->get('/agent/profile')->assertSee('運営が確認中です');
        $this->actingAs($this->owner, 'agent')->get('/agent/profile/change')->assertRedirect('/agent/profile');   // one at a time

        $admin = AdminUser::create(['name' => 'r', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($admin, 'admin')->get('/admin/agent-changes')->assertOk()->assertSee('A-001')->assertSee('報酬の振込口座');
        $this->actingAs($admin, 'admin')->get('/admin/agent-reviews')->assertOk()->assertSee('変更申請');
        $this->actingAs($admin, 'admin')->get("/admin/agent-changes/{$c->id}")->assertOk()->assertSee('みなと銀行 本店 普通 7654321')->assertSee('passbook.pdf');
        $this->actingAs($admin, 'admin')->post("/admin/agent-changes/{$c->id}/approve")->assertRedirect();
        $a = $this->agent->fresh();
        $this->assertSame(['東京都港区2-2', 'T1234567890123', '7654321'], [$a->address, $a->invoice_registration_number, $a->bank_account['number']]);
        $log = AuditLog::where('action', 'agent.change_approved')->firstOrFail();
        $this->assertStringNotContainsString('7654321', json_encode([$log->before, $log->after]));
        Mail::assertSent(AgentChangeRequestMail::class, fn ($m) => $m->hasTo('agent@example.com') && ! str_contains($m->render(), '7654321'));
        $this->actingAs($admin, 'admin')->post("/admin/agent-changes/{$c->id}/approve")->assertStatus(409);
    }

    public function test_reject_needs_a_comment_cancel_and_staff_cannot_request(): void
    {
        Mail::fake();
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']))->assertRedirect('/agent/profile');
        $c = AgentChangeRequest::firstOrFail();
        $admin = AdminUser::create(['name' => 'r', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->post("/admin/agent-changes/{$c->id}/reject")->assertSessionHasErrors('comment');
        $this->actingAs($admin, 'admin')->post("/admin/agent-changes/{$c->id}/reject", ['comment' => '番号を確認できません'])->assertRedirect();
        $this->assertSame(['rejected', '03-2222-3333'], [$c->fresh()->status, $this->agent->fresh()->phone]);
        $this->actingAs($this->owner, 'agent')->get('/agent/profile')->assertSee('番号を確認できません');

        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']));
        $c2 = AgentChangeRequest::where('status', 'pending')->firstOrFail();
        $this->actingAs($this->owner, 'agent')->post("/agent/profile/change/{$c2->id}/cancel")->assertRedirect('/agent/profile');
        $this->assertSame('canceled', $c2->fresh()->status);

        $staff = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'agent')->get('/agent/profile/change')->assertForbidden();
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post("/admin/agent-changes/{$c2->id}/approve")->assertForbidden();
    }
}
