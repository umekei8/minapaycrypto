<?php

namespace Tests\Feature\Public;

use App\Mail\InquiryMail;
use App\Mail\InquiryReceivedMail;
use App\Models\AdminUser;
use App\Models\Inquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InquiryTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://www.minapay-crypto.com';

    private function form(array $over = []): array
    {
        return $over + ['kind' => 'merchant', 'company' => '喫茶みなと', 'name' => '山田 太郎', 'email' => 'taro@example.com',
            'phone' => '03-1234-5678', 'message' => "導入を検討しています。\n端末の台数を相談したいです。", 'locale' => 'ja', 'page' => '/merchant.html'];
    }

    public function test_the_site_form_stores_the_inquiry_and_mails_support(): void
    {
        Mail::fake();
        $res = $this->withHeaders(['Origin' => self::SITE, 'Accept' => 'application/json'])->post('/inquiry', $this->form());

        $res->assertOk()->assertJson(['ok' => true])->assertHeader('Access-Control-Allow-Origin', self::SITE);
        $i = Inquiry::sole();
        $this->assertSame(['merchant', '喫茶みなと', 'taro@example.com'], [$i->kind, $i->company, $i->email]);
        $this->assertNotNull($i->mailed_at);
        Mail::assertSent(InquiryMail::class, function (InquiryMail $m) {
            $m->assertTo(config('operator.support_email'));
            $m->assertHasReplyTo('taro@example.com');
            $this->assertStringContainsString('喫茶みなと', $m->envelope()->subject);
            $this->assertStringContainsString('加盟店として導入したい', $m->render());

            return true;
        });
    }

    public function test_the_sender_gets_a_receipt_addressed_by_name_without_their_message(): void
    {
        Mail::fake();
        $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $this->form())->assertOk();

        Mail::assertSent(InquiryReceivedMail::class, function (InquiryReceivedMail $m) {
            $m->assertTo('taro@example.com');
            $html = $m->render();
            $this->assertStringContainsString('山田 太郎 様', $html);
            $this->assertStringNotContainsString('お客様', $html);
            $this->assertStringNotContainsString('端末の台数', $html);   // the message is not echoed
            $this->assertStringContainsString('加盟店として導入したい', $html);
            $this->assertStringContainsString('受付番号 '.Inquiry::sole()->id, $m->envelope()->subject);

            return true;
        });
    }

    public function test_pages_in_other_languages_get_the_receipt_in_english(): void
    {
        Mail::fake();
        $this->withHeaders(['Accept' => 'application/json'])
            ->post('/inquiry', $this->form(['locale' => 'ko', 'name' => 'Alex Kim', 'kind' => 'agent']))->assertOk();

        Mail::assertSent(InquiryReceivedMail::class, function (InquiryReceivedMail $m) {
            $this->assertSame('en', $m->locale);
            $html = $m->locale('en')->render();
            $this->assertStringContainsString('Dear Alex Kim,', $html);
            $this->assertStringContainsString('I want to become an agent', $html);
            $this->assertDoesNotMatchRegularExpression('/[\x{3040}-\x{30ff}]/u', strip_tags($html));

            return true;
        });
    }

    public function test_support_address_is_the_operator_one(): void
    {
        $this->assertSame('support@minapay-crypto.com', config('operator.support_email'));
    }

    public function test_missing_fields_are_reported_and_nothing_is_stored(): void
    {
        Mail::fake();
        $this->withHeaders(['Origin' => self::SITE, 'Accept' => 'application/json'])
            ->post('/inquiry', $this->form(['email' => 'not-an-address', 'message' => '', 'kind' => 'press']))
            ->assertStatus(422)->assertJson(['ok' => false])->assertJsonFragment(['fields' => ['kind', 'email', 'message']]);
        $this->assertSame(0, Inquiry::count());
        Mail::assertNothingSent();
    }

    public function test_a_bot_filling_the_hidden_field_is_answered_but_ignored(): void
    {
        Mail::fake();
        $this->withHeaders(['Origin' => self::SITE, 'Accept' => 'application/json'])
            ->post('/inquiry', $this->form(['website' => 'http://spam.example']))->assertOk();
        $this->assertSame(0, Inquiry::count());
        Mail::assertNothingSent();
    }

    public function test_other_sites_get_no_cors_header(): void
    {
        Mail::fake();
        $this->withHeaders(['Origin' => 'https://evil.example', 'Accept' => 'application/json'])
            ->post('/inquiry', $this->form())->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_without_script_the_browser_goes_back_to_the_page_on_our_site_only(): void
    {
        Mail::fake();
        $this->withHeaders(['Referer' => self::SITE.'/en/agent.html'])->post('/inquiry', $this->form(['page' => '/en/agent.html', 'kind' => 'agent']))
            ->assertRedirect(self::SITE.'/en/agent.html?inquiry=sent#contact');
        $this->post('/inquiry', $this->form(['page' => '//evil.example/x']))
            ->assertRedirect(self::SITE.'/?inquiry=sent#contact');
        $this->post('/inquiry', $this->form(['name' => '']))
            ->assertRedirect(self::SITE.'/merchant.html?inquiry=error#contact');
    }

    public function test_the_inquiry_is_kept_when_the_mail_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->withHeaders(['Origin' => self::SITE, 'Accept' => 'application/json'])->post('/inquiry', $this->form())->assertOk();
        $this->assertNull(Inquiry::sole()->mailed_at);
    }

    public function test_sending_is_rate_limited(): void
    {
        Mail::fake();
        for ($n = 0; $n < 5; $n++) {
            $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $this->form())->assertOk();
        }
        $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $this->form())->assertStatus(429);
    }

    public function test_the_admin_portal_lists_inquiries(): void
    {
        Mail::fake();
        $this->withHeaders(['Accept' => 'application/json'])->post('/inquiry', $this->form(['kind' => 'agent', 'company' => '株式会社テスト代理']));
        $admin = AdminUser::create(['name' => '運営', 'email' => 'reviewer@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($admin, 'admin')->get(route('admin.inquiries.index'))->assertOk()
            ->assertSee('株式会社テスト代理')->assertSee('代理店になりたい')->assertSee('送信済');
        $this->actingAs($admin, 'admin')->get(route('admin.inquiries.index', ['kind' => 'merchant']))->assertOk()->assertDontSee('株式会社テスト代理');
    }
}
