<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\ExchangeAddress;
use App\Models\MerchantWallet;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
/**
 * 取引所アドレス一覧: the operator's list of known exchange deposit addresses. Merchants registering one get a
 * warning (never a refusal); merchant wallets already on a listed address are shown here.
 */
use Illuminate\View\View;

class ExchangeAddressController extends Controller
{
    private const MAX_IMPORT = 2000;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $list = ExchangeAddress::when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('address', 'like', "%{$q}%")->orWhere('exchange', 'like', "%{$q}%")))
            ->orderBy('exchange')->orderBy('id')->paginate(100)->withQueryString();

        return view('admin.exchange-addresses.index', ['list' => $list, 'q' => $q, 'total' => ExchangeAddress::count(),
            'matches' => $this->matchingWallets(), 'currencies' => $this->currencies(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['address' => Input::token((string) $request->input('address')) ?: null]);
        $data = $request->validate([
            'currency' => ['nullable', Rule::in(array_keys($this->currencies()))],
            'address' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9:]+$/'],
            'exchange' => ['required', 'string', 'max:80'], 'memo' => ['nullable', 'string', 'max:255'],
        ], [], ['currency' => '通貨', 'address' => 'アドレス', 'exchange' => '取引所名', 'memo' => 'メモ']);
        $row = $this->save($data['currency'] ?? null, $data['address'], $data['exchange'], $data['memo'] ?? null, $request);
        AuditLog::record('exchange_address.saved', $request->user('admin'), $row, null, $row->only(['currency', 'address', 'exchange']));

        return redirect()->route('admin.exchange-addresses.index')->with('status', '取引所アドレスを登録しました。');
    }

    /** Bulk paste, one per line: "通貨,アドレス,取引所名[,メモ]" (通貨 may be empty). */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['lines' => ['required', 'string', 'max:400000']], [], ['lines' => '一覧']);
        $currencies = $this->currencies();
        $rows = [];
        foreach (preg_split('/\R/u', trim($request->input('lines'))) as $n => $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            $cols = array_map('trim', str_getcsv($line));
            [$cur, $addr, $name] = array_pad($cols, 3, '');
            $cur = strtoupper($cur);
            if (($cur !== '' && ! isset($currencies[$cur])) || ! preg_match('/^[A-Za-z0-9:]{20,128}$/', $addr) || $name === '' || mb_strlen($name) > 80) {
                throw ValidationException::withMessages(['lines' => ($n + 1).'行目の形式が正しくありません（通貨,アドレス,取引所名[,メモ]）。何も登録していません。']);
            }
            $rows[] = [$cur ?: null, $addr, $name, isset($cols[3]) ? mb_substr($cols[3], 0, 255) : null];
        }
        if (count($rows) > self::MAX_IMPORT) {
            throw ValidationException::withMessages(['lines' => '一度に登録できるのは'.self::MAX_IMPORT.'件までです。']);
        }
        DB::transaction(function () use ($rows, $request) {   // all lines or none
            foreach ($rows as [$cur, $addr, $name, $memo]) {
                $this->save($cur, $addr, $name, $memo, $request);
            }
            AuditLog::record('exchange_address.imported', $request->user('admin'), null, null, ['count' => count($rows)]);
        });

        return redirect()->route('admin.exchange-addresses.index')->with('status', count($rows).'件を登録しました（同じアドレスは上書き）。');
    }

    public function destroy(Request $request, ExchangeAddress $address): RedirectResponse
    {
        $address->delete();
        AuditLog::record('exchange_address.deleted', $request->user('admin'), null, $address->only(['currency', 'address', 'exchange']));

        return redirect()->route('admin.exchange-addresses.index')->with('status', '削除しました。');
    }

    private function save(?string $currency, string $address, string $exchange, ?string $memo, Request $request): ExchangeAddress
    {
        $key = ExchangeAddress::key($address);
        $currency = str_starts_with($key, '0x') ? null : $currency;   // an EVM address is the same on every token

        return ExchangeAddress::updateOrCreate(['address_key' => $key, 'currency' => $currency],
            ['address' => trim($address), 'exchange' => $exchange, 'memo' => $memo, 'created_by' => $request->user('admin')->id]);
    }

    /** Active merchant wallets whose address is on the list. */
    private function matchingWallets()
    {
        $keys = ExchangeAddress::pluck('address_key')->flip();
        if ($keys->isEmpty()) {
            return collect();
        }

        return MerchantWallet::with('merchant:id,code,store_name')->where('status', 'active')->get()
            ->filter(fn ($w) => $keys->has(ExchangeAddress::key($w->address)) && ExchangeAddress::match($w->currency, $w->address))
            ->map(fn ($w) => ['wallet' => $w, 'exchange' => ExchangeAddress::match($w->currency, $w->address)]);
    }

    private function currencies(): array
    {
        return Currency::orderBy('sort')->pluck('name', 'code')->all();
    }
}
