<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\FeeInvoice;
use App\Models\MerchantApplication;
use App\Models\Payment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Agent portal pages: referral URLs, referred merchants (counts and totals only, no
 * individual payments) and the agent's own registered details.
 */
class AgentPagesController extends Controller
{
    public function urls(Request $request): View
    {
        $code = $request->user('agent')->agent->code;
        $apply = route('merchant.apply.create');

        $urls = [
            '加盟店申込：端末あり' => $apply.'?ref='.$code.'&type=terminal',
            '加盟店申込：オンラインのみ' => $apply.'?ref='.$code.'&type=online',
            '加盟店申込：お店が選ぶ' => $apply.'?ref='.$code,
            '代理店申込' => route('agent.apply.create').'?ref='.$code,
        ];
        // A QR code per URL (SVG drawn on the server), to show on a phone or print on a flyer.
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd));

        return view('agent.urls', ['code' => $code, 'urls' => $urls,
            'qrs' => array_map(fn ($url) => $writer->writeString($url), $urls),
            'counts' => MerchantApplication::where('agent_id', $request->user('agent')->agent_id)->toBase()
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function merchants(Request $request): View
    {
        $agent = $request->user('agent')->agent;
        $merchants = $agent->merchants()->orderBy('code')->get();
        $month = Payment::whereIn('merchant_id', $merchants->pluck('id')->all() ?: [0])->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', now()->startOfMonth())->toBase()
            ->selectRaw('merchant_id, count(*) as n, sum(total_jpy) as yen')->groupBy('merchant_id')->get()->keyBy('merchant_id');

        // Overdue platform fees, so the agent can press the merchant for payment (amounts and due dates only).
        $unpaid = FeeInvoice::whereIn('merchant_id', $merchants->pluck('id')->all() ?: [0])->where('status', 'unpaid')->where('due_on', '<', today())
            ->toBase()->selectRaw('merchant_id, count(*) as n, sum(total_jpy) as yen, min(due_on) as due_on')->groupBy('merchant_id')->get()->keyBy('merchant_id');

        return view('agent.merchants', ['merchants' => $merchants, 'month' => $month, 'unpaid' => $unpaid,
            'applications' => MerchantApplication::where('agent_id', $agent->id)->whereIn('status', [...MerchantApplication::OPEN, 'rejected'])
                ->orderByDesc('id')->limit(50)->get()]);
    }
}
