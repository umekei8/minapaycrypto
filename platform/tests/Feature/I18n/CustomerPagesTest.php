<?php

namespace Tests\Feature\I18n;

use App\Mail\MerchantInvoiceMail;
use App\Mail\PaymentLinkMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\RefundNoticeMail;
use App\Mail\SystemMail;
use App\Models\FeeRate;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentButton;
use App\Models\PaymentLink;
use App\Models\RateSnapshot;
use App\Models\Refund;
use App\Services\Payments\PaymentService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The customer pages and mails in English (?lang=en), and unchanged in Japanese. */
class CustomerPagesTest extends TestCase
{
    use RefreshDatabase;

    private const JAPANESE = '/[\p{Hiragana}\p{Katakana}\p{Han}]/u';

    /** Files whose __('…') wording must all have an English entry. */
    private const FILES = [
        'resources/views/pay/_test.blade.php', 'resources/views/pay/_terms.blade.php', 'resources/views/pay/button.blade.php',
        'resources/views/pay/invoice.blade.php', 'resources/views/pay/link.blade.php', 'resources/views/pay/receipt.blade.php',
        'resources/views/pay/show.blade.php', 'resources/views/components/pay/layout.blade.php', 'resources/views/invoices/_paper.blade.php',
        'resources/views/mail/layout.blade.php', 'resources/views/mail/layout-text.blade.php',
        'app/Mail/PaymentReceiptMail.php', 'app/Mail/RefundNoticeMail.php', 'app/Mail/PaymentLinkMail.php', 'app/Mail/MerchantInvoiceMail.php',
        'app/Support/PaymentView.php', 'app/Http/Controllers/Public/CheckoutController.php', 'app/Services/Payments/PaymentService.php',
        'app/Services/Payments/PaymentLinks.php', 'app/Services/Payments/MerchantInvoices.php', 'app/Services/Payments/TestPayments.php',
    ];

    private const MAILS = [PaymentReceiptMail::class, RefundNoticeMail::class, PaymentLinkMail::class, MerchantInvoiceMail::class];

    private Merchant $merchant;

