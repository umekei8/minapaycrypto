<?php

namespace App\Models;

use App\Support\PaymentView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 代理店精算: the confirmed rewards of one agent for one month. */
class AgentSettlement extends Model
{
    public const KIND = ['payout' => '支払通知書', 'invoice' => '請求書', 'none' => '精算なし'];

    protected $guarded = [];

    protected $casts = ['rank' => 'array', 'details' => 'array', 'issuer' => 'array', 'bank' => 'encrypted:array',
        'issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date', 'notified_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function rewards(): int
    {
        return $this->terminal_amount + $this->continuing_amount + $this->referral_amount;
    }

    /** Amount paid to the agent (payout) or asked from it (invoice). */
    public function amount(): int
    {
        return abs($this->net);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    public function badge(): string
    {
        [$label, $class] = match (true) {
            $this->kind === 'none' => ['精算なし', ''],
            $this->status === 'paid' => [$this->kind === 'payout' ? '支払済' : '入金済', 'ok'],
            $this->isOverdue() => ['期限超過', 'r'],
            default => [$this->kind === 'payout' ? '支払予定' : '入金待ち', 'w'],
        };

        return '<span class="b '.$class.'">'.e($label).'</span>';
    }

    /** "−¥1,800" for an invoice, "¥121,400" for a payout. */
    public function netText(): string
    {
        return ($this->net < 0 ? '−' : '').PaymentView::yen(abs($this->net));
    }

    public static function nextNumber(string $period): string
    {
        $prefix = 'PN-'.substr(str_replace('-', '', $period), 2).'-';
        $last = static::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.sprintf('%04d', $last ? ((int) substr($last, -4)) + 1 : 1);
    }
}
