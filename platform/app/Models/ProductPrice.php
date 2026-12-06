<?php

namespace App\Models;

use App\Models\Concerns\EffectiveDated;
use App\Support\Tax;
use Illuminate\Database\Eloquent\Model;

/** Terminal prices and cost, edited by admins. Amounts are entered tax-exclusive. */
class ProductPrice extends Model
{
    use EffectiveDated;

    public const ITEMS = ['merchant_price', 'agent_wholesale', 'unit_cost', 'shipping'];

    protected $guarded = [];

    protected $casts = ['effective_from' => 'date', 'amount_excl_tax' => 'integer', 'tax_rate' => 'decimal:4'];

    public static function for(string $item, $date = null): ?self
    {
        return static::query()->where('item', $item)->inForceOn($date)->first();
    }

    public function taxAmount(): int
    {
        return Tax::of($this->amount_excl_tax, (string) $this->tax_rate);
    }

    public function amountInclTax(): int
    {
        return $this->amount_excl_tax + $this->taxAmount();
    }
}