    private MerchantUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        FeeRate::query()->update(['rate' => '0.010000']);
        // Everything the merchant enters is ASCII here, so any Japanese left on an English page is ours.
        $this->merchant = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'corp', 'company' => 'Acme Trading Inc', 'store_name' => 'Acme Store',
            'industry' => 'retail', 'usage' => 'both', 'representative' => 'Smith', 'email' => 'shop@example.com',
            'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC', 'XRP'], 'fee_payer' => 'customer',
        ]);
        foreach (['BTC' => 'bc1qtest', 'XRP' => 'rXRPaddr'] as $c => $a) {
            MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => $c, 'address' => $a]);
        }
        foreach (['BTC' => '15000000', 'XRP' => '300'] as $c => $r) {
            RateSnapshot::create(['currency' => $c, 'source' => 'coingecko', 'rate_jpy' => $r, 'fetched_at' => now()]);
        }
        $this->user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'Smith', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
    }

    private function link(): PaymentLink
    {
        Mail::fake();
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', ['amount_jpy' => 3240, 'title' => 'Coffee beans', 'customer_email' => 'kana@example.com',
            'expires' => '3d', 'reusable' => '0', 'message' => "Thank you.\nThe December box.", 'action' => 'send']);

        return PaymentLink::latest('id')->firstOrFail();
    }

    private function invoice(): MerchantInvoice
    {
        Mail::fake();
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', [
            'customer_name' => 'Sample Corp', 'honorific' => '御中', 'customer_contact' => 'Sato', 'customer_email' => 'billing@example.com',
            'customer_address' => '1-1 Chiyoda, Tokyo', 'title' => 'Catering', 'issued_on' => '', 'due_on' => '2026-12-31',
            'registration_number' => 'T1234567890123', 'notes' => 'Thank you for your business.', 'price_mode' => 'excl',
            'lines' => [['description' => 'Catering (30)', 'quantity' => '1', 'unit_price' => '130000', 'tax_rate' => '10'],
                ['description' => 'Sweets', 'quantity' => '10', 'unit_price' => '333', 'tax_rate' => '8']],
            'action' => 'issue',
        ]);

        return MerchantInvoice::latest('id')->firstOrFail();
    }

    private function button(): PaymentButton
    {
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons', ['title' => 'T-shirt', 'amount_jpy' => 5500, 'display' => 'modal', 'return_url' => 'https://shop.example.com/thanks']);

        return PaymentButton::latest('id')->firstOrFail();
    }

    private function payment(?string $currency = 'XRP', array $input = []): Payment
    {
        return app(PaymentService::class)->create($this->merchant, $input + [
            'amount_jpy' => 1000, 'currency' => $currency, 'description' => 'Order 123', 'order_id' => 'A-1',
            'customer_email' => 'me@example.com', 'success_url' => 'https://shop.example.com/thanks', 'cancel_url' => 'https://shop.example.com/cart',
        ], 'api');
    }

    /** Every payment page state, plus the link, invoice, button and receipt pages. @return array<string, string> name => URL */
    private function pages(): array
    {
        $pages = ['link' => route('pay.link', $this->link()->token), 'invoice' => route('pay.invoice', $this->invoice()->token),
            'button' => route('pay.button', $this->button()), 'requires_currency' => route('pay.show', $this->payment(null)),
            'awaiting_payment' => route('pay.show', $this->payment()), 'awaiting_payment (test mode)' => route('pay.show', $this->payment('XRP', ['livemode' => false]))];
        $moves = [
            'detected' => fn (Payment $p) => ['received_amount' => $p->crypto_amount],
            'underpaid' => fn (Payment $p) => ['received_amount' => '0.5'],
            'confirmed' => fn (Payment $p) => ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()],
            'expired' => fn () => [], 'canceled' => fn () => [],
        ];
        foreach ($moves as $status => $data) {
            $p = $this->payment();
            $p->moveTo($status, 'test', $data($p));
            $pages[$status] = route('pay.show', $p);
            if ($status === 'confirmed') {
                $p->transactions()->create(['tx_hash' => 'abc123tx', 'amount' => $p->crypto_amount, 'detected_at' => now(), 'status' => 'confirmed']);
                $pages['receipt'] = route('pay.receipt.show', $p).'?to=Acme';
            }
        }

        return $pages;
    }

    /** The text a customer reads: tags, scripts and styles out, plus the attributes that are read aloud or shown. */
    private static function visibleText(string $html): string
    {
        // The language switch names Japanese in Japanese on purpose.
        $html = preg_replace(['#<script\b.*?</script>#si', '#<style\b.*?</style>#si', '#<nav[^>]*data-lang-switch.*?</nav>#si'], ' ', $html);
        preg_match_all('/\s(?:alt|title|aria-label|data-confirm|placeholder)="([^"]*)"/u', $html, $attrs);
        preg_match('#<title>(.*?)</title>#s', $html, $title);

        return html_entity_decode(strip_tags($html).' '.implode(' ', $attrs[1]).' '.($title[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function japaneseIn(string $text): array
    {
        preg_match_all('/[^\n]*'.trim(self::JAPANESE, '/u').'[^\n]*/u', $text, $m);

        return array_map('trim', $m[0]);
    }

    public function test_customer_pages_are_all_english_with_lang_en(): void
    {
        foreach ($this->pages() as $name => $url) {
            $res = $this->flushSession()->get($url.(str_contains($url, '?') ? '&' : '?').'lang=en')->assertOk();
            $html = $res->getContent();
            $this->assertStringContainsString('<html lang="en">', $html, $name);
            $this->assertSame([], self::japaneseIn(self::visibleText($html)), "Japanese left on the {$name} page");
        }
    }

    public function test_customer_pages_keep_their_japanese_wording(): void
    {
        $expect = [
            'link' => ['支払う暗号資産を選択', '商品代金', 'プラットフォーム利用料（税込）', 'に同意したものとみなします', '有効期限：'],
            'invoice' => ['請求書', 'ご請求金額（税込）', 'Sample Corp 御中', 'ご担当：Sato 様', '下記のとおりご請求申し上げます。', '登録番号：T1234567890123', 'BTC・XRP がご利用いただけます。'],
            'button' => ['支払う暗号資産を選択', 'お支払い合計', '商品・返金についてのお問い合わせは Acme Store へお願いします。'],
            'requires_currency' => ['支払う暗号資産を選択', 'お支払いをやめて Acme Store に戻る'],
            'awaiting_payment' => ['送金先', '送金数量', 'メモ（宛先タグ）', '残り時間', '15分', 'このお支払いを取り消す', 'data-confirm="このお支払いを取り消しますか？'],
            'awaiting_payment (test mode)' => ['テストモード', 'テスト操作', '送金して確定', '（残り'],
            'detected' => ['送金を受け付けました', '確定したらメールでお知らせします。'],
            'underpaid' => ['送金数量が不足しています', '受け取った数量：0.5 XRP'],
            'confirmed' => ['お支払いが完了しました', '領収書を表示', 'Acme Store に戻る', '秒後に自動で戻ります。'],
            'expired' => ['お支払いの有効期限が切れました', 'すでに送金された場合は、Acme Store にお問い合わせください。'],
            'canceled' => ['このお支払いは取り消されました'],
            'receipt' => ['領収書', 'Acme 様', '但し　Order 123として', 'お支払い方法'],
        ];
        foreach ($this->pages() as $name => $url) {
            $html = $this->flushSession()->get($url.(str_contains($url, '?') ? '&' : '?').'lang=ja')->assertOk()->getContent();
            $this->assertStringContainsString('<html lang="ja">', $html, $name);
            $this->assertStringContainsString('<title>', $html);
            foreach ($expect[$name] as $text) {
                $this->assertStringContainsString($text, $html, "{$name}: {$text}");
            }
        }
        // Japanese is the default, and the switch keeps the page's other query parameters.
        $receipt = $this->pages()['receipt'];
        $this->get($receipt)->assertOk()->assertSee('<html lang="ja">', false)->assertSee(e($receipt.'&lang=en'), false);
    }

    public function test_the_language_is_remembered_and_follows_the_browser(): void
    {
        $url = route('pay.button', $this->button());
        $this->get($url.'?lang=en')->assertOk()->assertCookie('mp_lang', 'en');
        $this->withCookie('mp_lang', 'en')->get($url)->assertSee('Choose a cryptocurrency');
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get($url)->assertSee('<html lang="en">', false);
    }

    public function test_error_messages_on_the_pages_follow_the_language(): void
    {
        $p = $this->payment(null);
        $this->from(route('pay.show', $p).'?lang=en')->post(route('pay.currency', $p).'?lang=en', ['currency' => 'DOGE'])
            ->assertSessionHas('error', 'DOGE is not available for this merchant.');
        $this->post(route('pay.currency', $p).'?lang=ja', ['currency' => 'DOGE'])->assertSessionHas('error', 'DOGE はこの加盟店では利用できません。');
    }

    /** @return list<SystemMail> */
    private function mails(): array
    {
        $paid = $this->payment();
        $paid->moveTo('confirmed', 'test', ['received_amount' => $paid->crypto_amount, 'confirmed_at' => now()]);
        $refund = Refund::create(['public_id' => 'RF-0001', 'payment_id' => $paid->id, 'merchant_id' => $this->merchant->id, 'scope' => 'full',
            'amount_jpy' => 1010, 'reason' => 'customer', 'method' => 'cash', 'status' => 'done', 'refunded_at' => now(), 'created_by' => $this->user->id]);

        return [new PaymentReceiptMail($paid->fresh()), new RefundNoticeMail($refund), new PaymentLinkMail($this->link()), new MerchantInvoiceMail($this->invoice())];
    }

    public function test_customer_mails_are_all_english_in_english(): void
    {
        foreach ($this->mails() as $mail) {
            $name = class_basename($mail);
            $html = (clone $mail)->locale('en')->render();
            $this->assertStringContainsString('<html lang="en">', $html, $name);
            $this->assertSame([], self::japaneseIn(self::visibleText($html)), "Japanese left in {$name}");

            app()->setLocale('en');
            $subject = (clone $mail)->envelope()->subject;
            $text = view('mail.layout-text', (clone $mail)->content()->with)->render();
            app()->setLocale('ja');
            $this->assertDoesNotMatchRegularExpression(self::JAPANESE, $subject, $name);
            $this->assertSame([], self::japaneseIn($text), "Japanese left in the text part of {$name}");
        }
    }

    public function test_customer_mails_keep_their_japanese_wording(): void
    {
        [$receipt, $refund, $link, $invoice] = $this->mails();
        $this->assertSame('【Acme Store】お支払いが完了しました', $receipt->envelope()->subject);
        $this->assertStringContainsString('お支払いを確認しました。ありがとうございました。', $receipt->render());
        $this->assertStringContainsString('お支払い数量', $receipt->render());
        $this->assertStringContainsString('このメールは送信専用です。', $receipt->render());
        $this->assertStringContainsString('現金', $refund->render());
        $this->assertStringContainsString('Acme Store から、お支払いのお願いが届いています。', $link->render());
        $this->assertStringContainsString('BTC・XRP でお支払いいただけます。お心当たりのない場合は', $link->render());
        $this->assertStringContainsString('Sample Corp 御中', $invoice->render());

        $en = (clone $invoice)->locale('en')->render();
        $this->assertStringContainsString('Dear Sample Corp,', $en);
        $this->assertStringContainsString('You can pay in cryptocurrency (BTC, XRP). If you do not recognize', $en);
    }

    public function test_every_wording_has_an_english_entry(): void
    {
        $path = lang_path('en.json');
        $en = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $sorted = $en;
        ksort($sorted, SORT_STRING);
        $this->assertSame(array_keys($sorted), array_keys($en), 'en.json keys are sorted');

        $missing = [];
        foreach (self::FILES as $file) {
            preg_match_all("/__\(\s*'((?:[^'\\\\]|\\\\.)*)'/u", file_get_contents(base_path($file)), $m);
            foreach ($m[1] as $key) {
                $key = stripslashes($key);
                if (preg_match(self::JAPANESE, $key) && ! array_key_exists($key, $en)) {
                    $missing[] = "{$file}: {$key}";
                }
            }
        }
        foreach (self::MAILS as $class) {
            foreach ($class::texts() as $variant) {
                foreach (['subject', 'intro', 'outro'] as $part) {
                    foreach ((array) ($variant[$part] ?? []) as $text) {
                        if (! array_key_exists($text, $en)) {
                            $missing[] = class_basename($class).": {$text}";
                        } else {
                            // The placeholders stay as they are, so the operator's {店舗名} still works in English.
                            preg_match_all('/\{[^}]+\}/u', $text, $ja);
                            preg_match_all('/\{[^}]+\}/u', $en[$text], $tr);
                            $this->assertEqualsCanonicalizing($ja[0], $tr[0], $text);
                        }
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'wording without an English entry');

        foreach ($en as $key => $value) {
            $this->assertDoesNotMatchRegularExpression(self::JAPANESE, preg_replace('/\{[^}]+\}/u', '', $value), "en.json value of {$key}");
        }
    }
}
