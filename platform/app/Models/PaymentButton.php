<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** HTMLタグ決済: a fixed-price "pay with crypto" button for the merchant's own website. */
class PaymentButton extends Model
{
    public const DISPLAYS = ['modal' => 'モーダル（ページ上に重ねて表示）', 'page' => '新しいページへ移動'];

    protected $guarded = [];

    protected $casts = ['disabled_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public static function newNumber(): string
    {
        do {
            $n = 'btn_'.Str::random(10);
        } while (static::where('number', $n)->exists());

        return $n;
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function url(): string
    {
        return route('pay.button', $this->number);
    }

    public function acceptsPayments(): bool
    {
        return $this->disabled_at === null && $this->merchant->isActive();
    }

    public function badge(): string
    {
        return $this->disabled_at ? '<span class="b">停止中</span>' : '<span class="b ok">有効</span>';
    }

    /** The two lines the merchant pastes into its site. */
    public function code(string $label = '暗号資産で支払う'): string
    {
        return '<script src="'.route('pay.button-js').'" async></script>'."\n"
            .'<button type="button" class="minapay-button" data-button="'.$this->number.'">'.e($label).'</button>';
    }
}
