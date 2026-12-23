<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Services\Terminals\Shipments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 出荷登録: the agent sends stock terminals to a referred merchant. */
class ShipmentController extends Controller
{
    public function show(Request $request, TerminalShipment $shipment): View
    {
        $this->own($request, $shipment);

        return view('agent.shipments.show', ['s' => $shipment->load('merchant'), 'shipped' => $shipment->terminals()->orderBy('device_no')->get(),
            'stock' => Terminal::query()->inStock($shipment->agent_id)->orderBy('device_no')->get()]);
    }

    public function ship(Request $request, TerminalShipment $shipment, Shipments $shipments): RedirectResponse
    {
        $this->own($request, $shipment);
        if ($shipment->status !== 'requested') {
            return back()->with('error', Shipments::STALE);
        }
        $data = $request->validate([
            'shipped_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$shipment->created_at->toDateString()],
            'carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64'],
            'terminal_ids' => ['required', 'array'], 'terminal_ids.*' => ['integer'],
        ], ['terminal_ids.required' => '出荷する端末を選んでください。'], ['shipped_on' => '発送日', 'carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        if (! $shipments->ship($shipment, array_map('intval', $data['terminal_ids']), $data, $request->user('agent'))) {
            return back()->with('error', Shipments::STALE);
        }

        return redirect()->route('agent.stock.index')->with('status', "{$shipment->merchant->store_name} への出荷を登録しました。加盟店に発送のお知らせをメールで送りました。");
    }

    private function own(Request $request, TerminalShipment $shipment): void
    {
        abort_unless((int) $shipment->agent_id === (int) $request->user('agent')->agent_id, 404);
    }
}
