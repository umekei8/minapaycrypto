<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\CashbackTier;
use App\Models\FeeRate;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\TaxRate;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 料率・ランクマスタ. Values are effective-dated: a change is a new row that starts on a
 * future date, so payments, invoices and rewards already calculated never change.
 * Only rows not yet in force can be deleted. Agent ranks and cashback are shown only for now.
 */
class MasterController extends Controller
{
    public const PRICE_ITEMS = ['merchant_price' => '加盟店向け販売価格', 'agent_wholesale' => '代理店への卸価格', 'unit_cost' => '仕入原価', 'shipping' => '送料（1台あたり）'];

    public function index(Request $request): View
    {
        return view('admin.masters.index', [
            'fees' => FeeRate::orderByDesc('effective_from')->get(), 'feeNow' => FeeRate::inForce(),
            'taxes' => TaxRate::orderByDesc('effective_from')->get(), 'taxNow' => TaxRate::inForce(),
            'prices' => ProductPrice::orderBy('item')->orderByDesc('effective_from')->get()->groupBy('item'),
            'ranks' => AgentRank::orderBy('sort')->get(), 'tiers' => CashbackTier::query()->inForceOn()->get()->unique('nth')->sortBy('nth'),
            'minPayout' => (int) Setting::get('cashback_min_payout', 0),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $tomorrow = today()->addDay()->toDateString();
        $base = ['effective_from' => ['required', 'date', 'after_or_equal:'.$tomorrow]];
        $labels = ['effective_from' => '適用開始日', 'percent' => '料率', 'amount' => '金額（税抜）', 'item' => '項目', 'tax_percent' => '消費税率'];
        $messages = ['effective_from.after_or_equal' => '適用開始日は明日以降の日付にしてください（すでに計算した決済・請求を変えないため）。'];
        [$model, $attrs] = match ($kind) {
            'fee' => [FeeRate::class, fn ($d) => ['rate' => $this->ratio($d['percent'])]],
            'tax' => [TaxRate::class, fn ($d) => ['rate' => $this->ratio($d['percent'], 4)]],
            'price' => [ProductPrice::class, fn ($d) => ['item' => $d['item'], 'amount_excl_tax' => (int) $d['amount'], 'tax_rate' => $this->ratio($d['tax_percent'], 4)]],
            default => abort(404),
        };
        $rules = $base + match ($kind) {
            'fee' => ['percent' => ['required', 'decimal:0,4', 'min:0', 'max:30']],
            'tax' => ['percent' => ['required', 'decimal:0,2', 'min:0', 'max:30']],
            'price' => ['item' => ['required', Rule::in(array_keys(self::PRICE_ITEMS))], 'amount' => ['required', 'integer', 'min:0', 'max:100000000'],
                'tax_percent' => ['required', Rule::in(['10', '8', '0'])]],
        };
        $data = $request->validateWithBag($kind, $rules, $messages, $labels);
        $values = $attrs($data);
        $key = ['effective_from' => $data['effective_from']] + ($kind === 'price' ? ['item' => $data['item']] : []);
        $row = $model::query()->whereDate('effective_from', $data['effective_from'])->when($kind === 'price', fn ($q) => $q->where('item', $data['item']))->first();
        $before = $row?->only(array_keys($values));
        $row = $row ? tap($row)->update($values) : $model::create($key + $values);
        AuditLog::record("master.{$kind}_saved", $request->user('admin'), $row, $before, $values + ['effective_from' => $data['effective_from']]);

        return redirect()->route('admin.masters.index')->with('status', "{$data['effective_from']} から適用する値を保存しました。");
    }

    public function destroy(Request $request, string $kind, int $id): RedirectResponse
    {
        $model = ['fee' => FeeRate::class, 'tax' => TaxRate::class, 'price' => ProductPrice::class][$kind] ?? abort(404);
        /** @var Model $row */
        $row = $model::findOrFail($id);
        abort_unless($row->effective_from->isFuture(), 409, 'A value in force cannot be deleted.');
        $row->delete();
        AuditLog::record("master.{$kind}_deleted", $request->user('admin'), $row, $row->toArray());

        return redirect()->route('admin.masters.index')->with('status', '適用前の値を削除しました。');
    }

    private function ratio(string $percent, int $scale = 6): string
    {
        return (string) BigDecimal::of($percent)->dividedBy(100, $scale);
    }
}
