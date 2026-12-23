<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentRank;
use App\Models\AgentRankTerm;
use App\Models\AuditLog;
use App\Models\CashbackTier;
use App\Models\FeeRate;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Terminals\Shipping;
use App\Support\Prefectures;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 料率・ランクマスタ. Values are effective-dated: a change is a new row that starts on a
 * future date, so payments, invoices and rewards already calculated never change.
 * Only rows not yet in force can be deleted. Cashback tiers are a set per start date, which must be the 1st of a
 * month because the tiers count the payments of a month.
 * Agent amounts (join fee, monthly fee, terminal reward) are all entered tax-inclusive (owner, 2026-12).
 */
class MasterController extends Controller
{
    public const PRICE_ITEMS = ['merchant_price' => '加盟店向け販売価格', 'agent_wholesale' => '代理店への卸価格', 'unit_cost' => '仕入原価', 'shipping' => '送料（全国一律・1配送あたり）',
        'online_initial_fee' => 'オンラインのみプランの初期費用', 'online_monthly_fee' => 'オンラインのみプランの月額費用'];

    public function index(Request $request): View
    {
        return view('admin.masters.index', [
            'fees' => FeeRate::orderByDesc('effective_from')->get(), 'feeNow' => FeeRate::inForce(),
            'taxes' => TaxRate::orderByDesc('effective_from')->get(), 'taxNow' => TaxRate::inForce(),
            'prices' => ProductPrice::orderBy('item')->orderByDesc('effective_from')->get()->groupBy('item'),
            'ranks' => AgentRank::orderBy('sort')->get(),
            'rankTerms' => AgentRankTerm::orderByDesc('effective_from')->get()->groupBy('agent_rank_id'), 'tierSets' => CashbackTier::orderByDesc('effective_from')->orderBy('nth')->get()->groupBy(fn ($t) => $t->effective_from->toDateString()),
            'tierNow' => CashbackTier::whereDate('effective_from', '<=', today())->max('effective_from'),
            'minPayout' => (int) Setting::get('cashback_min_payout', 0),
            'shipBase' => ProductPrice::for('shipping'), 'shipOwn' => app(Shipping::class)->overrides(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $tomorrow = today()->addDay()->toDateString();
        $base = ['effective_from' => ['required', 'date', 'after_or_equal:'.$tomorrow]];
        $labels = ['effective_from' => '適用開始日', 'percent' => '料率', 'amount' => '金額（税抜）', 'item' => '項目', 'tax_percent' => '消費税率',
            'agent_rank_id' => 'ランク', 'join_fee' => '加盟金（税込）', 'monthly_fee' => '月額費用（税込）', 'terminal_reward' => '端末販売報酬（税込）',
            'continuing_percent' => '継続報酬の料率', 'referral_percent' => '紹介報酬の料率'];
        $messages = ['effective_from.after_or_equal' => '適用開始日は明日以降の日付にしてください（すでに計算した決済・請求を変えないため）。'];
        [$model, $attrs] = match ($kind) {
            'fee' => [FeeRate::class, fn ($d) => ['rate' => $this->ratio($d['percent'])]],
            'tax' => [TaxRate::class, fn ($d) => ['rate' => $this->ratio($d['percent'], 4)]],
            'price' => [ProductPrice::class, fn ($d) => ['item' => $d['item'], 'amount_excl_tax' => (int) $d['amount'], 'tax_rate' => $this->ratio($d['tax_percent'], 4)]],
            'rank' => [AgentRankTerm::class, fn ($d) => ['join_fee' => (int) $d['join_fee'], 'monthly_fee' => (int) $d['monthly_fee'],
                'terminal_reward' => (int) $d['terminal_reward'], 'continuing_rate' => $this->ratio($d['continuing_percent']), 'referral_rate' => $this->ratio($d['referral_percent'])]],
            default => abort(404),
        };
        $rules = $base + match ($kind) {
            'fee' => ['percent' => ['required', 'decimal:0,4', 'min:0', 'max:30']],
            'tax' => ['percent' => ['required', 'decimal:0,2', 'min:0', 'max:30']],
            'price' => ['item' => ['required', Rule::in(array_keys(self::PRICE_ITEMS))], 'amount' => ['required', 'integer', 'min:0', 'max:100000000'],
                'tax_percent' => ['required', Rule::in(['10', '8', '0'])]],
            'rank' => ['agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id')],
                'join_fee' => ['required', 'integer', 'min:0', 'max:100000000'], 'monthly_fee' => ['required', 'integer', 'min:0', 'max:10000000'],
                'terminal_reward' => ['required', 'integer', 'min:0', 'max:10000000'],
                'continuing_percent' => ['required', 'decimal:0,4', 'min:0', 'max:50'], 'referral_percent' => ['required', 'decimal:0,4', 'min:0', 'max:50']],
        };
        $data = $request->validateWithBag($kind, $rules, $messages, $labels);
        $values = $attrs($data);
        $scope = match ($kind) {
            'price' => ['item' => $data['item']],
            'rank' => ['agent_rank_id' => (int) $data['agent_rank_id']],
            default => [],
        };
        $key = ['effective_from' => $data['effective_from']] + $scope;
        $row = $model::query()->whereDate('effective_from', $data['effective_from'])->where($scope)->first();
        $before = $row?->only(array_keys($values));
        $row = $row ? tap($row)->update($values) : $model::create($key + $values);
        AuditLog::record("master.{$kind}_saved", $request->user('admin'), $row, $before, $values + ['effective_from' => $data['effective_from']]);

        return redirect()->route('admin.masters.index')->with('status', "{$data['effective_from']} から適用する値を保存しました。");
    }

    /** A new set of cashback tiers from the 1st of a future month; saving the same date again replaces that set. */
    public function cashbackTiers(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('cashback', [
            'effective_from' => ['required', 'date', 'after_or_equal:'.today()->addDay()->toDateString(), function ($attr, $v, $fail) {
                if (strtotime($v) !== false && date('j', strtotime($v)) !== '1') {
                    $fail('適用開始日は月の初日（1日）にしてください（キャッシュバックは月内の決済回数で計算するため）。');
                }
            }],
            'tiers' => ['required', 'array', 'max:10'],
            'tiers.*.nth' => ['nullable', 'integer', 'min:1', 'max:255', 'distinct'],
            'tiers.*.percent' => ['nullable', 'required_with:tiers.*.nth', 'decimal:0,4', 'min:0', 'max:10'],
        ], ['effective_from.after_or_equal' => '適用開始日は明日以降の日付にしてください（すでに計算したキャッシュバックを変えないため）。'],
            ['effective_from' => '適用開始日', 'tiers.*.nth' => '決済回数目', 'tiers.*.percent' => '料率']);
        $tiers = collect($data['tiers'])->filter(fn ($t) => ($t['nth'] ?? '') !== '' && $t['nth'] !== null)
            ->map(fn ($t) => ['nth' => (int) $t['nth'], 'rate' => $this->ratio((string) $t['percent'])])->sortBy('nth')->values();
        if (($tiers->first()['nth'] ?? null) !== 1) {
            return back()->withInput()->withErrors(['tiers' => '1回目の料率を入力してください。'], 'cashback');
        }
        $date = $data['effective_from'];
        $before = CashbackTier::whereDate('effective_from', $date)->orderBy('nth')->get(['nth', 'rate'])->toArray();
        DB::transaction(function () use ($date, $tiers) {
            CashbackTier::whereDate('effective_from', $date)->delete();
            foreach ($tiers as $t) {
                CashbackTier::create($t + ['effective_from' => $date]);
            }
        });
        AuditLog::record('master.cashback_saved', $request->user('admin'), null, $before ?: null, ['effective_from' => $date, 'tiers' => $tiers->all()]);

        return redirect()->route('admin.masters.index')->with('status', "{$date} から適用するキャッシュバックの料率を保存しました。");
    }

    public function destroyCashbackTiers(Request $request, string $date): RedirectResponse
    {
        $rows = CashbackTier::whereDate('effective_from', $date)->get();
        abort_if($rows->isEmpty(), 404);
        abort_unless($rows->first()->effective_from->isFuture(), 409, 'A value in force cannot be deleted.');
        CashbackTier::whereDate('effective_from', $date)->delete();
        AuditLog::record('master.cashback_deleted', $request->user('admin'), null, ['effective_from' => $date, 'tiers' => $rows->map->only(['nth', 'rate'])->all()]);

        return redirect()->route('admin.masters.index')->with('status', '適用前のキャッシュバックの料率を削除しました。');
    }

    /** Minimum payout: a month's total under it is carried over. Used from the next month confirmed. */
    public function cashbackMinPayout(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('minpay', ['min_payout' => ['required', 'integer', 'min:0', 'max:1000000']], [], ['min_payout' => '最低振込額']);
        $before = (int) Setting::get('cashback_min_payout', 0);
        Setting::updateOrCreate(['key' => 'cashback_min_payout'], ['value' => (int) $data['min_payout']]);
        AuditLog::record('master.cashback_min_payout_saved', $request->user('admin'), null, ['min_payout' => $before], ['min_payout' => (int) $data['min_payout']]);

        return redirect()->route('admin.masters.index')->with('status', 'キャッシュバックの最低振込額を保存しました（次に確定する月から使います）。');
    }

    /** Whether a rank takes new agents (application forms and approval). Existing agents keep their rank. */
    public function rankApplications(Request $request, AgentRank $rank): RedirectResponse
    {
        $open = $request->boolean('accepts_applications');
        abort_if(! $open && AgentRank::open()->whereKeyNot($rank->id)->doesntExist(), 409);
        $before = $rank->accepts_applications;
        $rank->update(['accepts_applications' => $open]);
        AuditLog::record('master.rank_applications', $request->user('admin'), null, ['rank' => $rank->code, 'accepts_applications' => $before], ['rank' => $rank->code, 'accepts_applications' => $open]);

        return redirect()->route('admin.masters.index')->with('status', "{$rank->code} {$rank->name}の新規申込を".($open ? '受け付けるようにしました。' : '終了しました（既存の代理店はそのままです）。'));
    }

    /** 送料の地域設定: a tax-exclusive amount per prefecture (blank = the nationwide rate). Applies to orders placed from now on. */
    public function shippingPrefectures(Request $request): RedirectResponse
    {
        $data = $request->validate(['ship' => ['nullable', 'array'], 'ship.*' => ['nullable', 'integer', 'min:0', 'max:1000000']], [], ['ship.*' => '送料']);
        $values = [];
        foreach (Prefectures::LIST as $i => $p) {
            $v = $data['ship'][$i] ?? null;
            if ($v !== null && $v !== '') {
                $values[$p] = (int) $v;
            }
        }
        $before = app(Shipping::class)->overrides();
        Setting::updateOrCreate(['key' => Shipping::SETTING], ['value' => $values]);
        AuditLog::record('master.shipping_prefectures_saved', $request->user('admin'), null, $before ?: null, $values ?: null);

        return redirect()->route('admin.masters.index')->with('status', '送料の地域設定を保存しました（これからの注文に適用します）。');
    }

    public function destroy(Request $request, string $kind, int $id): RedirectResponse
    {
        $model = ['fee' => FeeRate::class, 'tax' => TaxRate::class, 'price' => ProductPrice::class, 'rank' => AgentRankTerm::class][$kind] ?? abort(404);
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
