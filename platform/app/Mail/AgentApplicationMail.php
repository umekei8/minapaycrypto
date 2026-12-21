<?php

namespace App\Mail;

use App\Models\AgentApplication;
use App\Services\Agents\JoinFees;
use App\Services\Billing\FeeBilling;
use App\Support\PaymentView;

/** Mails to an agent applicant: received, documents requested again, rejected (approval sends the password-setup mail instead). */
class AgentApplicationMail extends SystemMail
{
    public const LABEL = '代理店申込の受付・審査結果';

    public const RECIPIENT = '申込者';

    public function __construct(public AgentApplication $app, public string $kind, public ?string $url = null) {}

    public static function texts(): array
    {
        $received = ['お心当たりのない場合は、このメールを破棄してください。'];

        return [
            'received' => ['label' => '受付（新規のお申込み）', 'subject' => '【みなペイ Crypto】代理店お申込みを受け付けました（{申込ID}）',
                'intro' => ['みなペイ Crypto 代理店のお申込みを受け付けました。代理店のご登録にあわせて加盟店審査（本人確認書類の確認・反社会的勢力の確認・事業内容の確認）を行い、結果をメールでお知らせします。加盟店審査の後、加盟店管理画面のご案内をお送りし、代理店の機能もそこからご利用いただけます。'],
                'outro' => $received],
            'received_merchant' => ['label' => '受付（加盟店からのお申込み）', 'subject' => '【みなペイ Crypto】代理店お申込みを受け付けました（{申込ID}）',
                'intro' => ['みなペイ Crypto 代理店のお申込みを受け付けました。ご登録済みの加盟店情報をもとに審査を行い、結果をメールでお知らせします。'],
                'outro' => $received],
            'documents' => ['label' => '書類の再提出依頼', 'subject' => '【みなペイ Crypto】書類の再提出のお願い（{申込ID}）',
                'intro' => ['お申込みいただいた書類について、再提出をお願いします。下のボタンのページから、該当する書類をアップロードしてください。'],
                'outro' => ['このページは14日間有効です。期限が切れた場合は、申込IDを添えて {問い合わせ先} までお問い合わせください。']],
            'rejected' => ['label' => '審査の結果（お断り）', 'subject' => '【みなペイ Crypto】代理店お申込みの審査結果について（{申込ID}）',
                'intro' => ['お申込みいただいた件について審査いたしましたが、誠に恐れ入りますが、今回はお申込みをお受けできないこととなりました。'],
                'outro' => ['審査の内容についてのお問い合わせにはお答えできかねます。ご了承ください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['申込ID' => '例：AR-1001', '会社名' => '申込者の会社名・屋号', '代表者名' => '申込者の代表者名', '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        return match ($this->kind) {
            'received' => $this->app->source === 'merchant' ? 'received_merchant' : 'received',
            'documents' => 'documents',
            default => 'rejected',
        };
    }

    protected function vars(): array
    {
        return ['申込ID' => $this->app->public_id, '会社名' => $this->app->company, '代表者名' => $this->app->representative,
            '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return $this->app->representative.' 様';
    }

    protected function rows(): array
    {
        return ['申込ID' => $this->app->public_id, '会社名・屋号' => $this->app->company] + $this->joinFeeRows()
            + ($this->kind === 'documents' && $this->app->decision_reason ? ['理由' => $this->app->decision_reason] : []);
    }

    /** On receipt: the join fee of the rank applied for, and how it is billed (the rank is decided by the review). */
    private function joinFeeRows(): array
    {
        $rank = $this->kind === 'received' ? $this->app->rank : null;
        if (! $rank) {
            return [];
        }
        $fee = (int) ($rank->termsOn()?->join_fee ?? 0);

        return ['希望ランク' => $rank->code.' '.$rank->name, '加盟金（税込）' => PaymentView::yen($fee)]
            + ($fee > 0 ? array_filter(['加盟金のお支払い' => '審査で承認されたランクの加盟金の請求書をメールでお送りします。発行日から'.JoinFees::DUE_DAYS.'日以内に、請求書記載の口座へお振込みください。ご入金の確認後に代理店の機能をご利用いただけます。',
                'お振込先' => trim((string) (app(FeeBilling::class)->issuer()['bank'] ?? ''))]) : []);
    }

    protected function button(): ?array
    {
        return $this->kind === 'documents' && $this->url ? ['書類を再提出する', $this->url] : null;
    }
}
