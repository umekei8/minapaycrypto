<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ListsRefunds;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Merchant\RefundController as MerchantRefunds;
use App\Models\AuditLog;
use App\Models\Refund;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 返金記録 (admin): every merchant's records, read-only (refunds are between merchant and customer). */
class RefundController extends Controller
{
    use ListsRefunds;

    public function index(Request $request): View
    {
        $f = $this->refundFilters($request, true);
        $base = $this->refundBase($f, null);

        return view('refunds.index', [
            'portal' => Portal::Admin, 'f' => $f, 'status' => $f['status'], 'merchant' => $f['merchant'], 'kpis' => $this->refundKpis(null),
            'refunds' => (clone $base)->with(['payment', 'merchant'])->when($f['status'], fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->simplePaginate(50)->withQueryString(),
            'counts' => (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $f = $this->refundFilters($request, true);
        AuditLog::record('refunds.exported', $request->user('admin'), null, null, array_filter($f));

        return $this->refundCsv($this->refundBase($f, null)->when($f['status'], fn ($q, $s) => $q->where('status', $s)), true, 'refunds');
    }

    public function show(Refund $refund): View
    {
        return view('refunds.show', ['portal' => Portal::Admin, 'r' => $refund, 'logs' => MerchantRefunds::logs($refund)]);
    }
}
