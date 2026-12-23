<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\ApplicationMail;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\TermsVersion;
use App\Support\IdentityDocuments;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Public merchant application form, and the signed page where an applicant re-submits
 * documents. The form is closed until merchant terms are registered.
 */
class MerchantApplicationController extends Controller
{
    public const FILE_RULE = IdentityDocuments::FILE_RULE;

    private const LABELS = [
        'agent_code' => '紹介者コード', 'usage' => 'ご利用方法', 'business_type' => '法人／個人', 'company' => '会社名・屋号',
        'store_name' => '店舗名', 'industry' => '業種', 'representative' => '代表者名', 'email' => 'メールアドレス', 'phone' => '電話番号',
        'postal_code' => '郵便番号', 'address' => '店舗住所', 'website' => 'ウェブサイト', 'monthly_volume' => '月間の想定決済額',
        'terminal_count' => '端末の台数', 'consent' => '加盟店規約への同意',
    ] + IdentityDocuments::LABELS;

    public function create(Request $request): View
    {
        return view('public.apply', [
            'portal' => Portal::Merchant, 'terms' => TermsVersion::current('merchant'),
            'ref' => preg_match('/^[A-Za-z]-?\d{1,6}$/', (string) $request->query('ref')) ? strtoupper((string) $request->query('ref')) : null,
            'type' => in_array($request->query('type'), ['terminal', 'online'], true) ? $request->query('type') : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $terms = TermsVersion::current('merchant');
        abort_unless($terms, 404);
        if ($request->filled('website_confirm')) {      // honeypot: hidden from people, filled by bots
            return redirect()->route('merchant.apply.done');
        }
        // A double tap (or a resend after a slow upload) of the same form returns the application already received.
        $submission = preg_match('/^[A-Za-z0-9-]{16,40}$/', (string) $request->input('submission_id')) ? (string) $request->input('submission_id') : null;
        if ($submission && ($done = MerchantApplication::where('submission_id', $submission)->value('public_id'))) {
            return redirect()->route('merchant.apply.done')->with('application', $done);
        }
        $data = $request->validate([
            'agent_code' => ['nullable', 'string', 'max:16'],
            'usage' => ['required', Rule::in(['both', 'online'])],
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
            'terminal_count' => ['nullable', 'required_if:usage,both', 'integer', 'min:1', 'max:50'],
            ...IdentityDocuments::rules(),
            'consent' => ['accepted'],
            'consent_read' => ['accepted'],
            'terms_version' => ['required', Rule::in([(string) $terms->id])],
        ], ['consent.accepted' => '加盟店規約に同意してください。', 'terms_version.in' => '規約が更新されました。最新の規約を確認して、もう一度お申し込みください。', 'consent_read.accepted' => '規約を最後までお読みください（規約の枠を一番下までスクロールするか、全文を開いてください）。', 'merchant_terms_read.accepted' => '加盟店規約を最後までお読みください。', 'merchant_terms.accepted' => '加盟店規約への同意が必要です。',
            'phone.regex' => '電話番号は数字とハイフンで入力してください。', 'postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。'], self::LABELS);

        $agentId = null;
        if (! empty($data['agent_code'])) {
            $agentId = Agent::where('code', strtoupper($data['agent_code']))->where('status', 'active')->value('id');
            if (! $agentId) {
                return back()->withInput()->withErrors(['agent_code' => '紹介者コードが見つかりません。コードをご確認ください。紹介者に正しいコードをお問い合わせください。']);
            }
        }

        $stored = [];
        try {
            $app = DB::transaction(function () use ($data, $terms, $agentId, $request, $submission, &$stored) {
                $app = MerchantApplication::create(collect($data)->only(['usage', 'business_type', 'company', 'store_name', 'industry',
                    'representative', 'phone', 'address', 'website', 'monthly_volume'])->all() + [
                        'public_id' => MerchantApplication::nextId(), 'submission_id' => $submission, 'agent_id' => $agentId, 'email' => mb_strtolower(trim($data['email'])),
                        'postal_code' => isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null,
                        'terminal_count' => $data['usage'] === 'both' ? (int) $data['terminal_count'] : null,
                        'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                    ]);
                foreach (array_keys(IdentityDocuments::KINDS) as $kind) {
                    if ($file = $request->file($kind)) {
                        $stored[] = self::storeDocument($app, $kind, $file, $kind === 'registration' ? null : $data['id_type']);
                    }
                }
                AuditLog::record('application.submitted', null, $app, null, ['terms_version' => $terms->version]);

                return $app;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            if ($submission && ($done = MerchantApplication::where('submission_id', $submission)->value('public_id'))) {
                return redirect()->route('merchant.apply.done')->with('application', $done);   // the twin request won the race
            }
            throw $e;
        }
        try {
            Mail::to($app->email)->send(new ApplicationMail($app, 'received'));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('merchant.apply.done')->with('application', $app->public_id);
    }

    public function done(): View
    {
        return view('public.apply-done', ['portal' => Portal::Merchant, 'id' => session('application')]);
    }

    /** Signed link from the "please re-submit" mail: the documents marked returned can be replaced. */
    public function documents(MerchantApplication $application): View
    {
        abort_unless($application->status === 'incomplete', 410);

        return view('public.apply-documents', ['portal' => Portal::Merchant, 'app' => $application,
            'returned' => $application->documents()->where('status', 'returned')->get()]);
    }

    public function resubmit(Request $request, MerchantApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'incomplete', 410);
        $returned = $application->documents()->where('status', 'returned')->get();
        $request->validate($returned->mapWithKeys(fn ($d) => ['doc_'.$d->id => ['required', ...self::FILE_RULE]])->all(), [],
            $returned->mapWithKeys(fn ($d) => ['doc_'.$d->id => $d->label()])->all());
        DB::transaction(function () use ($request, $application, $returned) {
            foreach ($returned as $d) {
                $old = $d->path;
                $file = $request->file('doc_'.$d->id);
                $d->update(['path' => $file->store("applications/{$application->public_id}", 'local'), 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                    'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(), 'status' => 'pending']);
                Storage::disk('local')->delete($old);
            }
            $application->update(['status' => 'documents']);
            AuditLog::record('application.resubmitted', null, $application, null, ['documents' => $returned->pluck('kind')->all()]);
        });

        return redirect()->route('merchant.apply.done')->with('application', $application->public_id)->with('resubmitted', true);
    }

    public static function storeDocument(MerchantApplication $app, string $kind, UploadedFile $file, ?string $idType = null): string
    {
        $path = $file->store("applications/{$app->public_id}", 'local');
        $app->documents()->create(['kind' => $kind, 'id_type' => $idType, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize()]);

        return $path;
    }
}
