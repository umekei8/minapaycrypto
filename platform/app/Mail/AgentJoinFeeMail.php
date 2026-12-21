<?php

namespace App\Mail;

use App\Models\AgentJoinFee;
use App\Support\PaymentView;
use App\Support\Portal;
use Illuminate\Support\Facades\URL;

/** 加盟金の請求書の発行, and its payment reminders (step: due_soon, overdue, final; see Services\Agents\JoinFeeDunning). */
class AgentJoinFeeMail extends SystemMail
{
    public const LABEL = '代理店加盟金のご請求';

    public const RECIPIENT = '代理店';

    public function __construct(public AgentJoinFee $fee, public ?string $step = null) {}

    public static function texts(): array
    {
        $subject = '【みなペイ Crypto】加盟金のご請求（{請求番号}）';
        $first = '代理店加盟金の請求書を発行しました。下記の口座へ、支払期限までにお振込みください。請求書は下のボタンからご確認いただけます。';
        $reminder = ['行き違いでお支払い済みの場合は、ご容赦ください。'];
        $reminderSubject = '【みなペイ Crypto】加盟金のお支払いについて（{請求番号}）';

        return [
            'awaiting' => ['label' => '登録前（新規の代理店）', 'subject' => $subject,
                'intro' => [$first, 'ご入金を確認しましたら、代理店管理画面のパスワード設定のご案内をお送りします。'], 'outro' => []],
            'awaiting_merchant' => ['label' => '登録前（加盟店を兼ねる代理店）', 'subject' => $subject,
                'intro' => [$first, 'ご入金を確認しましたら、加盟店管理画面から代理店の機能をご利用いただけるようになります（ご案内をお送りします）。'], 'outro' => []],
            'issued' => ['label' => '登録済みの代理店', 'subject' => $subject,
                'intro' => ['代理店加盟金の請求書を発行しました。下記の口座へ、支払期限までにお振込みください。請求書は代理店管理画面でご確認いただけます。'], 'outro' => []],
            'due_soon' => ['label' => '督促：支払期限の3日前', 'subject' => $reminderSubject,
                'intro' => ['代理店加盟金のお支払期限が近づいています。お支払いがまだの場合は、期限までにお振込みください。'], 'outro' => $reminder],
            'overdue' => ['label' => '督促：支払期限の翌日', 'subject' => $reminderSubject,
                'intro' => ['下記のご請求について、お支払期限までにご入金を確認できておりません。お手数ですが、お振込みをお願いいたします。'], 'outro' => $reminder],
            'final' => ['label' => '督促：支払期限の7日後', 'subject' => $reminderSubject,
                'intro' => ['下記のご請求について、ご入金を確認できておりません。お振込みのご予定を {問い合わせ先} までご連絡ください。',
                    'お支払いの確認ができない状態が続く場合、代理店のご登録を取り消させていただくことがあります。'], 'outro' => $reminder],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '請求番号' => '例：JF-0001', '請求額' => '例：¥110,000', '支払期限' => '例：2026-12-31', '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        if ($this->step) {
            return $this->step;
        }
        if ($this->fee->agent->status !== 'awaiting_fee') {
            return 'issued';
        }

        return $this->fee->agent->merchant_id ? 'awaiting_merchant' : 'awaiting';
    }

    protected function vars(): array
    {
        $f = $this->fee;

        return ['代理店名' => $f->agent->company, '請求番号' => $f->number, '請求額' => PaymentView::yen($f->amount_jpy), '支払期限' => $f->due_on?->format('Y-m-d'),
            '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return $this->fee->agent->company.' 御中';
    }

    protected function rows(): array
    {
        $f = $this->fee;

        return ['請求番号' => $f->number, 'ランク' => $f->rank['code'].' '.$f->rank['name'], 'ご請求金額（税込）' => PaymentView::yen($f->amount_jpy).'（うち消費税 '.PaymentView::yen($f->tax_jpy).'）',
            '支払期限' => $f->due_on->format('Y-m-d'), 'お振込先' => (string) ($f->issuer['bank'] ?? ''),
            'お振込名義' => '名義の前に「'.str_replace('-', '', $f->number).'」を入れてください（例：'.str_replace('-', '', $f->number).' カ）ミナペイ）。振込手数料はご負担ください。'];
    }

    protected function button(): ?array
    {
        // An agent waiting for this payment cannot log in yet: it gets a signed link instead.
        return ['請求書を見る', $this->fee->agent->status === 'awaiting_fee'
            ? URL::temporarySignedRoute('agent.join-fees.signed', now()->addDays(60), ['fee' => $this->fee])
            : Portal::Agent->route('join-fees.show', $this->fee)];
    }
}
