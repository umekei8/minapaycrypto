<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Terminal;
use App\Models\TerminalToken;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 端末管理: every terminal with its owner agent, merchant and status; operator stock registration. */
class TerminalController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), Terminal::STATUS) ? $request->query('status') : null;
        $owner = $request->query('owner');   // agent code, or "operator"
        $agentId = $owner && $owner !== 'operator' ? Agent::where('code', $owner)->value('id') : null;
        $q = trim((string) $request->query('q'));
        $terminals = Terminal::with('owner', 'merchant')
            ->when($status, fn ($w) => $w->where('status', $status))
            ->when($owner === 'operator', fn ($w) => $w->whereNull('owner_agent_id'))
            ->when($owner && $owner !== 'operator', fn ($w) => $w->where('owner_agent_id', $agentId ?? 0))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('device_no', Input::partnerCode($q))->orWhereRaw('lower(serial) = ?', [mb_strtolower(Input::code($q))])
                ->orWhereIn('merchant_id', Merchant::where('code', Input::partnerCode($q))->select('id'))))
            ->orderByDesc('device_no')->simplePaginate(50)->withQueryString();

        return view('admin.terminals.index', ['terminals' => $terminals, 'status' => $status, 'owner' => $owner, 'q' => $q,
            'agents' => Agent::orderBy('code')->pluck('company', 'code'),
            'counts' => Terminal::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'operatorStock' => Terminal::query()->inStock(null)->count(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin')]);
    }

    /** Terminals bought by the operator, kept for merchants without an agent. */
    public function store(Request $request): RedirectResponse
    {
        $serials = collect(preg_split('/\R/u', (string) $request->input('serials')))->map(fn ($s) => Input::code($s))->filter()->values();
        $request->merge(['serial_list' => $serials->all()]);
        $request->validate([
            'serial_list' => ['required', 'array', 'max:200'],
            'serial_list.*' => ['string', 'max:64', 'regex:/^[A-Za-z0-9\-_.]+$/', 'distinct:ignore_case', Rule::unique('terminals', 'serial'),
                fn ($a, $v, $fail) => is_string($v) && Terminal::serialClash($v) && $fail("{$v} はすでに登録されている端末です（大文字・小文字だけが違うシリアル）。")],
        ], ['serial_list.required' => 'シリアルを入力してください。', 'serial_list.*.unique' => ':input はすでに登録されている端末です。',
            'serial_list.*.distinct' => 'シリアルが重複しています。', 'serial_list.*.regex' => ':input に使えない文字が含まれています。'],
            ['serial_list' => 'シリアル', 'serial_list.*' => 'シリアル']);
        DB::transaction(function () use ($serials, $request) {
            foreach ($serials as $s) {
                $t = Terminal::create(['serial' => $s, 'device_no' => Terminal::nextDeviceNo(), 'status' => 'stock']);
                AuditLog::record('terminal.registered', $request->user('admin'), $t, null, ['serial' => $s]);
            }
        });

        return back()->with('status', "運営の在庫として {$serials->count()} 台を登録しました。");
    }

    public function show(Request $request, Terminal $terminal): View
    {
        $month = Payment::where('terminal_id', $terminal->id)->whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', now()->startOfMonth())
            ->get()->groupBy('currency');

        return view('admin.terminals.show', ['t' => $terminal->load('owner', 'merchant', 'order', 'shipment'), 'month' => $month,
            'recent' => Payment::where('terminal_id', $terminal->id)->latest('id')->limit(10)->get(),
            'agents' => Agent::orderBy('code')->get(['id', 'code', 'company']),
            'logs' => AuditLog::where('subject_type', 'Terminal')->where('subject_id', $terminal->id)->latest('id')->limit(50)->get(),
            'admins' => AdminUser::pluck('name', 'id'), 'canEdit' => $request->user('admin')->hasRole('super', 'admin')]);
    }

    public function update(Request $request, Terminal $terminal): RedirectResponse
    {
        $data = $request->validate([
            'serial' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-_.]+$/', Rule::unique('terminals', 'serial')->ignore($terminal->id),
                fn ($a, $v, $fail) => is_string($v) && Terminal::serialClash($v, $terminal->id) && $fail('このシリアルはほかの端末に登録されています（大文字・小文字だけが違うシリアル）。')],
            'owner_agent_id' => ['nullable', Rule::exists('agents', 'id')],
            'location' => ['nullable', 'string', 'max:64'],
            'receipt_name' => ['nullable', 'string', 'max:64'],
            'memo' => ['nullable', 'string', 'max:255'],
        ], ['serial.unique' => 'このシリアルはほかの端末に登録されています。', 'serial.regex' => 'シリアルに使えない文字が含まれています。'],
            ['serial' => 'シリアル', 'owner_agent_id' => '所有代理店', 'location' => '設置場所', 'receipt_name' => 'レシートに印字する店舗名', 'memo' => 'メモ']);
        // Only the fields sent are changed (the form sends all of them).
        $new = array_map(fn ($v) => $v === '' ? null : $v, $data);
        if (array_key_exists('owner_agent_id', $new)) {
            $new['owner_agent_id'] = $new['owner_agent_id'] ? (int) $new['owner_agent_id'] : null;
        }
        $before = $terminal->only(array_keys($new));
        $terminal->update($new);
        $changed = array_keys(array_filter($new, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            AuditLog::record('terminal.updated', $request->user('admin'), $terminal, array_intersect_key($before, array_flip($changed)), array_intersect_key($new, array_flip($changed)));
        }

        return back()->with('status', $changed ? '端末情報を更新しました。' : '変更はありませんでした。');
    }

    public function stop(Request $request, Terminal $terminal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        abort_unless($terminal->status === 'active', 409);
        $terminal->stop($data['reason']);
        AuditLog::record('terminal.stopped', $request->user('admin'), $terminal, ['status' => 'active'], ['status' => 'stopped'], $data['reason']);

        return back()->with('status', '端末を停止しました。端末からの決済・通信はすぐに使えなくなります。再開するには、加盟店がアクティベートし直します。');
    }

    /** 廃棄: the unit is out of service for good (broken, lost, scrapped). Its token is revoked and its serial cannot be activated again. */
    public function retire(Request $request, Terminal $terminal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        abort_if($terminal->status === 'retired', 409);
        $before = $terminal->status;
        $terminal->forceFill(['status' => 'retired', 'stop_reason' => $data['reason']])->save();
        TerminalToken::where('terminal_id', $terminal->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        AuditLog::record('terminal.retired', $request->user('admin'), $terminal, ['status' => $before], ['status' => 'retired'], $data['reason']);

        return back()->with('status', '端末を廃棄にしました。この端末はアクティベートできなくなります。');
    }
}
