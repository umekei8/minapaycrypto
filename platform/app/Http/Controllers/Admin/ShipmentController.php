<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Services\Terminals\Shipments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 出荷指示（加盟店向け）: list, manual instructions, re-notice, cancel, shipment on the agent's behalf. */
class ShipmentController extends Controller
{
    public function __construct(private Shipments $shipments) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = $status === 'overdue' || array_key_exists((string) $status, TerminalShipment::STATUS) ? $status : null;
        $list = TerminalShipment::with('merchant', 'agent')
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status && $status !== 'overdue', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.shipping.index', ['list' => $list, 'status' => $status,
            'counts' => TerminalShipment::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => TerminalShipment::query()->overdue()->count(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin')]);
    }

    public function create(Request $request): View
    {
        return view('admin.shipping.create', ['merchant' => $request->filled('merchant') ? Merchant::where('code', $request->query('merchant'))->first() : null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['merchant_code' => strtoupper(trim((string) $request->input('merchant_code')))]);
        $data = $request->validate([
            'merchant_code' => ['required', Rule::exists('merchants', 'code')],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ], [], ['merchant_code' => '加盟店コード', 'quantity' => '台数', 'due_on' => '出荷期限']);
        $merchant = Merchant::where('code', $data['merchant_code'])->firstOrFail();
        $s = $this->shipments->request($merchant, (int) $data['quantity'], 'admin', $request->user('admin'), $data['due_on']);

        return redirect()->route('admin.shipping.show', $s)->with('status', $s->agent_id
            ? "出荷指示 {$s->number} を作成し、{$s->agent->company} にメールで知らせました。"
            : "出荷指示 {$s->number} を作成しました（紹介代理店がないため、運営の在庫から出荷します）。");
    }

    public function show(Request $request, TerminalShipment $shipment): View
    {
        return view('admin.shipping.show', [
            's' => $shipment->load('merchant', 'agent'), 'shipped' => $shipment->terminals()->orderBy('device_no')->get(),
            'stock' => $shipment->status === 'requested' ? Terminal::query()->inStock($shipment->agent_id)->orderBy('device_no')->get() : collect(),
            'logs' => AuditLog::where('subject_type', 'TerminalShipment')->where('subject_id', $shipment->id)->latest('id')->get(),
            'admins' => AdminUser::pluck('name', 'id'), 'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function ship(Request $request, TerminalShipment $shipment): RedirectResponse
    {
        if ($shipment->status !== 'requested') {
            return back()->with('error', Shipments::STALE);
        }
        $data = $request->validate([
            'shipped_on' => ['required', 'date', 'before_or_equal:today'],
            'carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64'],
            'terminal_ids' => ['required', 'array'], 'terminal_ids.*' => ['integer'],
        ], ['terminal_ids.required' => '出荷する端末を選んでください。'], ['shipped_on' => '発送日', 'carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        if (! $this->shipments->ship($shipment, array_map('intval', $data['terminal_ids']), $data, $request->user('admin'))) {
            return back()->with('error', Shipments::STALE);
        }

        return back()->with('status', '出荷を登録し、加盟店に発送のお知らせをメールで送りました。');
    }

    public function resend(Request $request, TerminalShipment $shipment): RedirectResponse
    {
        abort_unless($shipment->status === 'requested' && $shipment->agent_id, 409);
        $ok = $this->shipments->notify($shipment);
        AuditLog::record('shipment.notified', $request->user('admin'), $shipment);

        return back()->with('status', $ok ? '代理店に出荷指示のメールを再送しました。' : 'メールを送れませんでした。時間をおいて再度お試しください。');
    }

    public function cancel(Request $request, TerminalShipment $shipment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if (! $this->shipments->cancel($shipment, $data['reason'], $request->user('admin'))) {
            return back()->with('error', Shipments::STALE);
        }

        return back()->with('status', '出荷指示を取り消しました。');
    }
}
