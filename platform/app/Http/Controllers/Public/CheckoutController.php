<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentButton;
use App\Models\PaymentLink;
use App\Services\Payments\MerchantInvoices;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentLinks;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\PaymentService;
use App\Services\Payments\TestPayments;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Customer payment pages (no login). The link URL carries a random token and the
 * payment URL the random public id, so neither can be guessed from the L-/P- numbers.
 */
class CheckoutController extends Controller
{
    public function link(string $token, PaymentLinks $links): View
    {
        $link = PaymentLink::anyMode()->where('token', $token)->firstOrFail();
        $merchant = $link->merchant;
        $links->opened($link);

        return view('pay.link', [
            'link' => $link, 'merchant' => $merchant,
            'quote' => PaymentService::quote($link->amount_jpy, $merchant->fee_payer),
            'coins' => $this->coins($merchant, (bool) $link->livemode),
            'waiting' => $link->reusable ? null
                : $link->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first(),
        ]);
    }

    public function start(Request $request, string $token, PaymentLinks $links): RedirectResponse
    {
        $link = PaymentLink::anyMode()->where('token', $token)->firstOrFail();
        $data = $request->validate(['currency' => ['required', 'string', 'max:10']]);
        try {
            $payment = $links->start($link, $data['currency']);
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    /** 請求書ページ: the invoice itself, with currency choice while it can be paid. */
    public function invoice(string $token, MerchantInvoices $invoices): View
    {
        $invoice = MerchantInvoice::anyMode()->where('token', $token)->firstOrFail();
        $invoices->opened($invoice);

        return view('pay.invoice', [
            'invoice' => $invoice, 'merchant' => $invoice->merchant,
            'quote' => PaymentService::quote($invoice->total_jpy, $invoice->merchant->fee_payer),
            'coins' => $this->coins($invoice->merchant, (bool) $invoice->livemode),
            'waiting' => $invoice->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first(),
            'qr' => self::qr($invoice->url(), 120),
        ]);
    }

    public function invoiceStart(Request $request, string $token, MerchantInvoices $invoices): RedirectResponse
    {
        $invoice = MerchantInvoice::anyMode()->where('token', $token)->firstOrFail();
        $data = $request->validate(['currency' => ['required', 'string', 'max:10']]);
        try {
            $payment = $invoices->start($invoice, $data['currency']);
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    /** HTMLタグ決済: the page the button opens (in a modal iframe or as a page). Every visit is a new purchase. */
    public function button(PaymentButton $button, ?string $error = null): View
    {
        return view('pay.button', [
            'button' => $button, 'merchant' => $button->merchant, 'error' => $error,
            'quote' => PaymentService::quote($button->amount_jpy, $button->merchant->fee_payer),
            'coins' => $this->coins($button->merchant),
        ]);
    }

    public function buttonStart(Request $request, PaymentButton $button, PaymentService $payments): View|RedirectResponse
    {
        $data = $request->validate(['currency' => ['required', 'string', 'max:10']]);
        if (! $button->acceptsPayments()) {
            return $this->button($button, __('このボタンでは現在お支払いいただけません。'));
        }
        try {
            // One transaction: a currency that cannot be priced leaves no half-made payment behind.
            $payment = DB::transaction(fn () => $payments->create($button->merchant, [
                'amount_jpy' => $button->amount_jpy, 'currency' => $data['currency'], 'description' => $button->title,
                'payment_button_id' => $button->id,
            ], 'tag'));
        } catch (PaymentException $e) {
            // Rendered, not flashed: inside the merchant's site there is no session to carry a message.
            return $this->button($button, $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    /** What button.js needs to open a button: read from the merchant's site (any origin). */
    public function buttonConfig(PaymentButton $button): JsonResponse
    {
        return response()->json(['display' => $button->display, 'url' => $button->url(), 'active' => $button->acceptsPayments()])
            ->header('Access-Control-Allow-Origin', '*')->header('Cache-Control', 'no-store');
    }

    public function buttonJs(): Response
    {
        return response(view('pay.button-js')->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'public, max-age=300',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function show(Payment $payment): View
    {
        $this->publicOnly($payment);
        // The language the customer last saw this payment in: its receipt mail is written in it.
        if ($payment->locale !== app()->getLocale()) {
            $payment->forceFill(['locale' => app()->getLocale()])->saveQuietly();
        }
        $data = PaymentPresenter::present($payment, false);
        $uri = $data['payment_uri'];

        return view('pay.show', [
            'p' => $payment, 'merchant' => $payment->merchant, 'data' => $data, 'again' => $this->againUrl($payment),
            'returnUrl' => self::returnUrl($payment),
            'coins' => $payment->status === 'requires_currency' ? $this->coins($payment->merchant, $payment->livemode) : [],
            'qr' => $uri && $payment->status === 'awaiting_payment' ? self::qr($uri, 220) : null,
        ]);
    }

    /** API payments: the customer picks the currency on the checkout page. */
    public function currency(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->publicOnly($payment);
        $data = $request->validate(['currency' => ['required', 'string', 'max:10']]);
        try {
            $payments->selectCurrency($payment, $data['currency'], 'checkout');
        } catch (PaymentException $e) {
            return redirect()->route('pay.show', $payment)->with('error', $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    /** Polled by the payment page: checks the chain (at most every few seconds) and returns the status. */
    public function status(Payment $payment, PaymentMonitor $monitor): JsonResponse
    {
        $this->publicOnly($payment);
        if (in_array($payment->status, PaymentMonitor::MONITORED, true)) {
            $payment = $monitor->check($payment, 'checkout', config('chains.on_demand_interval'));
        }

        return response()->json([
            'status' => $payment->status,
            'confirmations' => ['current' => $payment->current_confirmations, 'required' => $payment->required_confirmations],
        ]);
    }

    /** 「通貨を変える」: only before any money was seen. */
    public function cancel(Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->publicOnly($payment);
        try {
            $payments->cancel($payment, 'checkout');
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return match (true) {
            $payment->link !== null => redirect()->route('pay.link', $payment->link->token),
            $payment->invoice !== null => redirect()->route('pay.invoice', $payment->invoice->token),
            $payment->button !== null => redirect()->route('pay.button', $payment->button),
            $payment->cancel_url !== null => redirect()->away($payment->cancel_url),
            default => redirect()->route('pay.show', $payment),
        };
    }

    /** Test mode: the buttons on the payment page that stand in for the chain. */
    public function test(Payment $payment, string $action, TestPayments $tests): RedirectResponse
    {
        $this->publicOnly($payment);
        abort_if($payment->livemode, 404);
        try {
            match ($action) {
                'detect' => $tests->detect($payment, null, 'checkout'),
                'underpay' => $tests->detect($payment, $tests->half($payment), 'checkout'),
                'confirm' => $tests->confirm($payment, 'checkout'),
                'expire' => $tests->expire($payment, 'checkout'),
                'delay' => $tests->delay($payment),
            };
        } catch (PaymentException $e) {
            return redirect()->route('pay.show', $payment)->with('error', $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    /** Receipt address entered on the completion page, when none was known. */
    public function receipt(Request $request, Payment $payment, PaymentLinks $links): RedirectResponse
    {
        $this->publicOnly($payment);
        abort_unless(in_array($payment->status, PaymentLink::COMPLETED, true) && ! $payment->receipt_sent_at, 409);
        if (! $payment->livemode) {
            return redirect()->route('pay.show', $payment)->with('status', __('テストモードのため、メールは送信しません。'));
        }
        // Back to the payment page explicitly: inside an iframe there is neither a referrer nor a session.
        $v = Validator::make($request->all(), ['email' => ['required', 'email:rfc', 'max:254']], [], ['email' => __('メールアドレス')]);
        if ($v->fails()) {
            return redirect()->route('pay.show', $payment)->withErrors($v)->withInput();
        }
        $data = $v->validated();
        $payment->forceFill(['customer_email' => $data['email']])->save();
        $links->sendReceipt($payment);

        return redirect()->route('pay.show', $payment)->with('status', __('領収のメールを送信しました。'));
    }

    /** A printable receipt issued by the merchant; the customer types the addressee. */
    public function receiptPaper(Request $request, Payment $payment): View
    {
        $this->publicOnly($payment);
        abort_unless(in_array($payment->status, PaymentLink::COMPLETED, true), 404);
        $to = trim((string) $request->query('to', ''));
        $to = mb_substr(preg_replace('/[\p{Cc}\p{Cf}]/u', '', $to), 0, 60);
        $tx = $payment->transactions()->where('status', 'confirmed')->orderBy('id')->first()
            ?? $payment->transactions()->orderBy('id')->first();

        return view('pay.receipt', ['p' => $payment, 'merchant' => $payment->merchant, 'to' => $to, 'tx' => $tx]);
    }

    /** Only payments made on a public page are shown here (terminal payments are not). */
    private function publicOnly(Payment $payment): void
    {
        abort_unless(in_array($payment->channel, ['link', 'invoice', 'tag', 'api'], true), 404);
    }

    /** Where the customer can choose a currency again, while the link / invoice still takes payments. */
    private function againUrl(Payment $payment): ?string
    {
        return match (true) {
            $payment->link !== null => $payment->link->acceptsPayments() ? route('pay.link', $payment->link->token) : null,
            $payment->invoice !== null => $payment->invoice->acceptsPayments() ? route('pay.invoice', $payment->invoice->token) : null,
            $payment->button !== null => $payment->button->acceptsPayments() ? route('pay.button', $payment->button) : null,
            default => null,
        };
    }

    /**
     * Where the customer goes back after a completed payment: the API's success_url or the button's
     * return URL, with payment_id, status and order_id added. Coming back proves nothing: the merchant
     * confirms with the webhook or GET /v1/payments/{id}.
     */
    public static function returnUrl(Payment $payment): ?string
    {
        $url = $payment->success_url ?: $payment->button?->return_url;
        if (! $url || ! in_array($payment->status, PaymentLink::COMPLETED, true)) {
            return null;
        }
        $query = http_build_query(array_filter(['payment_id' => $payment->public_id, 'status' => $payment->status, 'order_id' => $payment->order_id]));
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $base.(str_contains($base, '?') ? '&' : '?').$query.($fragment !== null ? '#'.$fragment : '');
    }

    public static function qr(string $text, int $size): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text, 'UTF-8', ErrorCorrectionLevel::H());
    }

    /** Currencies the merchant accepts and can receive now (enabled + wallet registered). */
    private function coins(Merchant $merchant, bool $livemode = true): array
    {
        $enabled = $merchant->enabled_currencies ?? [];

        return Currency::where('enabled', true)->whereIn('code', $enabled)->orderBy('sort')->get()
            ->filter(fn (Currency $c) => ! $livemode || MerchantWallet::activeFor($merchant->id, $c->code) !== null)
            ->pluck('code')->all();
    }
}
