<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\Payments\MerchantInvoices;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentLinks;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\PaymentService;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer payment pages (no login). The link URL carries a random token and the
 * payment URL the random public id, so neither can be guessed from the L-/P- numbers.
 */
class CheckoutController extends Controller
{
    public function link(string $token, PaymentLinks $links): View
    {
        $link = PaymentLink::where('token', $token)->firstOrFail();
        $merchant = $link->merchant;
        $links->opened($link);

        return view('pay.link', [
            'link' => $link, 'merchant' => $merchant,
            'quote' => PaymentService::quote($link->amount_jpy, $merchant->fee_payer),
            'coins' => $this->coins($merchant),
            'waiting' => $link->reusable ? null
                : $link->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first(),
        ]);
    }

    public function start(Request $request, string $token, PaymentLinks $links): RedirectResponse
    {
        $link = PaymentLink::where('token', $token)->firstOrFail();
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
        $invoice = MerchantInvoice::where('token', $token)->firstOrFail();
        $invoices->opened($invoice);

        return view('pay.invoice', [
            'invoice' => $invoice, 'merchant' => $invoice->merchant,
            'quote' => PaymentService::quote($invoice->total_jpy, $invoice->merchant->fee_payer),
            'coins' => $this->coins($invoice->merchant),
            'waiting' => $invoice->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first(),
            'qr' => self::qr($invoice->url(), 120),
        ]);
    }

    public function invoiceStart(Request $request, string $token, MerchantInvoices $invoices): RedirectResponse
    {
        $invoice = MerchantInvoice::where('token', $token)->firstOrFail();
        $data = $request->validate(['currency' => ['required', 'string', 'max:10']]);
        try {
            $payment = $invoices->start($invoice, $data['currency']);
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pay.show', $payment);
    }

    public function show(Payment $payment): View
    {
        $this->publicOnly($payment);
        $data = PaymentPresenter::present($payment, false);
        $uri = $data['payment_uri'];

        return view('pay.show', [
            'p' => $payment, 'merchant' => $payment->merchant, 'data' => $data, 'again' => $this->againUrl($payment),
            'qr' => $uri && $payment->status === 'awaiting_payment' ? self::qr($uri, 220) : null,
        ]);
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
            default => back(),
        };
    }

    /** Receipt address entered on the completion page, when none was known. */
    public function receipt(Request $request, Payment $payment, PaymentLinks $links): RedirectResponse
    {
        $this->publicOnly($payment);
        abort_unless(in_array($payment->status, PaymentLink::COMPLETED, true) && ! $payment->receipt_sent_at, 409);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']], [], ['email' => 'メールアドレス']);
        $payment->forceFill(['customer_email' => $data['email']])->save();
        $links->sendReceipt($payment);

        return back()->with('status', '領収のメールを送信しました。');
    }

    /** Only payments made on a public page are shown here (terminal payments are not). */
    private function publicOnly(Payment $payment): void
    {
        abort_unless(in_array($payment->channel, ['link', 'invoice'], true), 404);
    }

    /** Where the customer can choose a currency again, while the link / invoice still takes payments. */
    private function againUrl(Payment $payment): ?string
    {
        return match (true) {
            $payment->link !== null => $payment->link->acceptsPayments() ? route('pay.link', $payment->link->token) : null,
            $payment->invoice !== null => $payment->invoice->acceptsPayments() ? route('pay.invoice', $payment->invoice->token) : null,
            default => null,
        };
    }

    public static function qr(string $text, int $size): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text, 'UTF-8', ErrorCorrectionLevel::H());
    }

    /** Currencies the merchant accepts and can receive now (enabled + wallet registered). */
    private function coins(Merchant $merchant): array
    {
        $enabled = $merchant->enabled_currencies ?? [];

        return Currency::where('enabled', true)->whereIn('code', $enabled)->orderBy('sort')->get()
            ->filter(fn (Currency $c) => MerchantWallet::activeFor($merchant->id, $c->code) !== null)
            ->pluck('code')->all();
    }
}
