<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Models\PaymentLink;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\PaymentLinks;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** メールリンク決済 (merchant): create, send, extend and disable payment links. */
class PaymentLinkController extends Controller
{
    private const LABELS = ['amount_jpy' => '金額（円）', 'title' => '件名・商品名', 'customer_email' => 'お客様のメールアドレス', 'customer_name' => 'お客様のお名前（宛名）', 'honorific' => '敬称', 'locale' => 'メールの言語',
        'expires' => '有効期限', 'reusable' => '利用回数', 'message' => 'お客様へのメッセージ'];

    public function index(Request $request): View
    {
        $merchant = $request->user('merchant')->merchant;
        $all = PaymentLink::with('payments:id,payment_link_id,status')->where('merchant_id', $merchant->id)->latest('id')->get();
        $all->each(fn (PaymentLink $l) => $l->setAttribute('state', $l->status()));
        $status = array_key_exists((string) $request->query('status'), PaymentLink::STATUS) ? $request->query('status') : null;
        $rows = $status ? $all->where('state', $status)->values() : $all;
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('merchant.links.index', [
            'merchant' => $merchant, 'status' => $status, 'total' => $all->count(),
            'counts' => $all->countBy('state'),
            'links' => (new LengthAwarePaginator($rows->forPage($page, 30)->values(), $rows->count(), 30, $page, ['path' => $request->url()]))->withQueryString(),
            'blocker' => $this->blocker($merchant),
            'quote' => PaymentService::quote(1000, $merchant->fee_payer),
        ]);
    }

    public function store(Request $request, PaymentLinks $links): RedirectResponse
    {
        $user = $request->user('merchant');
        $merchant = $user->merchant;
        if ($blocker = $this->blocker($merchant)) {
            return back()->with('error', $blocker);
        }
        $data = $request->validate([
            'amount_jpy' => ['required', 'integer', 'min:1', 'max:'.PaymentService::MAX_AMOUNT_JPY],
            'title' => ['required', 'string', 'max:100'],
            'customer_email' => ['nullable', 'email:rfc', 'max:254'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'honorific' => ['nullable', Rule::in(MerchantInvoice::HONORIFICS)],
            'expires' => ['required', Rule::in(array_keys(PaymentLink::EXPIRES))],
            'reusable' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:1000'],
            'locale' => ['sometimes', Rule::in(['ja', 'en'])],
            'action' => ['required', Rule::in(['send', 'link'])],
        ], [], self::LABELS);
        if ($data['action'] === 'send' && empty($data['customer_email'])) {
            throw ValidationException::withMessages(['customer_email' => 'メールで送る場合は、お客様のメールアドレスを入力してください。']);
        }
        $link = $links->create($merchant, $data, $user);
        AuditLog::record('payment_link.created', $user, $link, null, $link->only(['number', 'title', 'amount_jpy', 'reusable', 'expires_at']));
        if ($data['action'] === 'send' && ! $this->trySend($links, $link)) {
            return redirect()->route('merchant.links.show', $link)
                ->with('error', 'リンクは作成しましたが、メールを送れませんでした。時間をおいて「メールを再送」を押すか、URLをコピーしてお客様にお伝えください。');
        }

        return redirect()->route('merchant.links.show', $link)
            ->with('status', $data['action'] === 'send' ? 'リンクを作成し、お客様にメールを送信しました。' : 'リンクを作成しました。URLをコピーしてお客様にお伝えください。');
    }

    public function show(Request $request, PaymentLink $link): View
    {
        $this->own($request, $link);

        return view('merchant.links.show', [
            'link' => $link, 'state' => $link->status(),
            'payments' => $link->payments()->latest('id')->get(),
        ]);
    }

    public function resend(Request $request, PaymentLink $link, PaymentLinks $links): RedirectResponse
    {
        $this->own($request, $link);
        abort_unless($link->customer_email && $link->acceptsPayments(), 409);
        if (! $this->trySend($links, $link)) {
            return back()->with('error', 'メールを送れませんでした。時間をおいてもう一度お試しいただくか、URLをコピーしてお客様にお伝えください。');
        }
        AuditLog::record('payment_link.sent', $request->user('merchant'), $link);

        return back()->with('status', 'メールを再送しました。');
    }

    public function extend(Request $request, PaymentLink $link): RedirectResponse
    {
        $this->own($request, $link);
        abort_unless(in_array($link->status(), ['issued', 'sent', 'expired'], true), 409);
        $data = $request->validate(['expires' => ['required', Rule::in(array_keys(PaymentLink::EXPIRES))]], [], self::LABELS);
        $before = $link->expires_at;
        $link->update(['expires_at' => now()->addHours(PaymentLink::EXPIRES[$data['expires']][1])]);
        AuditLog::record('payment_link.extended', $request->user('merchant'), $link, ['expires_at' => $before], ['expires_at' => $link->expires_at]);

        return back()->with('status', '有効期限を '.$link->expires_at->format('Y-m-d H:i').' まで延長しました。');
    }

    public function disable(Request $request, PaymentLink $link): RedirectResponse
    {
        $this->own($request, $link);
        abort_unless(in_array($link->status(), ['issued', 'sent', 'expired', 'paying'], true), 409);
        $link->update(['disabled_at' => now()]);
        AuditLog::record('payment_link.disabled', $request->user('merchant'), $link);

        return back()->with('status', 'リンクを無効にしました。お客様はこのリンクから支払えなくなります（支払い中の決済はそのまま処理されます）。');
    }

    /** Why links cannot be made now, or null. */
    private function blocker(Merchant $merchant): ?string
    {
        if (! $merchant->isActive()) {
            return '加盟店が停止中のため、リンクを作成できません。';
        }
        if (! $merchant->usesOnline()) {
            return 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。';
        }
        if ($merchant->liveBlocked()) {
            return OnlineFees::PORTAL_MESSAGE;
        }
        $payable = Currency::where('enabled', true)->whereIn('code', $merchant->enabled_currencies ?? [])->pluck('code')
            ->filter(fn ($c) => MerchantWallet::activeFor($merchant->id, $c) !== null);

        return $payable->isEmpty() ? '受取ウォレットが登録されていないため、リンクを作成できません。先に「ウォレット管理」で登録してください。' : null;
    }

    private function own(Request $request, PaymentLink $link): void
    {
        abort_unless($link->merchant_id === $request->user('merchant')->merchant_id, 404);
    }

    /** Mail server down or refusing: the link stays, the merchant is told (the error goes to the send history). */
    private function trySend(PaymentLinks $links, PaymentLink $link): bool
    {
        try {
            $links->send($link);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
