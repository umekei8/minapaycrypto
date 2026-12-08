<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentLink;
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
            'coins' => $this->coins($link),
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

    public function show(Payment $payment): View
    {
        $this->publicOnly($payment);
        $data = PaymentPresenter::present($payment, false);
        $uri = $data['payment_uri'];

        return view('pay.show', [
            'p' => $payment, 'merchant' => $payment->merchant, 'link' => $payment->link, 'data' => $data,
            'qr' => $uri && $payment->status === 'awaiting_payment'
                ? (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri, 'UTF-8', ErrorCorrectionLevel::H())
                : null,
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

        return $payment->link ? redirect()->route('pay.link', $payment->link->token) : back();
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
        abort_unless($payment->channel === 'link', 404);
    }

    /** Currencies the merchant accepts and can receive now (enabled + wallet registered). */
    private function coins(PaymentLink $link): array
    {
        $enabled = $link->merchant->enabled_currencies ?? [];

        return Currency::where('enabled', true)->whereIn('code', $enabled)->orderBy('sort')->get()
            ->filter(fn (Currency $c) => MerchantWallet::activeFor($link->merchant_id, $c->code) !== null)
            ->pluck('code')->all();
    }
}
