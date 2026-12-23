<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\AuditLog;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
use App\Support\Portal;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 端末管理 (merchant). Activation keys are shown once, right after they are issued
 * (only their hash is stored). Owners issue keys and stop terminals; staff can view.
 */
class TerminalController extends Controller
{
    public const NO_WALLET = 'お支払いを受け取るウォレットが登録されていないため、アクティベートキーを発行できません。先に「ウォレット管理」でウォレットを登録してください。';

    private function hasWallet(int $merchantId): bool
    {
        return MerchantWallet::where('merchant_id', $merchantId)->where('status', 'active')->exists();
    }

    public function index(Request $request): View
    {
        $merchantId = $request->user('merchant')->merchant_id;
        $key = $request->session()->get('activation_key');

        return view('merchant.terminals.index', [
            'terminals' => Terminal::where('merchant_id', $merchantId)->orderBy('device_no')->get(),
            'keys' => TerminalActivationKey::where('merchant_id', $merchantId)->latest('id')->limit(10)->get(),
            'key' => $key,
            'failures' => AuditLog::where('action', 'terminal.activation_failed')->where('subject_type', 'Merchant')->where('subject_id', $merchantId)
                ->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(5)->get(),
            'qr' => $key ? (new Writer(new ImageRenderer(new RendererStyle(180, 1), new SvgImageBackEnd)))->writeString($key) : null,
            'canEdit' => $this->isOwner($request),
            'release' => AppRelease::latest(),
            'hasWallet' => $this->hasWallet($merchantId),
        ]);
    }

    /**
     * The terminal app version now being distributed, for installing it by hand (a new terminal, or one whose
     * app has to be reinstalled because it was signed with another key and cannot update itself).
     */
    public function app(Request $request): StreamedResponse
    {
        $r = AppRelease::latest();
        abort_unless($r && Storage::disk('local')->exists($r->path), 404);
        AuditLog::record('terminal.app_downloaded', $request->user('merchant'), $request->user('merchant')->merchant, null, ['version_code' => $r->version_code]);

        return Storage::disk('local')->download($r->path, "minapay-terminal-{$r->version_name}-{$r->version_code}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive']);
    }

    public function issueKey(Request $request): RedirectResponse
    {
        $this->ensureOwner($request);
        $user = $request->user('merchant');
        // A terminal without a receiving wallet could not take a single payment.
        if (! $this->hasWallet($user->merchant_id)) {
            return redirect()->route('merchant.terminals.index')->with('error', self::NO_WALLET);
        }
        $plain = TerminalActivationKey::issue($user->merchant, $user->id);
        AuditLog::record('terminal.key_issued', $user, $user->merchant);

        return redirect()->route('merchant.terminals.index')->with('activation_key', $plain);
    }

    public function show(Request $request, Terminal $terminal): View
    {
        $this->own($request, $terminal);
        $month = Payment::where('terminal_id', $terminal->id)->where('confirmed_at', '>=', now()->startOfMonth())
            ->whereIn('status', ['confirmed', 'overpaid'])->get()->groupBy('currency');

        return view('terminals.show', [
            'portal' => Portal::Merchant, 't' => $terminal, 'month' => $month,
            'recent' => Payment::where('terminal_id', $terminal->id)->latest('id')->limit(10)->get(),
            'canEdit' => $this->isOwner($request),
        ]);
    }

    public function update(Request $request, Terminal $terminal): RedirectResponse
    {
        $this->own($request, $terminal);
        $this->ensureOwner($request);
        $data = $request->validate(['location' => ['nullable', 'string', 'max:64'], 'receipt_name' => ['nullable', 'string', 'max:64']],
            [], ['location' => '設置場所', 'receipt_name' => 'レシートに印字する店舗名']);
        $new = ['location' => $data['location'] ?? null, 'receipt_name' => $data['receipt_name'] ?? null];
        $before = $terminal->only(array_keys($new));
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $before)));
        $terminal->update($new);
        if ($changed) {
            AuditLog::record('terminal.updated', $request->user('merchant'), $terminal, array_intersect_key($before, array_flip($changed)), array_intersect_key($new, array_flip($changed)));
        }

        return back()->with('status', '保存しました。');
    }

    public function stop(Request $request, Terminal $terminal): RedirectResponse
    {
        $this->own($request, $terminal);
        $this->ensureOwner($request);
        abort_unless($terminal->status === 'active', 409);
        $terminal->stop('加盟店が停止');
        AuditLog::record('terminal.stopped', $request->user('merchant'), $terminal, ['status' => 'active'], ['status' => 'stopped']);

        return back()->with('status', $terminal->device_no.' を停止しました。再び使うときは、アクティベートキーを発行して端末で入力してください。');
    }

    private function own(Request $request, Terminal $terminal): void
    {
        abort_unless((int) $terminal->merchant_id === (int) $request->user('merchant')->merchant_id, 404);
    }

    private function isOwner(Request $request): bool
    {
        return $request->user('merchant')->role === 'owner';
    }

    private function ensureOwner(Request $request): void
    {
        abort_unless($this->isOwner($request), 403, 'この操作は、オーナー権限のユーザーだけが行えます。');
    }
}
