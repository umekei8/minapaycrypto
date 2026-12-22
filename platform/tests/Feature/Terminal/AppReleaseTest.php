<?php

namespace Tests\Feature\Terminal;

use App\Models\AdminUser;
use App\Models\AppRelease;
use App\Models\MerchantUser;
use App\Models\TerminalActivationKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    private const API = '/api/terminal/v1';

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpMerchant();
        MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '店主', 'email' => 'owner@shop.example', 'password' => 'correct-horse-42']);
        $this->admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
    }

    private function apk(string $name, string $body = 'apk-body'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "PK\x03\x04".$body);
    }

    private function bearer(): array
    {
        $token = $this->postJson(self::API.'/activate', [
            'activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001',
            'password' => 'correct-horse-42', 'serial' => 'Z108-0001', 'app_version' => '2.0.0',
        ])->assertCreated()->json('token');

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_admin_publishes_and_the_terminal_downloads_the_latest(): void
    {
        $h = $this->bearer();
        $this->getJson(self::API.'/app-update', $h)->assertOk()->assertJsonPath('latest', null);

        // Version taken from the CI file name.
        $this->actingAs($this->admin, 'admin')->post('/admin/app-releases', ['apk' => $this->apk('minapay-terminal-production-2.0.1-215.apk'), 'notes' => '表示の修正'])
            ->assertRedirect('/admin/app-releases')->assertSessionHasNoErrors();
        $r = AppRelease::sole();
        $this->assertSame(['2.0.1', 215], [$r->version_name, $r->version_code]);
        $this->assertSame(hash('sha256', "PK\x03\x04apk-body"), $r->sha256);

        $res = $this->getJson(self::API.'/app-update', $h)->assertOk()
            ->assertJsonPath('latest.version_code', 215)->assertJsonPath('latest.version_name', '2.0.1')
            ->assertJsonPath('latest.download_path', 'app-update/215/apk');
        $apk = $this->get(self::API.'/'.$res->json('latest.download_path'), $h)->assertOk();
        $this->assertSame("PK\x03\x04apk-body", $apk->streamedContent());
        $this->get(self::API.'/app-update/215/apk')->assertStatus(401);

        // Withdrawn: no longer offered or downloadable.
        $this->actingAs($this->admin, 'admin')->post("/admin/app-releases/{$r->id}/withdraw")->assertRedirect();
        $this->getJson(self::API.'/app-update', $h)->assertJsonPath('latest', null);
        $this->get(self::API.'/app-update/215/apk', $h)->assertNotFound();
        $this->actingAs($this->admin, 'admin')->get('/admin/app-releases')->assertOk()->assertSee('2.0.1')->assertSee('停止');
    }

    public function test_uploads_are_checked(): void
    {
        $as = $this->actingAs($this->admin, 'admin');
        // Not an APK.
        $as->post('/admin/app-releases', ['apk' => UploadedFile::fake()->createWithContent('x-2.0.1-215.apk', 'hello')])->assertSessionHasErrors('apk');
        // No version in the name and none given.
        $as->post('/admin/app-releases', ['apk' => $this->apk('app-release.apk')])->assertSessionHasErrors('version_code');
        // Given explicitly.
        $as->post('/admin/app-releases', ['apk' => $this->apk('app-release.apk'), 'version_name' => '2.0.1', 'version_code' => 300])->assertSessionHasNoErrors();
        // Never lower than or equal to what was published.
        $as->post('/admin/app-releases', ['apk' => $this->apk('minapay-terminal-production-2.0.0-250.apk')])->assertSessionHasErrors('version_code');
        $as->post('/admin/app-releases', ['apk' => $this->apk('minapay-terminal-production-2.0.2-300.apk')])->assertSessionHasErrors('version_code');
        $this->assertSame(1, AppRelease::count());

        $reviewer = AdminUser::create(['name' => 'r', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($reviewer, 'admin')->get('/admin/app-releases')->assertForbidden();
    }

    public function test_ci_imports_a_signed_build_as_pending_until_published(): void
    {
        $h = $this->bearer();
        $file = sys_get_temp_dir().'/minapay-terminal-production-2.0.0-216.apk';
        file_put_contents($file, "PK\x03\x04ci-build");

        $this->artisan('mp:app-release-import', ['path' => $file])->assertExitCode(0);
        $this->artisan('mp:app-release-import', ['path' => $file])->expectsOutputToContain('already registered')->assertExitCode(0);
        $r = AppRelease::sole();
        $this->assertSame(['2.0.0', 216, 'pending', null], [$r->version_name, $r->version_code, $r->status, $r->uploaded_by]);

        // Pending: not offered, not downloadable.
        $this->getJson(self::API.'/app-update', $h)->assertJsonPath('latest', null);
        $this->get(self::API.'/app-update/216/apk', $h)->assertNotFound();
        $this->actingAs($this->admin, 'admin')->get('/admin/app-releases')->assertOk()->assertSee('公開前')->assertSee('GitHub（自動登録）');

        $this->actingAs($this->admin, 'admin')->post("/admin/app-releases/{$r->id}/publish")->assertRedirect('/admin/app-releases');
        $this->assertSame('active', $r->fresh()->status);
        $this->getJson(self::API.'/app-update', $h)->assertJsonPath('latest.version_code', 216);
        $this->actingAs($this->admin, 'admin')->post("/admin/app-releases/{$r->id}/publish")->assertStatus(409);

        // CI publishes at once; an older version is refused.
        file_put_contents($next = sys_get_temp_dir().'/minapay-terminal-production-2.0.0-218.apk', "PK\x03\x04ci-build-218");
        $this->artisan('mp:app-release-import', ['path' => $next, '--publish' => true])->expectsOutputToContain('Published')->assertExitCode(0);
        $this->getJson(self::API.'/app-update', $h)->assertJsonPath('latest.version_code', 218);
        file_put_contents($old = sys_get_temp_dir().'/minapay-terminal-production-2.0.0-215.apk', "PK\x03\x04ci-build-215");
        $this->artisan('mp:app-release-import', ['path' => $old, '--publish' => true])->assertExitCode(1);
        $this->assertFalse(AppRelease::where('version_code', 215)->exists());
        @unlink($next);
        @unlink($old);

        file_put_contents($bad = sys_get_temp_dir().'/minapay-terminal-production-2.0.0-217.apk', 'not a zip');
        $this->artisan('mp:app-release-import', ['path' => $bad])->assertExitCode(1);
        @unlink($file);
        @unlink($bad);
    }

    public function test_merchant_users_download_the_distributed_apk_from_their_terminal_page(): void
    {
        $user = MerchantUser::where('email', 'owner@shop.example')->sole();
        // Nothing distributed yet: no card, no file.
        $this->actingAs($user, 'merchant')->get('/merchant/terminals')->assertOk()->assertDontSee('APK をダウンロード');
        $this->actingAs($user, 'merchant')->get('/merchant/terminals/app')->assertNotFound();

        $this->actingAs($this->admin, 'admin')->post('/admin/app-releases', ['apk' => $this->apk('minapay-terminal-production-2.0.0-223.apk')]);
        $this->actingAs($user, 'merchant')->get('/merchant/terminals')->assertOk()
            ->assertSee('APK をダウンロード')->assertSee('2.0.0（223）');
        $res = $this->actingAs($user, 'merchant')->get('/merchant/terminals/app')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->assertSame("PK\x03\x04apk-body", $res->streamedContent());
        $this->assertStringContainsString('minapay-terminal-2.0.0-223.apk', (string) $res->headers->get('Content-Disposition'));

        // Withdrawn: not offered any more.
        $this->actingAs($this->admin, 'admin')->post('/admin/app-releases/'.AppRelease::sole()->id.'/withdraw');
        $this->actingAs($user, 'merchant')->get('/merchant/terminals/app')->assertNotFound();

        // Signed in only.
        auth('merchant')->logout();
        $this->get('/merchant/terminals/app')->assertRedirect();
    }
}
