<?php

namespace App\Mail;

use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Support\PaymentView;
use App\Support\Portal;

/**
 * Fee invoice notice, and the payment reminders (kind: due_soon, overdue, final; see Services\Billing\Dunning).
 * The bank account is shown only in the portal, not in the mail.
 */
class FeeInvoiceMail extends SystemMail
{
    public const LABEL = 'プラットフォーム利用料のご請求・督促';

    public const RECIPIENT = '加盟店';

    public function __construct(public FeeInvoice $invoice, public string $kind = 'issued') {}

    public static function texts(): array
    {
        $where = 'お振込先と明細は、加盟店管理画面の請求書でご確認ください。';
        $reminder = [$where, '行き違いでお支払い済みの場合は、ご容赦ください。'];

        return [
            'issued' => ['label' => '請求書の発行', 'subject' => '【みなペイ Crypto】{対象月}分 プラットフォーム利用料のご請求（{請求番号}）',
                'intro' => ['{対象月}分のプラットフォーム利用料の請求書を発行しました。'], 'outro' => [$where]],
            'due_soon' => ['label' => '期限前のお知らせ', 'subject' => '【みなペイ Crypto】{対象月}分 プラットフォーム利用料のお支払期限が近づいています（{請求番号}）',
                'intro' => ['{対象月}分のプラットフォーム利用料のお支払期限が近づいています。お支払いがまだの場合は、期限までにお振込みください。'], 'outro' => $reminder],
            'overdue' => ['label' => '期限超過', 'subject' => '【みなペイ Crypto】お支払期限を過ぎています（{対象月}分 プラットフォーム利用料）（{請求番号}）',
                'intro' => ['下記のご請求について、お支払期限までにご入金を確認できておりません。お手数ですが、お振込みをお願いいたします。'], 'outro' => $reminder],
            'final' => ['label' => '最終のお願い', 'subject' => '【みなペイ Crypto】【再送】お支払いのお願い（{対象月}分 プラットフォーム利用料）（{請求番号}）',
                'intro' => ['下記のご請求について、お支払期限を過ぎてもご入金を確認できておりません。至急お振込みをお願いいたします。',
                    '利用料の未納が、お支払期限から2か月続いた場合はサービスのご利用を停止し、3か月続いた場合は強制解約となります。'], 'outro' => $reminder],
        ];
    }

    public static function placeholders(): array
    {
        return ['会社名' => '加盟店の会社名', '加盟店コード' => '例：M-0001', '対象月' => '例：2026年11月', '請求番号' => '例：FI-2026-11-0001',
            '請求額' => '例：¥3,300', '支払期限' => '例：2026-12-31'];
    }

    public function variant(): string
    {
        return in_array($this->kind, ['due_soon', 'overdue', 'final'], true) ? $this->kind : 'issued';
    }

    protected function vars(): array
    {
        $i = $this->invoice;

        return ['会社名' => $i->merchant->company, '加盟店コード' => $i->merchant->code, '対象月' => MonthClose::label($i->period), '請求番号' => $i->number,
            '請求額' => PaymentView::yen($i->total_jpy), '支払期限' => $i->due_on?->format('Y-m-d')];
    }

    protected function greeting(): string
    {
        return $this->invoice->merchant->company.' 御中';
    }

    protected function rows(): array
    {
        $monthly = (int) $this->invoice->online_monthly_jpy;

        return ['請求番号' => $this->invoice->number, '加盟店コード' => $this->invoice->merchant->code,
            'ご請求金額（税込）' => PaymentView::yen($this->invoice->total_jpy)
                .($monthly > 0 ? '（オンライン月額費用 '.PaymentView::yen($monthly).'（税抜）を含みます）' : ''),
            '支払期限' => $this->invoice->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return ['請求書を確認する', Portal::Merchant->route('fee-invoices.show', $this->invoice)];
    }
}
