<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentChangeRequest;
use App\Models\AgentRank;
use App\Models\AgentUser;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 代理店情報の変更申請: one at a time, owner only, decided once, own requests only. */
class AgentChangeRequestEdgeTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $owner;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        $this->seed(MasterSeeder::class);
        Mail::fake();
        Storage::fake('local');
        $this->agent = $this->makeAgent('A-001');
        $this->owner = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'a-001@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->admin = AdminUser::create(['name' => 'r', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
    }

    private function makeAgent(string $code): Agent
    {
        return Agent::create(['code' => $code, 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => '株式会社'.$code,
            'representative' => '佐藤', 'email' => strtolower($code).'@example.com', 'phone' => '03-2222-3333', 'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
    }

    private function form(array $over = []): array
    {
        return array_merge(['company' => '株式会社A-001', 'representative' => '佐藤', 'email' => 'a-001@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1'], $over);
    }

    /** 審査中の申請がある間に、画面を経由せず直接2件目を送信しても受け付けない（409） */
    public function test_a_second_pending_request_is_refused_even_when_posted_directly(): void
    {
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']))->assertRedirect('/agent/profile');
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-8888-0000']))->assertStatus(409);
        $this->assertSame(1, AgentChangeRequest::count());
    }

    /** 承認済み・却下済み・取消済みの申請は、再度承認・却下・取消できない */
    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']));
        $c = AgentChangeRequest::sole();
        $this->actingAs($this->admin, 'admin')->post("/admin/agent-changes/{$c->id}/reject", ['comment' => '確認できません'])->assertRedirect();
        $this->actingAs($this->admin, 'admin')->post("/admin/agent-changes/{$c->id}/approve")->assertStatus(409);
        $this->actingAs($this->admin, 'admin')->post("/admin/agent-changes/{$c->id}/reject", ['comment' => 'again'])->assertStatus(409);
        $this->actingAs($this->owner, 'agent')->post("/agent/profile/change/{$c->id}/cancel")->assertStatus(409);
        $this->assertSame(['rejected', '03-2222-3333'], [$c->fresh()->status, $this->agent->fresh()->phone]);
    }

    /** 取り消した申請は運営が承認できず、代理店情報は変わらない */
    public function test_a_canceled_request_cannot_be_approved(): void
    {
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']));
        $c = AgentChangeRequest::sole();
        $this->actingAs($this->owner, 'agent')->post("/agent/profile/change/{$c->id}/cancel")->assertRedirect('/agent/profile');
        $this->actingAs($this->admin, 'admin')->post("/admin/agent-changes/{$c->id}/approve")->assertStatus(409);
        $this->assertSame('03-2222-3333', $this->agent->fresh()->phone);
    }

    /** スタッフ権限のユーザー・他代理店のオーナーは、申請も取消もできない */
    public function test_staff_and_other_agents_cannot_request_or_cancel(): void
    {
        $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-9999-0000']));
        $c = AgentChangeRequest::sole();
        $staff = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'agent')->post('/agent/profile/change', $this->form(['phone' => '03-7777-0000']))->assertForbidden();
        $this->actingAs($staff, 'agent')->post("/agent/profile/change/{$c->id}/cancel")->assertForbidden();
        $other = $this->makeAgent('A-002');
        $otherOwner = AgentUser::create(['agent_id' => $other->id, 'name' => 'x', 'email' => 'a-002@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->actingAs($otherOwner, 'agent')->post("/agent/profile/change/{$c->id}/cancel")->assertNotFound();
        $this->assertSame('pending', $c->fresh()->status);
    }

    /** 不正な入力（登録番号の桁違い・不正な電話番号・半角カナ化できない口座名義・7桁でない口座番号）は申請として保存されない */
    public function test_invalid_values_are_refused(): void
    {
        $bank = ['change_bank' => '1', 'bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店', 'branch_code' => '001', 'bank_type' => 'ordinary',
            'bank_number' => '7654321', 'bank_holder' => 'カ）リンク'];
        foreach ([['invoice_registration_number' => 'T123456789012'], ['invoice_registration_number' => 'T12345678901234'], ['phone' => 'abc'],
            $bank + ['bank_number' => '123456'], $bank + ['bank_number' => '12345678'], $bank + ['bank_holder' => '🙂'], $bank + ['bank_code' => '01']] as $over) {
            $this->actingAs($this->owner, 'agent')->post('/agent/profile/change', $this->form($over))->assertSessionHasErrors();
        }
        $this->assertSame(0, AgentChangeRequest::count());
    }
}
