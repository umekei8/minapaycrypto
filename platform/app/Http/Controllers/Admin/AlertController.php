<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 承認アラート: delays, under / over payments, late payments, monitoring errors. */
class AlertController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['open', 'resolved', 'all'], true) ? $request->query('tab') : 'open';
        $type = array_key_exists((string) $request->query('type'), PaymentAlert::TYPES) ? $request->query('type') : null;
        $base = PaymentAlert::query()->when($type, fn ($q) => $q->where('type', $type));

        return view('admin.alerts.index', [
            'tab' => $tab, 'type' => $type,
            'alerts' => (clone $base)->with(['payment', 'merchant'])->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
                ->latest('raised_at')->latest('id')->simplePaginate(50)->withQueryString(),
            'counts' => (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canResolve' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function resolve(Request $request, PaymentAlert $alert): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '対応内容']);
        if ($alert->status === 'open') {
            $alert->update(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $request->user('admin')->id, 'resolution' => $data['reason']]);
            AuditLog::record('alert.resolved', $request->user('admin'), $alert, null, ['type' => $alert->type], $data['reason']);
        }

        return back()->with('status', 'アラートを対応済にしました。');
    }
}
