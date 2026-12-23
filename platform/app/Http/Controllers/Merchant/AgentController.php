<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Mail\AgentApplicationMail;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\TermsVersion;
use App\Support\MerchantAgent;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Agent application by an existing merchant (owner only): the registered merchant details are used, so only
 * the rank, the referrer and the agent terms consent are asked. The documents were checked in the merchant
 * review, so the application starts at step 2. Once the agent is active, its screens open from the menu.
 */
class AgentController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user('merchant');
        $this->ownerOnly($user);

        return view('merchant.agent', [
            'portal' => Portal::Merchant, 'merchant' => $user->merchant, 'agent' => MerchantAgent::agentFor($user),
            'application' => MerchantAgent::openApplication($user), 'terms' => TermsVersion::current('agent'),
            'ranks' => AgentRank::open()->orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        $this->ownerOnly($user);
        $merchant = $user->merchant;
        $terms = TermsVersion::current('agent');
        abort_unless($terms, 404);
        abort_if(MerchantAgent::agentFor($user) || MerchantAgent::openApplication($user), 409);
        $data = $request->validate([
            'agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id'), AgentRank::openRule()],
            'referrer_code' => ['nullable', 'string', 'max:16'],
            'consent' => ['accepted'],
            'consent_read' => ['accepted'],
            'terms_version' => ['required', Rule::in([(string) $terms->id])],
        ], ['consent.accepted' => '代理店規約に同意してください。', 'terms_version.in' => '規約が更新されました。最新の規約を確認して、もう一度お申し込みください。', 'consent_read.accepted' => '規約を最後までお読みください（規約の枠を一番下までスクロールするか、全文を開いてください）。', 'merchant_terms_read.accepted' => '加盟店規約を最後までお読みください。', 'merchant_terms.accepted' => '加盟店規約への同意が必要です。'],
            ['agent_rank_id' => '希望ランク', 'referrer_code' => '紹介者コード', 'consent' => '規約への同意']);
        $referrer = null;
        if (! empty($data['referrer_code'])) {
            $referrer = Agent::where('code', strtoupper($data['referrer_code']))->where('status', 'active')->value('id');
            if (! $referrer) {
                return back()->withInput()->withErrors(['referrer_code' => '紹介者コードが見つかりません。コードをご確認ください。紹介者に正しいコードをお問い合わせください。']);
            }
        }
        $app = DB::transaction(function () use ($merchant, $data, $terms, $referrer, $request, $user) {
            $app = AgentApplication::create($merchant->only(['business_type', 'company', 'representative', 'email', 'phone', 'postal_code', 'address']) + [
                'public_id' => AgentApplication::nextId(), 'source' => 'merchant', 'merchant_id' => $merchant->id,
                'agent_rank_id' => $data['agent_rank_id'], 'referrer_agent_id' => $referrer ?? $merchant->agent_id,
                'status' => 'review', 'documents' => [], 'terms_version_id' => $terms->id, 'terms_agreed_at' => now(),
                'ip' => $request->ip(), 'submitted_at' => now(),
            ]);
            AuditLog::record('agent_application.merchant_submitted', $user, $app, null, ['terms_version' => $terms->version, 'merchant' => $merchant->code]);

            return $app;
        });
        try {
            Mail::to($app->email)->send(new AgentApplicationMail($app, 'received'));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('merchant.agent.show')->with('status', "代理店のお申込みを受け付けました（{$app->public_id}）。審査結果はメールでお知らせします。");
    }

    /** Hands the signed-in owner over to the agent portal: a one-time token, valid for one minute. */
    public function open(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        $this->ownerOnly($user);
        $to = (string) $request->query('to', 'agent.dashboard');
        abort_unless(array_key_exists($to, MerchantAgent::TARGETS), 404);
        $agent = MerchantAgent::agentFor($user);
        $owner = $agent ? AgentUser::where('agent_id', $agent->id)->where('role', 'owner')->orderBy('id')->first() : null;
        if (! $owner || ! $owner->canLogIn()) {
            return redirect()->route('merchant.agent.show')->withErrors(['agent' => '代理店の機能は、現在ご利用いただけません。']);
        }
        $token = Str::random(48);
        Cache::put('agent-sso:'.hash('sha256', $token), ['agent_user_id' => $owner->id, 'merchant_user_id' => $user->id, 'to' => $to], 60);

        return redirect()->away(Portal::Agent->route('sso', ['token' => $token]));
    }

    private function ownerOnly($user): void
    {
        abort_unless($user->role === 'owner', 403, '代理店のお申込み・ご利用は、オーナー権限のユーザーだけが行えます。');
    }
}
