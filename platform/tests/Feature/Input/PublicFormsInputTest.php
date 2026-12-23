<?php

namespace Tests\Feature\Input;

use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\MerchantApplication;
use App\Models\TermsVersion;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Application forms on the public site, filled in on a Japanese phone keyboard. */
class PublicFormsInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp', 'company' => '紹介元',
            'representative' => 'x', 'email' => 'ref@example.com', 'phone' => '03-0000-0000', 'status' => 'active']);
    }

    private function files(): array
    {
        return ['id_type' => 'passport', 'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'registration' => UploadedFile::fake()->create('touki.pdf', 100, 'application/pdf')];
    }

    public function test_merchant_application_typed_on_a_phone(): void
    {
        $terms = TermsVersion::current('merchant');
        $this->post('/merchant/apply', [
            'usage' => 'both', 'business_type' => 'sole', 'company' => '　凪　', 'store_name' => 'ネイルサロン凪', 'industry' => 'beauty',
            'representative' => '山田　花子', 'email' => 'Ｈａｎａ＠Ｅｘａｍｐｌｅ。ｃｏｍ', 'phone' => '０９０ー１２３４ー５６７８', 'postal_code' => '〒１５０－０００１',
            'address' => '東京都渋谷区１－１', 'website' => 'www.nagi-nail.jp', 'monthly_volume' => '10to50', 'terminal_count' => '２', 'agent_code' => 'ａ１',
            'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'terms_version' => (string) $terms->id,
        ] + $this->files())->assertSessionHasNoErrors()->assertRedirect('/merchant/apply/done');
        $a = MerchantApplication::latest('id')->firstOrFail();
        $this->assertSame(['凪', '山田　花子', 'hana@example.com', '090-1234-5678', '150-0001', '東京都渋谷区１－１', 'https://www.nagi-nail.jp', 2],
            [$a->company, $a->representative, $a->email, $a->phone, $a->postal_code, $a->address, $a->website, $a->terminal_count]);
        $this->assertSame(Agent::where('code', 'A-001')->value('id'), $a->agent_id);
    }

    public function test_merchant_application_errors_are_japanese_and_say_what_is_wrong(): void
    {
        $terms = TermsVersion::current('merchant');
        $this->post('/merchant/apply', ['usage' => 'both', 'business_type' => 'sole', 'company' => 'x', 'store_name' => 'x', 'industry' => 'beauty',
            'representative' => 'x', 'email' => 'hana@', 'phone' => '電話', 'postal_code' => '150', 'address' => 'x', 'website' => 'not a site',
            'terminal_count' => 'たくさん', 'terms_version' => (string) $terms->id] + $this->files())
            ->assertSessionHasErrors(['email', 'phone', 'postal_code', 'website', 'terminal_count', 'consent']);
        foreach (session('errors')->getBag('default')->all() as $message) {
            $this->assertMatchesRegularExpression('/[ぁ-んァ-ヶ一-龠]/u', $message);
            $this->assertDoesNotMatchRegularExpression('/\b[a-z]+_[a-z_]+\b|validation\./', $message, $message);
        }
        $this->assertStringContainsString('123-4567', session('errors')->first('postal_code'));
    }

    public function test_agent_application_referrer_code_and_contact_typed_on_a_phone(): void
    {
        TermsVersion::where('kind', 'agent')->delete();
        $terms = TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $this->post('/agent/apply', ['agent_rank_id' => AgentRank::open()->orderBy('sort')->skip(1)->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => ' agent＠example.com ', 'phone' => '（０３）１２３４－５６７８', 'postal_code' => '1000001', 'address' => '東京都千代田区1-1',
            'referrer_code' => 'Ａー００１', 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1',
            'usage' => 'online', 'store_name' => 'モック販売 本店', 'industry' => 'retail', 'merchant_terms_version' => TermsVersion::current('merchant')->id,
            'terms_version' => $terms->id] + $this->files())->assertSessionHasNoErrors();
        $a = AgentApplication::latest('id')->firstOrFail();
        $this->assertSame(['agent@example.com', '(03)1234-5678', '100-0001'], [$a->email, $a->phone, $a->postal_code]);
        $this->assertSame(Agent::where('code', 'A-001')->value('id'), $a->referrer_agent_id);
    }
}
