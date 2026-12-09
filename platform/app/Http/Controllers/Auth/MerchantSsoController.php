<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AgentUser;
use App\Support\MerchantAgent;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        return redirect()->route($data['to']);
    }
}
