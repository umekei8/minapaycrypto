<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ApplicationMail;
use App\Models\AdminUser;
use App\Models\AgentApplication;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Services\Merchants\Onboarding;
use App\Services\Merchants\OnlineFees;
use App\Services\Terminals\Shipments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * 加盟店審査: 1. 書類確認 → 2. 審査（反社・業種） → 3. 契約・アカウント発行.
 * Every step is recorded with who did it; rejection and document requests mail the applicant.
 */
class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), MerchantApplication::STATUS) ? $request->query('status') : null;

        return view('admin.reviews.index', [
            'status' => $status,
            'counts' => MerchantApplication::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'apps' => MerchantApplication::with('agent')->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("case when status in ('documents','incomplete','review','contract') then 0 else 1 end")->orderByDesc('id')
                ->simplePaginate(50)->withQueryString(),
            'admins' => AdminUser::pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, MerchantApplication $application): View
    {
        return view('admin.reviews.show', [
            'a' => $application, 'docs' => $application->documents()->orderBy('id')->get(),
            'logs' => AuditLog::where('subject_type', 'MerchantApplication')->where('subject_id', $application->id)->orderBy('id')->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'canAct' => $request->user('admin')->hasRole('super', 'admin', 'reviewer'),
            'emailTaken' => MerchantUser::where('email', $application->email)->exists(),
            'agentApp' => AgentApplication::where('merchant_application_id', $application->id)->latest('id')->first(),
        ]);
    }

    /** Editable fields of an open application (documents and consent stay as submitted). */
    private const EDITABLE = ['usage', 'business_type', 'company', 'store_name', 'industry', 'representative', 'email', 'phone',
        'postal_code', 'address', 'website', 'monthly_volume', 'terminal_count'];

    public function edit(MerchantApplication $application): View
    {
        abort_unless($application->isOpen(), 409);

        return view('admin.reviews.edit', ['a' => $application]);
    }

    /** Corrects what the applicant typed (e.g. a mistyped or already used e-mail) while the review is open. */
    public function update(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->isOpen(), 409);
        $data = $request->validate([
            'usage' => ['required', Rule::in(array_keys(Merchant::USAGES))],
            'business_type' => ['required', Rule::in(array_keys(Merchant::BUSINESS_TYPES))],
            'company' => ['required', 'string', 'max:100'],
            'store_name' => ['required', 'string', 'max:100'],
            'industry' => ['required', Rule::in(array_keys(Merchant::INDUSTRIES))],
            'representative' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'regex:/^[0-9+\-() ]{10,20}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:200'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'monthly_volume' => ['nullable', Rule::in(array_keys(MerchantApplication::VOLUMES))],
            'terminal_count' => ['nullable', Rule::requiredIf(fn () => $request->input('usage') !== 'online'), 'integer', 'min:1', 'max:50'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], [
            'usage' => 'ご利用方法', 'business_type' => '事業形態', 'company' => '法人名・屋号', 'store_name' => '店舗名', 'industry' => '業種',
            'representative' => '代表者', 'email' => 'メール', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '店舗住所',
            'website' => 'ウェブサイト', 'monthly_volume' => '月間想定決済額', 'terminal_count' => '端末台数', 'reason' => '修正の理由',
        ]);
        $new = array_map(fn ($v) => $v === '' ? null : $v, collect($data)->only(self::EDITABLE)->all()) + array_fill_keys(self::EDITABLE, null);
        $new['email'] = mb_strtolower(trim($new['email']));
        $new['postal_code'] = $new['postal_code'] !== null ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $new['postal_code']) : null;
        $new['terminal_count'] = $new['usage'] === 'online' ? null : (int) $new['terminal_count'];

        $before = $application->only(self::EDITABLE);
        $changed = array_keys(array_filter($new, fn ($v, $k) => (string) $v !== (string) $before[$k], ARRAY_FILTER_USE_BOTH));
        if (! $changed) {
            return redirect()->route('admin.reviews.show', $application)->with('status', '変更はありませんでした。');
        }
        $application->update(array_intersect_key($new, array_flip($changed)));
        // Field names only: the log keeps what was corrected, not the applicant's personal data.
        AuditLog::record('application.edited', $request->user('admin'), $application, null, ['fields' => $changed], $data['reason']);

        return redirect()->route('admin.reviews.show', $application)->with('status', '申込内容を修正しました。');
    }

    public function document(MerchantApplication $application, ApplicationDocument $document): StreamedResponse
    {
        abort_unless($document->merchant_application_id === $application->id && Storage::disk('local')->exists($document->path), 404);
        AuditLog::record('application.document_viewed', request()->user('admin'), $application, null, ['document' => $document->kind]);

        return Storage::disk('local')->response($document->path, $document->original_name,
            ['Content-Type' => $document->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
            $document->mime === 'application/pdf' || str_starts_with($document->mime, 'image/') ? 'inline' : 'attachment');
    }

    /** Step 1: every document accepted → step 2; any returned → ask the applicant to re-submit. */
    public function checkDocuments(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'documents', 409);
        $docs = $application->documents()->get();
        $data = $request->validate([
            'doc' => ['required', 'array'], 'doc.*' => ['required', Rule::in(['accepted', 'returned'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['reason' => '再提出の理由']);
        $returned = $docs->filter(fn ($d) => ($data['doc'][$d->id] ?? null) === 'returned');
        if ($docs->contains(fn ($d) => ! isset($data['doc'][$d->id]))) {
            return back()->withErrors(['doc' => 'すべての書類について、確認済か再提出依頼かを選んでください。']);
        }
        if ($returned->isNotEmpty() && blank($data['reason'] ?? null)) {
            return back()->withInput()->withErrors(['reason' => '再提出をお願いする理由を入力してください（申込者へのメールに載ります）。']);
        }
        DB::transaction(function () use ($docs, $data, $returned, $application, $request) {
            foreach ($docs as $d) {
                $d->update(['status' => $data['doc'][$d->id]]);
            }
            $application->update($returned->isEmpty() ? ['status' => 'review', 'decision_reason' => null]
                : ['status' => 'incomplete', 'decision_reason' => $data['reason']]);
            AuditLog::record($returned->isEmpty() ? 'application.documents_ok' : 'application.documents_returned', $request->user('admin'),
                $application, null, ['returned' => $returned->pluck('kind')->all()], $returned->isEmpty() ? null : $data['reason']);
        });
        if ($returned->isNotEmpty()) {
            $this->mail($application, 'documents', URL::temporarySignedRoute('merchant.apply.documents', now()->addDays(14), ['application' => $application]));

            return back()->with('status', '申込者に書類の再提出をお願いするメールを送りました。');
        }

        return back()->with('status', '書類確認を完了し、ステップ2（審査）へ進めました。');
    }

    /** Step 2: screening and industry check. Only "問題なし" and "取扱可" can go on. */
    public function screen(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'review', 409);
        $data = $request->validate([
            'screening' => ['required', Rule::in(array_keys(MerchantApplication::SCREENING))],
            'industry_check' => ['required', Rule::in(array_keys(MerchantApplication::INDUSTRY_CHECK))],
            'review_memo' => ['nullable', 'string', 'max:2000'],
        ], [], ['screening' => '反社チェック結果', 'industry_check' => '業種判定', 'review_memo' => '審査メモ']);
        $pass = $data['screening'] === 'ok' && $data['industry_check'] === 'ok';
        $application->update($data + ($pass ? ['status' => 'contract'] : []));
        AuditLog::record($pass ? 'application.screened' : 'application.screening_saved', $request->user('admin'), $application, null,
            ['screening' => $data['screening'], 'industry_check' => $data['industry_check']]);

        return back()->with('status', $pass ? '審査を完了し、ステップ3（契約・アカウント発行）へ進めました。'
            : '審査結果を保存しました。「問題なし」「取扱可」でないため、ステップ3へは進めません（必要なら却下してください）。');
    }

    /** Step 3: the merchant is created (active) and the owner gets the password-setup mail. */
    public function approve(Request $request, MerchantApplication $application, Onboarding $onboarding, Shipments $shipments, OnlineFees $onlineFees): RedirectResponse
    {
        abort_unless($application->status === 'contract', 409);
        if (MerchantUser::where('email', $application->email)->exists()) {
            return back()->withErrors(['approve' => 'このメールアドレスは別の加盟店のユーザーで使われています。申込者に別のアドレスを確認し、申込内容を修正してから発行してください。']);
        }
        $attrs = $application->only(['business_type', 'company', 'store_name', 'industry', 'usage', 'representative', 'email', 'phone',
            'postal_code', 'address', 'website', 'agent_id']) + [
                'enabled_currencies' => Currency::where('enabled', true)->where('restricted', false)->orderBy('sort')->pluck('code')->all(),
            ];
        // Proxy entries carry the settings only the admin form asks for (fee payer, currencies, payout account).
        $attrs = array_merge($attrs, array_filter((array) $application->proxy_settings, fn ($v) => $v !== null));
        // オンラインのみ: online fees from today, live payments on hold until the initial fee is paid.
        $attrs += OnlineFees::approvalAttributes($attrs['usage']);
        [$merchant, , $sent] = $onboarding->create($attrs, $application->representative, $application->email, $request->user('admin'),
            ['terms_consent' => ['application' => $application->public_id, 'terms_version_id' => $application->terms_version_id,
                'agreed_at' => $application->terms_agreed_at->toIso8601String()] + ($application->source === 'proxy' ? ['proxy' => true] : [])]);
        $application->update(['status' => 'approved', 'merchant_id' => $merchant->id, 'decided_at' => now()]);
        $initialFee = $merchant->liveBlocked() ? $onlineFees->issue($merchant, $request->user('admin')) : null;
        AuditLog::record('application.approved', $request->user('admin'), $application, null, ['merchant' => $merchant->code]);
        $this->advanceAgentApplications($application, $merchant->id, $request->user('admin'));
        // Terminal users: the referring agent (or the operator) is asked to ship the terminals.
        $shipment = in_array($merchant->usage, ['terminal', 'both'], true)
            ? $shipments->request($merchant, max(1, (int) $application->terminal_count), 'application', $request->user('admin')) : null;

        return redirect()->route('admin.merchants.show', $merchant)->with('status', "{$merchant->code} を発行しました。"
            .($sent ? 'アカウント通知（パスワード設定）のメールを送りました。' : '案内メールを送れませんでした。加盟店詳細から再送してください。')
            .($merchant->liveBlocked() ? ($initialFee ? "オンライン初期費用の請求書（{$initialFee->number}）を発行し、メールで送りました。入金を確認するまで本番の決済は使えません。"
                : 'オンライン初期費用の請求書を発行できませんでした（'.implode(' ', $onlineFees->blockers($merchant)).'）。加盟店詳細から発行してください。') : '')
            .($shipment ? ($shipment->agent_id ? "紹介代理店に端末{$shipment->quantity}台の出荷指示（{$shipment->number}）を出しました。" : "紹介代理店がないため、運営の在庫から出荷してください（出荷指示 {$shipment->number}）。") : ''));
    }

    public function reject(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->isOpen(), 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '却下の理由（社内用）']);
        $application->update(['status' => 'rejected', 'decided_at' => now()]);
        AuditLog::record('application.rejected', $request->user('admin'), $application, null, null, $data['reason']);
        $this->advanceAgentApplications($application, null, $request->user('admin'));
        $this->mail($application, 'rejected');

        return back()->with('status', '申込を却下し、申込者にお知らせのメールを送りました。');
    }

    public function assign(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->isOpen(), 409);   // a finished application keeps its assignee
        $application->update(['assignee_id' => $request->user('admin')->id]);
        AuditLog::record('application.assigned', $request->user('admin'), $application);

        return back()->with('status', '担当者になりました。');
    }

    /**
     * An agent application waiting on this merchant review moves on: approved, it goes to step 3 (contract)
     * with the new merchant; rejected, it is rejected as well (the applicant already got the rejection mail).
     */
    private function advanceAgentApplications(MerchantApplication $application, ?int $merchantId, object $actor): void
    {
        AgentApplication::where('merchant_application_id', $application->id)->where('status', AgentApplication::MERCHANT_REVIEW)->get()
            ->each(function (AgentApplication $agentApp) use ($merchantId, $actor, $application) {
                $agentApp->update($merchantId ? ['status' => 'contract', 'merchant_id' => $merchantId] : ['status' => 'rejected', 'decided_by' => $actor->id, 'decided_at' => now()]);
                AuditLog::record($merchantId ? 'agent_application.merchant_approved' : 'agent_application.rejected', $actor, $agentApp, null,
                    ['merchant_application' => $application->public_id], $merchantId ? null : '加盟店審査で却下');
            });
    }

    private function mail(MerchantApplication $application, string $kind, ?string $url = null): void
    {
        try {
            Mail::to($application->email)->send(new ApplicationMail($application, $kind, $url));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
