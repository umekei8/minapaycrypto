<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\CashbackTier;
use App\Models\MerchantCashback;
use App\Services\Agents\Settlements;
use App\Services\Billing\Cashbacks;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** キャッシュバック (mockup m-cashback / m-cashback-detail). */
class CashbackController extends Controller
{
    public function index(Request $request, Cashbacks $cashbacks): View
    {
        $merchant = $request->user('merchant')->merchant;
        $period = now()->format('Y-m');
        $statements = MerchantCashback::where('merchant_id', $merchant->id)->orderByDesc('period')->get();
        $from = CashbackTier::whereDate('effective_from', '<=', today())->max('effective_from');

        return view('merchant.cashback.index', [
            'portal' => Portal::Merchant, 'merchant' => $merchant, 'period' => $period, 'current' => $cashbacks->forMonth($merchant, $period),
            'statements' => $statements, 'next' => $statements->firstWhere('status', 'unpaid'), 'min' => Cashbacks::minPayout(),
            'tiers' => $from ? CashbackTier::where('effective_from', $from)->orderBy('nth')->get() : collect(),
        ]);
    }

    /** One month: the confirmed statement, or the live estimate for a month not confirmed yet. */
    public function show(Request $request, string $period, Cashbacks $cashbacks): View
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) && $period <= now()->format('Y-m'), 404);
        $merchant = $request->user('merchant')->merchant;
        $statement = MerchantCashback::where('merchant_id', $merchant->id)->where('period', $period)->first();
        $data = $statement ? ['rows' => collect($statement->details), 'count' => $statement->payment_count, 'base' => $statement->base_jpy,
            'amount' => $statement->amount_jpy, 'carried_in' => $statement->carried_in_jpy, 'total' => $statement->total_jpy] : $cashbacks->forMonth($merchant, $period);

        return view('merchant.cashback.show', ['portal' => Portal::Merchant, 'period' => $period, 's' => $statement, 'd' => $data,
            'dueOn' => Settlements::dueOn($period), 'min' => Cashbacks::minPayout()]);
    }
}
