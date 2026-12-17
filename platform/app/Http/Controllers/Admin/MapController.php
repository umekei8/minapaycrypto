<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Services\Marketing\LiveMap;
use App\Support\Csv;
use App\Support\PaymentView;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** マーケティング（Live MAP）: where completed payments happen, by the merchants' registered prefecture. */
class MapController extends Controller
{
    public function index(Request $request, LiveMap $map): View
    {
        $f = $this->filters($request);

        return view('admin.map.index', $f + ['geo' => $map->geo(), 's' => $map->summary($map->payments(...array_values($f)), $f['period'])]);
    }

    public function csv(Request $request, LiveMap $map): StreamedResponse
    {
        $f = $this->filters($request);
        $rows = $map->payments(...array_values($f));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            Csv::put($out, ['完了日時', '決済ID', '加盟店コード', '店舗名', '都道府県', '業種', 'チャネル', '通貨', '受取数量', '請求額（円）']);
            foreach ($rows as $r) {
                Csv::put($out, [$r->confirmed_at->format('Y-m-d H:i:s'), $r->public_id, $r->merchant_code, $r->store_name, $r->prefecture,
                    Merchant::INDUSTRIES[$r->industry] ?? $r->industry, PaymentView::CHANNEL[$r->channel] ?? $r->channel, $r->currency,
                    PaymentView::amount($r->received_amount, $r->currency), $r->total_jpy]);
            }
            fclose($out);
        }, 'livemap-'.$f['period'].'-'.now()->format('YmdHi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{period: string, currency: ?string, industry: ?string} */
    private function filters(Request $request): array
    {
        $p = $request->query('period');
        $c = $request->query('currency');
        $i = $request->query('industry');

        return [
            'period' => is_string($p) && isset(LiveMap::PERIODS[$p]) ? $p : 'hour',
            'currency' => in_array($c, PaymentView::COINS, true) ? $c : null,
            'industry' => is_string($i) && isset(Merchant::INDUSTRIES[$i]) ? $i : null,
        ];
    }
}
