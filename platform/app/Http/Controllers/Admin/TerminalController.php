<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Terminal;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 端末管理 (admin): every terminal; remote stop with a reason. */
class TerminalController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), Terminal::STATUS) ? $request->query('status') : null;
        $q = trim((string) $request->query('q'));
        $terminals = Terminal::with('merchant')
            ->when($status, fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('device_no', $q)->orWhere('serial', $q)
                ->orWhereIn('merchant_id', Merchant::where('code', strtoupper($q))->select('id'))))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.terminals.index', [
            'terminals' => $terminals, 'status' => $status, 'q' => $q,
            'counts' => Terminal::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(Terminal $terminal): View
    {
        $month = Payment::where('terminal_id', $terminal->id)->where('created_at', '>=', now()->startOfMonth())
            ->whereIn('status', ['confirmed', 'overpaid'])->get()->groupBy('currency');

        return view('terminals.show', [
            'portal' => Portal::Admin, 't' => $terminal, 'month' => $month,
            'recent' => Payment::where('terminal_id', $terminal->id)->latest('id')->limit(10)->get(),
            'history' => AuditLog::where('subject_type', 'Terminal')->where('subject_id', $terminal->id)->latest('id')->limit(30)->get(),
            'canEdit' => request()->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function stop(Request $request, Terminal $terminal): RedirectResponse
    {
        abort_unless($request->user('admin')->hasRole('super', 'admin'), 403);
        abort_unless($terminal->status === 'active', 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        $terminal->stop($data['reason']);
        AuditLog::record('terminal.stopped', $request->user('admin'), $terminal, ['status' => 'active'], ['status' => 'stopped'], $data['reason']);

        return back()->with('status', $terminal->device_no.' を遠隔停止しました。');
    }
}
