<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AgentUser;
use App\Models\MerchantUser;
use App\Support\MerchantAgent;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Agent portal side of the hand-over from the merchant portal (Merchant\AgentController::open). */
class MerchantSsoController extends Controller
{
    public function __invoke(Request $request, LoginController $login, string $token): RedirectResponse
    {
        $data = Cache::pull('agent-sso:'.hash('sha256', $token));
        $user = $data ? AgentUser::find($data['agent_user_id']) : null;
        if (! $user || ! $user->agent?->merchant_id || ! $user->canLogIn() || ! array_key_exists($data['to'], MerchantAgent::TARGETS)) {
            return redirect(Portal::Agent->route('login'))->withErrors(['email' => 'リンクの有効期限が切れました。加盟店管理画面のメニューから、もう一度開いてください。']);
        }
        $login->complete($request, $user, 'merchant_sso');
        $request->session()->put('agent_from_merchant_user', $data['merchant_user_id']);

        return redirect()->route($data['to']);
    }

    /** Agent portal → merchant portal: the same kind of one-time hand-over, to the merchant user that came over (else the owner). */
    public function toMerchant(Request $request): RedirectResponse
    {
        $user = $request->user('agent');
        $merchantId = $user->agent?->merchant_id;
        abort_unless($merchantId && $user->role === 'owner', 404);
        $target = MerchantUser::where('merchant_id', $merchantId)->whereKey($request->session()->get('agent_from_merchant_user'))->first()
            ?? MerchantUser::where('merchant_id', $merchantId)->where('role', 'owner')->orderBy('id')->first();
        if (! $target || ! $target->canLogIn()) {
            return back()->with('error', '加盟店管理画面は、現在ご利用いただけません。');
        }
        $token = Str::random(48);
        Cache::put('merchant-sso:'.hash('sha256', $token), ['merchant_user_id' => $target->id, 'agent_user_id' => $user->id], 60);

        return redirect()->away(Portal::Merchant->route('agent-return', ['token' => $token]));
    }

    /** Merchant portal side of toMerchant(). */
    public function fromAgent(Request $request, LoginController $login, string $token): RedirectResponse
    {
        $data = Cache::pull('merchant-sso:'.hash('sha256', $token));
        $user = $data ? MerchantUser::find($data['merchant_user_id']) : null;
        $agentUser = $data ? AgentUser::find($data['agent_user_id']) : null;
        if (! $user || ! $agentUser || $agentUser->agent?->merchant_id !== $user->merchant_id || ! $user->canLogIn()) {
            return redirect(Portal::Merchant->route('login'))->withErrors(['email' => 'リンクの有効期限が切れました。代理店管理画面のメニューから、もう一度開いてください。']);
        }
        $login->complete($request, $user, 'agent_sso');

        return redirect()->route('merchant.dashboard');
    }
}
