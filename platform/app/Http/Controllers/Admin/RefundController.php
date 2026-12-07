<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Merchant\RefundController as MerchantRefunds;
use App\Models\Merchant;
use App\Models\Refund;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 返金記録 (admin): every merchant's records, read-only (refunds are between merchant and customer). */
class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), Refund::STATUS) ? $request->query('status') : null;
        $merchant = strtoupper(trim((string) $request->query('merchant'))) ?: null;
        $base = Refund::query()->when($merchant, fn ($q) => $q->whereIn('merchant_id', Merchant::where('code', $merchant)->select('id')));

        return view('refunds.index', [
            'portal' => Portal::Admin, 'status' => $status, 'merchant' => $merchant,
            'refunds' => (clone $base)->with(['payment', 'merchant'])->when($status, fn ($q) => $q->where('status', $status))
                ->latest('id')->simplePaginate(50)->withQueryString(),
            'counts' => (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(Refund $refund): View
    {
        return view('refunds.show', ['portal' => Portal::Admin, 'r' => $refund, 'logs' => MerchantRefunds::logs($refund)]);
    }
}
