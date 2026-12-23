<?php

namespace Tests\Feature\UxShell;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Error pages: Japanese, a way back to the portal (or the site), and Japanese + English on the customer payment pages. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->group(function () {
            Route::get('merchant/__ux/403', fn () => abort(403));
            Route::get('merchant/__ux/403-message', fn () => abort(403, '運営の閲覧専用モードのため、この操作はできません。'));
            Route::get('agent/__ux/429', fn () => abort(429));
            Route::get('admin/__ux/500', fn () => throw new RuntimeException('boom'));
            Route::get('pay/__ux/503', fn () => abort(503));
            Route::get('pay/__ux/500', fn () => throw new RuntimeException('boom'));
            Route::post('merchant/__ux/post', fn () => 'ok');
            // CSRF checks are off in tests: the exception they throw stands in.
            Route::get('merchant/__ux/419', fn () => throw new TokenMismatchException);
        });
    }

    public function test_portal_404_is_japanese_with_a_link_to_the_portal_top(): void
    {
        $html = $this->get('/merchant/no-such-page')->assertNotFound()->getContent();
        $this->assertStringContainsString('<html lang="ja">', $html);
        $this->assertStringContainsString('ページが見つかりません', $html);
        $this->assertStringContainsString('href="'.url('merchant').'"', $html);
        $this->assertStringContainsString('加盟店管理画面のトップへ', $html);
        $this->assertStringNotContainsString('Not Found', $html);
        $this->assertStringNotContainsString('Page not found', $html);
    }

    public function test_customer_404_is_in_japanese_and_english(): void
    {
        foreach (['/pay/pay_doesnotexist', '/l/'.str_repeat('x', 20), '/i/nothing'] as $url) {
            $html = $this->get($url)->assertNotFound()->getContent();
            $this->assertStringContainsString('ページが見つかりません', $html, $url);
            $this->assertStringContainsString('Page not found', $html, $url);
            $this->assertStringContainsString('lang="en"', $html, $url);
            $this->assertStringContainsString('みなペイ Crypto トップ / Home', $html, $url);
        }
    }

    public function test_other_404_links_to_the_corporate_site(): void
    {
        $html = $this->get('/no-such-page')->assertNotFound()->getContent();
        $this->assertStringContainsString('href="'.config('portals.site_origins')[0].'"', $html);
        $this->assertStringNotContainsString('Page not found', $html);
    }

    public function test_403_405_419_429_500_503_pages(): void
    {
        $this->get('/merchant/__ux/403')->assertForbidden()->assertSee('このページを表示する権限がありません')->assertSee('加盟店管理画面のトップへ');
        // A Japanese message given with abort() is shown as it is.
        $this->get('/merchant/__ux/403-message')->assertForbidden()->assertSee('運営の閲覧専用モードのため、この操作はできません。');
        $this->get('/merchant/__ux/post')->assertStatus(405)->assertSee('この操作は受け付けられません');
        $this->get('/merchant/__ux/419')->assertStatus(419)
            ->assertSee('画面を開いてから時間が経ったため、操作を受け付けられませんでした。画面を更新してもう一度お試しください。');
        $this->get('/agent/__ux/429')->assertStatus(429)->assertSee('アクセスが集中しています')->assertSee('代理店管理画面のトップへ');
        $res = $this->get('/admin/__ux/500')->assertStatus(500)->assertSee('エラーが発生しました')->assertSee('Admin 管理画面のトップへ');
        $this->assertStringNotContainsString('boom', $res->getContent());
        $this->get('/pay/__ux/503')->assertStatus(503)->assertSee('ただいまご利用いただけません')->assertSee('Temporarily unavailable');
        $this->get('/pay/__ux/500')->assertStatus(500)->assertSee('Something went wrong')->assertDontSee('boom');
    }

    public function test_the_conflict_page_keeps_its_wording(): void
    {
        $html = view('errors.409')->render();
        $this->assertStringContainsString('状態が変わったため、この操作はできませんでした。', $html);
    }
}
