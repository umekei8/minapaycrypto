<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\MonthClose;
use App\Models\Setting;
use App\Services\Payments\Alerts;
use App\Services\Rates\RateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 為替レート管理: each source's latest rate, the average used, the markup and the spread limit. */
class RateController extends Controller
{
    public function index(Request $request, RateService $rates): View
    {
        $rows = Currency::where('enabled', true)->orderBy('sort')->get()->map(function (Currency $c) use ($rates) {
            $fixed = config('rates.fixed')[$c->code] ?? null;
            $fresh = $fixed === null ? $rates->fresh($c->code) : collect();

            return ['code' => $c->code, 'fixed' => $fixed, 'sources' => $fresh->keyBy('source'), 'current' => $rates->current($c->code),
                'spread' => RateService::spreadPercent($fresh)];
        });

        return view('admin.rates.index', [
            'rows' => $rows, 'sources' => ['coingecko' => 'CoinGecko', 'coinmarketcap' => 'CoinMarketCap', 'bitflyer' => 'bitFlyer'],
            'markup' => (string) Setting::get('rate_markup_percent', '0'), 'maxSpread' => RateService::maxSpreadPercent(),
            'closes' => MonthClose::orderByDesc('period')->limit(12)->get(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
            'canFetch' => $request->user('admin')->hasRole('super', 'admin', 'accounting'),
        ]);
    }

    public function refresh(RateService $rates, Alerts $alerts): RedirectResponse
    {
        $n = $rates->refresh();
        $rates->checkSpreads($alerts);

        return back()->with('status', $n ? 'レートを取得しました。' : 'レートを取得できませんでした（取得元に接続できません）。');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rate_markup_percent' => ['required', 'decimal:0,2', 'min:0', 'max:10'],
            'rate_max_spread_percent' => ['required', 'decimal:0,2', 'min:0.1', 'max:20'],
        ], [], ['rate_markup_percent' => 'レートの上乗せ', 'rate_max_spread_percent' => '取得元の差の上限']);
        $before = ['rate_markup_percent' => (string) Setting::get('rate_markup_percent', '0'), 'rate_max_spread_percent' => RateService::maxSpreadPercent()];
        foreach ($data as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => (string) $v]);
        }
        AuditLog::record('settings.rates', $request->user('admin'), null, $before, array_map('strval', $data));

        return back()->with('status', '保存しました。これから作成する決済に適用されます。');
    }
}
