<?php

namespace App\Models;

use App\Services\Locations\Geocoder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Merchant extends Model
{
    protected $guarded = [];

    public const BUSINESS_TYPES = ['corp' => '法人', 'sole' => '個人事業主'];

    public const INDUSTRIES = ['food' => '飲食', 'retail' => '小売', 'lodging' => '宿泊', 'beauty' => '美容', 'ec' => 'EC', 'service' => 'サービス', 'other' => 'その他'];

    public const USAGES = ['both' => '端末＋オンライン', 'terminal' => '端末のみ', 'online' => 'オンラインのみ'];

    public const PAYMENT_MODES = ['speed' => 'スピード', 'normal' => 'ノーマル', 'security' => 'セキュリティ'];

    public const FEE_PAYERS = ['merchant' => '加盟店', 'customer' => 'お客様'];

    /** Same defaults as the migration. */
    protected $attributes = ['status' => 'active', 'payment_mode' => 'normal', 'fee_payer' => 'merchant', 'notify_level' => 'confirmed'];

    /** 通知するイベント: level => [label, events] (alerts always go out). */
    public const NOTIFY_LEVELS = ['all' => ['すべて（送金の受付・完了・アラート）', ['detected', 'confirmed']], 'confirmed' => ['完了・アラートのみ', ['confirmed']], 'alerts' => ['アラートのみ', []]];

    public function notifyEmail(): ?string
    {
        return $this->notify_email ?: $this->email;
    }

    public function notifies(string $event): bool
    {
        return in_array($event, self::NOTIFY_LEVELS[$this->notify_level][1] ?? [], true);
    }

    protected $casts = ['enabled_currencies' => 'array', 'allowed_currencies' => 'array', 'bank_account' => 'encrypted:array', 'map_listed' => 'boolean',
        'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'location_checked_at' => 'datetime',
        'online_fees_from' => 'date', 'online_fees_until' => 'date', 'online_initial_fee_pending' => 'boolean', 'nonpayment_suspended_at' => 'datetime', 'terminated_at' => 'datetime'];

    protected static function booted(): void
    {
        // A new or changed address: the prefecture follows it, and the coordinates are looked up again
        // in the background (App\Services\Locations\Geocoder, scheduled).
        static::saving(function (Merchant $m) {
            if ($m->isDirty('address')) {
                $m->prefecture = Geocoder::prefecture($m->address);
                if (! $m->isDirty('latitude')) {
                    $m->forceFill(['latitude' => null, 'longitude' => null, 'location_source' => null, 'location_checked_at' => null]);
                }
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(MerchantUser::class);
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    /** Online payments (links, invoices, tags, API) are for merchants that applied for them. */
    public function usesOnline(): bool
    {
        return in_array($this->usage, ['online', 'both'], true);
    }

    /**
     * Live online payments (API, links, invoices, buttons, live webhooks) wait for the オンライン初期費用 to be paid
     * (App\Services\Merchants\OnlineFees). Test mode and terminal payments are not affected.
     */
    public function liveBlocked(): bool
    {
        return (bool) $this->online_initial_fee_pending;
    }

    /** Whether the online-only monthly fee is charged for a month (YYYY-MM): the plan is in effect on any day of it. */
    public function onlineFeesApplyIn(string $period): bool
    {
        if (! $this->online_fees_from) {
            return false;
        }
        $start = Carbon::parse($period.'-01');

        return $this->online_fees_from->lt($start->copy()->addMonthNoOverflow())
            && (! $this->online_fees_until || $this->online_fees_until->gte($start));
    }

    public function initialFees(): HasMany
    {
        return $this->hasMany(MerchantInitialFee::class);
    }

    /** The seal image as a data: URI, so invoice pages need no public file URL. */
    public function sealDataUri(): ?string
    {
        if (! $this->seal_path || ! Storage::disk('local')->exists($this->seal_path)) {
            return null;
        }
        $mime = str_ends_with($this->seal_path, '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($this->seal_path));
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(MerchantWallet::class);
    }

    /** Next free code: M-0001, M-0002, … (call inside a transaction). */
    public static function nextCode(): string
    {
        $max = static::where('code', 'like', 'M-%')->lockForUpdate()->pluck('code')
            ->map(fn ($c) => (int) substr($c, 2))->max() ?? 0;

        return sprintf('M-%04d', $max + 1);
    }

    public const STATUS = ['active' => ['稼働中', 'ok'], 'suspended' => ['停止中', 'r'], 'terminated' => ['解約', 'r']];

    public function statusBadge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
