<?php

namespace App\Mail;

use App\Models\MerchantInitialFee;
use App\Support\PaymentView;
use App\Support\Portal;

/** オンライン初期費用の請求書の発行, its payment reminders (due_soon, overdue, final) and the payment confirmation (paid). */
class MerchantInitialFeeMail extends SystemMail
{
    public const LABEL = 'オンライン初期費用のご請求';

    public const RECIPIENT = '加盟店';

    public function __construct(public MerchantInitialFee $fee, public ?string $step = null) {}

    public static function texts(): array
    {
        $subject = '【みなペイ Crypto】オンライン初期費用のご請求（{請求番号}）';
        $reminder = ['行き違いでお支払い済みの場合は、ご容赦ください。'];
        $reminderSubject = '【みなペイ Crypto】オンライン初期費用のお支払いについて（{請求番号}）';

        return [
            'issued' => ['label' => '請求書の発行', 'subject' => $subject,
                'intro' => ['「オンラインのみ」プランのオンライン初期費用の請求書を発行しました。下記の口座へ、支払期限までにお振込みください。請求書は加盟店管理画面でご確認いただけます。',
                    'ご入金を確認しましたら、本番の決済（決済リンク・請求書・HTMLタグ決済・API）をご利用いただけます。それまでの間も、テストモード（テストキー）で連携の確認ができます。'], 'outro' => []],
            'due_soon' => ['label' => '督促：支払期限の3日前', 'subject' => $reminderSubject,
                'intro' => ['オンライン初期費用のお支払期限が近づいています。お支払いがまだの場合は、期限までにお振込みください。'], 'outro' => $reminder],
            'overdue' => ['label' => '督促：支払期限の翌日', 'subject' => $reminderSubject,
                'intro' => ['下記のご請求について、お支払期限までにご入金を確認できておりません。お手数ですが、お振込みをお願いいたします。'], 'outro' => $reminder],
            'final' => ['label' => '督促：支払期限の7日後', 'subject' => $reminderSubject,
                'intro' => ['下記のご請求について、ご入金を確認できておりません。お振込みのご予定を {問い合わせ先} までご連絡ください。'], 'outro' => $reminder],
            'paid' => ['label' => '入金の確認（本番の決済の開始）', 'subject' => '【みなペイ Crypto】オンライン初期費用のご入金を確認しました（{請求番号}）',
                'intro' => ['オンライン初期費用のご入金を確認しました。ありがとうございます。本日から本番の決済をご利用いただけます。',
                    'APIをお使いの場合は、本番キー（sk_live_）に切り替えてご利用ください。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['会社名' => '加盟店の会社名', '加盟店コード' => '例：M-0001', '請求番号' => '例：OF-0001', '請求額' => '例：¥43,780', '支払期限' => '例：2026-12-31',
            '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        return $this->step ?? 'issued';
    }

    protected function vars(): array
    {
        $f = $this->fee;

        return ['会社名' => $f->merchant->company, '加盟店コード' => $f->merchant->code, '請求番号' => $f->number, '請求額' => PaymentView::yen($f->amount_jpy),
            '支払期限' => $f->due_on?->format('Y-m-d'), '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return $this->fee->merchant->company.' 御中';
    }

    protected function rows(): array
    {
        $f = $this->fee;
        if ($this->step === 'paid') {
            return ['請求番号' => $f->number, '加盟店コード' => $f->merchant->code, 'ご入金日' => $f->paid_on?->format('Y-m-d')];
        }

        return ['請求番号' => $f->number, '加盟店コード' => $f->merchant->code, '品目' => 'オンライン初期費用（オンラインのみプラン）',
            'ご請求金額（税込）' => PaymentView::yen($f->amount_jpy).'（うち消費税 '.PaymentView::yen($f->tax_jpy).'）', '支払期限' => $f->due_on->format('Y-m-d'),
            'お振込先' => (string) ($f->issuer['bank'] ?? ''),
            'お振込名義' => '名義の前に「'.$f->transferRef().'」を入れてください（例：'.$f->transferRef().' カ）ミナペイ）。振込手数料はご負担ください。'];
    }

    protected function button(): ?array
    {
        return [$this->step === 'paid' ? '管理画面を開く' : '請求書を見る',
            $this->step === 'paid' ? Portal::Merchant->route('dashboard') : Portal::Merchant->route('initial-fees.show', $this->fee)];
    }
}
