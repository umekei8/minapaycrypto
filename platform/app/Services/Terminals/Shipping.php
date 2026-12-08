<?php

namespace App\Services\Terminals;

use App\Models\ProductPrice;
use App\Models\Setting;
use App\Support\Prefectures;

/**
 * 送料 for terminal orders: one charge per order (one delivery), domestic only. The base is the
 * nationwide flat rate in the price master (item "shipping", tax-exclusive, effective-dated);
 * a prefecture may have its own tax-exclusive amount (setting shipping_by_prefecture), same tax rate.
 */
class Shipping
{
    public const SETTING = 'shipping_by_prefecture';

    /** @return array<string, int> prefecture => amount (tax-exclusive) */
    public function overrides(): array
    {
        $out = [];
        foreach ((array) Setting::get(self::SETTING, []) as $p => $v) {
            if (in_array($p, Prefectures::LIST, true) && is_numeric($v)) {
                $out[$p] = (int) $v;
            }
        }

        return $out;
    }

    /** @return array{label: string, amount: int, tax_rate: string}|null null when the base rate is not set */
    public function for(?string $prefecture): ?array
    {
        $base = ProductPrice::for('shipping');
        if (! $base) {
            return null;
        }
        $own = $prefecture ? ($this->overrides()[$prefecture] ?? null) : null;

        return [
            'label' => $prefecture ? '送料（'.$prefecture.'）' : '送料（全国一律）',
            'amount' => $own ?? $base->amount_excl_tax,
            'tax_rate' => (string) $base->tax_rate,
        ];
    }
}
