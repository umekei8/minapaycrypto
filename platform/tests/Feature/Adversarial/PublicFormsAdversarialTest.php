<?php

namespace Tests\Feature\Adversarial;

use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\Inquiry;
use App\Models\MerchantApplication;
use App\Models\TermsVersion;
use Database\Seeders\MasterSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The public application and contact forms are filled in on phones by people who never used the service:
 * whatever a Japanese keyboard types must go through, and forged or doubled submissions must not.
 */
class PublicFormsAdversarialTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        // A private disk root: Storage::fake() shares one directory with any other test run in this checkout.
        $this->root = sys_get_temp_dir().'/adversarial-'.bin2hex(random_bytes(6));
        Storage::set('local', Storage::createLocalDriver(['root' => $this->root]));
        Mail::fake();
        Notification::fake();
        Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::where('code', 'L2')->value('id'), 'business_type' => 'corp', 'company' => '紹介元',
            'representative' => 'x', 'email' => 'ref@example.com', 'phone' => '03-0000-0000']);
    }

    private function merchantForm(array $over = []): array
    {
        return $over + [
            'usage' => 'both', 'business_type' => 'sole', 'company' => '凪', 'store_name' => 'ネイルサロン凪', 'industry' => 'beauty',
            'representative' => '山田 花子', 'email' => 'hana@example.com', 'phone' => '090-1234-5678', 'postal_code' => '150-0001',
            'address' => '東京都渋谷区1-1', 'monthly_volume' => '10to50', 'terminal_count' => '1',
            'id_type' => 'passport', 'identity' => UploadedFile::fake()->create('id.pdf', 200, 'application/pdf'),
            'consent' => '1', 'consent_read' => '1', 'terms_version' => (string) TermsVersion::current('merchant')->id,
        ];
    }

    private function agentForm(array $over = []): array
    {
        return $over + [
            'agent_rank_id' => AgentRank::where('code', 'L2')->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => 'agent@example.com', 'phone' => '03-1234-5678', 'address' => '東京都千代田区1-1',
            'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1', 'id_type' => 'license',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'usage' => 'online', 'store_name' => 'モック販売 本店', 'industry' => 'retail',
            'terms_version' => (string) TermsVersion::current('agent')->id, 'merchant_terms_version' => (string) TermsVersion::current('merchant')->id,
        ];
    }

    private function submit(string $url, array $form)
    {
        Cache::flush();   // the per-IP form limit is not what these tests are about

        return $this->from($url)->post($url, $form);
    }

    /** Phone keyboard input in phone, postal code, e-mail, code and count fields is accepted and stored in the plain form. */
    public function test_merchant_application_takes_phone_keyboard_input(): void
    {
        $this->submit('/merchant/apply', $this->merchantForm([
            'phone' => '０９０ー１２３４ー５６７８', 'postal_code' => '〒１５０－０００１', 'email' => ' ＨＡＮＡ＠ｅｘａｍｐｌｅ．ｃｏｍ ',
            'agent_code' => 'ａー００１', 'terminal_count' => '２', 'website' => ' https://example.com/shop ',
        ]))->assertSessionHasNoErrors()->assertRedirect('/merchant/apply/done');
        $app = MerchantApplication::sole();
        $this->assertSame(['090-1234-5678', '150-0001', 'hana@example.com', 2, 'https://example.com/shop'],
            [$app->phone, $app->postal_code, $app->email, $app->terminal_count, $app->website]);
        $this->assertSame(Agent::where('code', 'A-001')->value('id'), $app->agent_id);

        // Other common shapes of the same numbers.
        foreach ([['phone' => '(03)1234-5678', 'postal_code' => '1500001'], ['phone' => '03 1234 5678', 'postal_code' => '150 0001'], ['phone' => '+81-90-1234-5678', 'postal_code' => '150ー0001']] as $i => $over) {
            $this->submit('/merchant/apply', $this->merchantForm($over + ['email' => "shape$i@example.com"]))->assertSessionHasNoErrors();
        }
        $this->assertSame(['150-0001'], MerchantApplication::pluck('postal_code')->unique()->values()->all());
    }

    public function test_agent_application_takes_phone_keyboard_input(): void
    {
        $this->submit('/agent/apply', $this->agentForm([
            'phone' => '０３ー１２３４ー５６７８', 'postal_code' => '１００－０００１', 'email' => 'ＡＧＥＮＴ＠ｅｘａｍｐｌｅ．ｃｏｍ', 'referrer_code' => ' Ａ－００１ ',
        ]))->assertSessionHasNoErrors()->assertRedirect('/agent/apply/done');
        $app = AgentApplication::sole();
        $this->assertSame(['03-1234-5678', '100-0001', 'agent@example.com'], [$app->phone, $app->postal_code, $app->email]);
        $this->assertSame(Agent::where('code', 'A-001')->value('id'), $app->referrer_agent_id);
        $this->assertSame('03-1234-5678', $app->merchantApplication->phone);
    }

    /** A rank closed to new agents (L1) cannot be applied for by forging the form, nor any made-up rank. */
    public function test_closed_rank_cannot_be_applied_for_by_a_forged_post(): void
    {
        $l1 = AgentRank::where('code', 'L1')->firstOrFail();
        $this->assertFalse($l1->accepts_applications);
        $this->get('/agent/apply')->assertOk()->assertDontSee('<option value="'.$l1->id.'" ', false);
        foreach ([$l1->id, (string) $l1->id, ' '.$l1->id, $l1->id.'.0', 999999, 0, -1, 'L1', [$l1->id], null] as $rank) {
            $r = $this->submit('/agent/apply', $this->agentForm(['agent_rank_id' => $rank]));
            $this->assertLessThan(500, $r->getStatusCode(), json_encode($rank));
            $r->assertSessionHasErrors('agent_rank_id');
        }
        $this->assertSame(0, AgentApplication::count());
        $this->assertSame(0, MerchantApplication::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function realUpload(string $name, string $content, string $clientMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'adv');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $clientMime, null, true);
    }

    /** Uploads: disguised scripts, oversized files and wrong types are refused and nothing is kept. */
    public function test_uploads_cannot_be_spoofed(): void
    {
        $bad = [
            // Real files (not fakes), so the type is sniffed from the content as in production.
            'php named jpg' => $this->realUpload('id.jpg', "<?php system(\$_GET['c']); ?>\n", 'image/jpeg'),
            'html named pdf' => $this->realUpload('id.pdf', "<!DOCTYPE html>\n<html><script>alert(1)</script></html>\n", 'application/pdf'),
            'svg named png' => $this->realUpload('id.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'image/png'),
            'svg' => $this->realUpload('id.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'image/svg+xml'),
            'exe' => UploadedFile::fake()->create('id.exe', 10, 'application/x-msdownload'),
            'too big' => UploadedFile::fake()->create('id.pdf', 10241, 'application/pdf'),
            'not a file' => 'id.pdf',
            'array of files' => [UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')],
        ];
        foreach ($bad as $name => $file) {
            $r = $this->submit('/merchant/apply', $this->merchantForm(['identity' => $file, 'email' => 'x@example.com']));
            $this->assertLessThan(500, $r->getStatusCode(), $name);
            $r->assertSessionHasErrors(['identity'], null, 'default');
        }
        $this->assertSame(0, MerchantApplication::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        // A real photo from a phone camera (JPEG) goes through.
        $this->submit('/merchant/apply', $this->merchantForm(['identity' => UploadedFile::fake()->image('IMG_0001.JPG', 3000, 4000)]))->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    /** Blank-looking, oversized and hostile text: a form error or stored as plain text, never a 5xx. */
    public function test_blank_long_and_hostile_text(): void
    {
        foreach (['company' => "\u{3000}\u{3000}", 'store_name' => ' ', 'representative' => "\u{200B}", 'address' => "\u{3000}"] as $field => $blank) {
            $this->submit('/merchant/apply', $this->merchantForm([$field => $blank]))->assertSessionHasErrors($field);
        }
        foreach (['company' => 101, 'store_name' => 101, 'representative' => 101, 'address' => 201, 'email' => 300] as $field => $len) {
            $r = $this->submit('/merchant/apply', $this->merchantForm([$field => str_repeat('あ', $len)]));
            $this->assertLessThan(500, $r->getStatusCode(), $field);
            $r->assertSessionHasErrors($field);
        }
        foreach (array_keys($this->merchantForm()) as $field) {
            if (in_array($field, ['identity'], true)) {
                continue;
            }
            $r = $this->submit('/merchant/apply', $this->merchantForm([$field => ['x' => ['y']]]));
            $this->assertLessThan(500, $r->getStatusCode(), "array in $field");
        }
        $this->assertSame(0, MerchantApplication::count());
        $odd = "<script>alert(1)</script>'; DROP TABLE merchants;--";
        $this->submit('/merchant/apply', $this->merchantForm(['store_name' => $odd]))->assertSessionHasNoErrors();
        $this->assertSame($odd, MerchantApplication::sole()->store_name);
    }

    /** A double tap on 申し込む (slow upload on a phone) makes one application, not two. */
    public function test_double_submit_makes_one_application(): void
    {
        // The form carries a one-time submission id; a double tap sends it twice.
        $this->get('/merchant/apply')->assertSee('name="submission_id"', false);
        $id = 'aaaaaaaa-1111-2222-3333-444444444444';
        $this->submit('/merchant/apply', $this->merchantForm(['submission_id' => $id]))->assertRedirect('/merchant/apply/done');
        $this->submit('/merchant/apply', $this->merchantForm(['submission_id' => $id]))->assertRedirect('/merchant/apply/done')->assertSessionHas('application', MerchantApplication::value('public_id'));
        $this->assertSame(1, MerchantApplication::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
        // A new form (new id) is a separate application, and so is one without an id.
        $this->submit('/merchant/apply', $this->merchantForm(['store_name' => '2号店', 'submission_id' => 'bbbbbbbb-1111-2222-3333-444444444444']))->assertRedirect('/merchant/apply/done');
        $this->submit('/merchant/apply', $this->merchantForm())->assertRedirect('/merchant/apply/done');
        $this->assertSame(3, MerchantApplication::count());

        $this->get('/agent/apply')->assertSee('name="submission_id"', false);
        $aid = 'cccccccc-1111-2222-3333-444444444444';
        $this->submit('/agent/apply', $this->agentForm(['submission_id' => $aid]))->assertRedirect('/agent/apply/done');
        $this->submit('/agent/apply', $this->agentForm(['submission_id' => $aid]))->assertRedirect('/agent/apply/done');
        $this->assertSame(1, AgentApplication::count());
        $this->assertSame(4, MerchantApplication::count());
    }

    /** The contact form on the corporate site: phone keyboard input goes through, odd values do not break it. */
    public function test_contact_form_takes_phone_keyboard_input(): void
    {
        $base = ['kind' => 'merchant', 'company' => '喫茶みなと', 'name' => '山田 太郎', 'message' => '導入を検討しています。', 'locale' => 'ja'];
        $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $base + ['email' => 'ＴＡＲＯ＠ｅｘａｍｐｌｅ．ｃｏｍ ', 'phone' => '０３ー１２３４ー５６７８'])
            ->assertOk()->assertJson(['ok' => true]);
        $i = Inquiry::sole();
        $this->assertSame(['taro@example.com', '03-1234-5678'], [mb_strtolower($i->email), $i->phone]);
        foreach ([['email' => ['a@b.c']], ['email' => "a@b.c\r\nBcc: x@y.z"], ['phone' => ['1']], ['message' => str_repeat('長', 4001)], ['kind' => '<script>']] as $j => $over) {
            Cache::flush();
            $r = $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $over + $base + ['email' => 'taro@example.com']);
            $this->assertLessThan(500, $r->getStatusCode(), "#$j");
            $this->assertFalse((bool) $r->json('ok'), "#$j");
        }
        $this->assertSame(1, Inquiry::count());
    }

    /** Referral codes as typed on a phone are found; a wrong one says to check it, not to drop the referral. */
    public function test_referral_codes_typed_on_a_phone_and_wrong_codes(): void
    {
        $agentId = Agent::where('code', 'A-001')->value('id');
        foreach (['ａ－００１', 'aー001', ' A-001 ', 'Ａ００１', 'a1'] as $i => $code) {
            $this->submit('/merchant/apply', $this->merchantForm(['agent_code' => $code, 'email' => "ref$i@example.com"]))->assertSessionHasNoErrors();
            $this->assertSame($agentId, MerchantApplication::latest('id')->value('agent_id'), $code);
        }
        foreach (['/merchant/apply' => $this->merchantForm(['agent_code' => 'A-999', 'email' => 'w@example.com']),
            '/agent/apply' => $this->agentForm(['referrer_code' => 'A-999'])] as $url => $form) {
            Cache::flush();
            $page = $this->from($url)->followingRedirects()->post($url, $form)->assertOk();
            $page->assertSee('紹介者に正しいコードをお問い合わせください')->assertDontSee('空欄のまま');
        }
    }

    /** Missing consent reads as a sentence, not 「規約への同意に同意してください」. */
    public function test_consent_errors_read_naturally(): void
    {
        Cache::flush();
        $this->from('/merchant/apply')->followingRedirects()->post('/merchant/apply', $this->merchantForm(['consent' => null]))
            ->assertSee('加盟店規約に同意してください。')->assertDontSee('同意に同意');
        Cache::flush();
        $this->from('/agent/apply')->followingRedirects()->post('/agent/apply', $this->agentForm(['consent' => null, 'merchant_review' => null]))
            ->assertSee('代理店規約に同意してください。')->assertSee('加盟店審査をあわせて受けることに同意してください。')->assertDontSee('同意に同意');
    }
}
