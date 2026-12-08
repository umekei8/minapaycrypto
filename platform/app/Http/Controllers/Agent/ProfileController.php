<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\MerchantApplicationController;
use App\Models\AgentChangeRequest as Change;
use App\Models\AuditLog;
use App\Support\BankAccount;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * 代理店情報 (mockup g-profile / g-profile-edit): the registered details (read-only) and change requests,
 * applied after an operator approves them. One open request at a time; owners only.
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $agent = $request->user('agent')->agent->load('rank', 'referrer');

        return view('agent.profile', [
            'portal' => Portal::Agent, 'a' => $agent, 'term' => $agent->rank->termsOn(),
            'pending' => Change::where('agent_id', $agent->id)->where('status', 'pending')->first(),
            'history' => Change::where('agent_id', $agent->id)->orderByDesc('id')->limit(30)->get(),
            'isOwner' => $request->user('agent')->role === 'owner',
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $this->ownerOnly($request);
        $agent = $request->user('agent')->agent;
        if ($this->hasPending($agent->id)) {
            return redirect()->route('agent.profile')->withErrors(['change' => '申請中の変更があります。運営の確認が終わるか、申請を取り消してから申請してください。']);
        }

        return view('agent.profile-form', ['portal' => Portal::Agent, 'a' => $agent]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        $user = $request->user('agent');
        $agent = $user->agent;
        abort_if($this->hasPending($agent->id), 409);
        if ($request->filled('invoice_registration_number')) {
            $request->merge(['invoice_registration_number' => strtoupper(mb_convert_kana(trim((string) $request->input('invoice_registration_number')), 'a'))]);
        }
        $data = $request->validate([
            'company' => ['required', 'string', 'max:255'],
            'representative' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:255'],
            'invoice_registration_number' => ['nullable', 'regex:/^T\d{13}$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'document' => ['nullable', ...MerchantApplicationController::FILE_RULE],
            'change_bank' => ['nullable', 'boolean'],
            ...($request->boolean('change_bank') ? ['bank_name' => ['required', 'string', 'max:50']] + BankAccount::rules() : []),
        ], ['phone.regex' => '電話番号は数字とハイフンで入力してください。', 'postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。',
            'invoice_registration_number.regex' => 'インボイス登録番号は「T」と13桁の数字で入力してください。'],
            Change::FIELDS + BankAccount::LABELS + ['reason' => '変更の理由', 'document' => '確認書類']);
        $data['email'] = mb_strtolower(trim($data['email']));
        $data['postal_code'] = isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null;

        $changes = [];
        foreach (array_diff(array_keys(Change::FIELDS), ['bank_account']) as $f) {
            $new = blank($data[$f] ?? null) ? null : trim((string) $data[$f]);
            if ($new !== $agent->{$f}) {
                $changes[$f] = [$agent->{$f}, $new];
            }
        }
        // The account itself is stored encrypted; the request's fields keep masked values for display and mails.
        $bank = $request->boolean('change_bank') ? BankAccount::fromInput($data) : null;
        if ($bank && $bank != $agent->bank_account) {
            $changes['bank_account'] = [BankAccount::masked($agent->bank_account), BankAccount::masked($bank)];
        }
        if (! $changes) {
            return back()->withInput()->withErrors(['change' => '変更された項目がありません。']);
        }
        if (array_intersect(array_keys($changes), Change::NEEDS_DOCUMENT) && ! $request->hasFile('document')) {
            return back()->withInput()->withErrors(['document' => '会社名・屋号・代表者・振込口座を変更するときは、確認書類（登記事項証明書・本人確認書類・通帳の写しなど）を添付してください。']);
        }
        $file = $request->file('document');
        $change = Change::create([
            'agent_id' => $agent->id, 'requested_by' => $user->id, 'fields' => $changes, 'bank_account' => isset($changes['bank_account']) ? $bank : null,
            'reason' => $data['reason'] ?? null,
            'document_path' => $file?->store("agent-change-requests/{$agent->code}", 'local'),
            'document_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : null,
            'document_mime' => $file ? ($file->getMimeType() ?? 'application/octet-stream') : null,
        ]);
        AuditLog::record('agent.change_requested', $user, $agent, null, ['request' => $change->id, 'fields' => array_keys($changes)]);

        return redirect()->route('agent.profile')->with('status', '変更を申請しました。運営の確認後に反映し、メールでお知らせします。');
    }

    public function cancel(Request $request, Change $change): RedirectResponse
    {
        $this->ownerOnly($request);
        $user = $request->user('agent');
        abort_unless((int) $change->agent_id === (int) $user->agent_id, 404);
        abort_unless($change->status === 'pending', 409);
        $change->update(['status' => 'canceled', 'decided_at' => now()]);
        if ($change->document_path) {
            Storage::disk('local')->delete($change->document_path);
        }
        AuditLog::record('agent.change_canceled', $user, $change->agent, null, ['request' => $change->id]);

        return redirect()->route('agent.profile')->with('status', '変更申請を取り消しました。');
    }

    private function hasPending(int $agentId): bool
    {
        return Change::where('agent_id', $agentId)->where('status', 'pending')->exists();
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user('agent')->role === 'owner', 403, '代理店情報の変更申請は、オーナー権限のユーザーだけが行えます。');
    }
}
