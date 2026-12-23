<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\MerchantUser;

/**
 * The agent side of a merchant: an agent that is also a merchant reaches its agent features from the
 * merchant portal (owner users only), by a one-time hand-over to the agent portal.
 */
class MerchantAgent
{
    /** Agent portal screens a merchant may open from its menu: route name => [label, icon]. */
    public const TARGETS = [
        'agent.dashboard' => ['代理店ダッシュボード', 'dash'],
        'agent.urls' => ['紹介URL', 'share'],
        'agent.merchants.index' => ['紹介加盟店', 'store'],
        'agent.payments.index' => ['取引・継続報酬', 'list'],
        'agent.referrals.index' => ['代理店紹介', 'users'],
        'agent.rewards.index' => ['報酬管理', 'yen'],
        'agent.shop' => ['端末購入（仕入れ）', 'cart'],
        'agent.orders.index' => ['注文・請求管理', 'receipt'],
        'agent.stock.index' => ['保有・出荷管理', 'box'],
        'agent.business-cards.shop' => ['名刺発注', 'badge'],
        'agent.business-cards.index' => ['名刺の注文履歴', 'list'],
        'agent.profile' => ['代理店情報', 'info'],
    ];

    public static function agentFor(MerchantUser $user): ?Agent
    {
        return Agent::where('merchant_id', $user->merchant_id)->first();
    }

    public static function openApplication(MerchantUser $user): ?AgentApplication
    {
        return AgentApplication::where('merchant_id', $user->merchant_id)->whereIn('status', AgentApplication::OPEN)->latest('id')->first();
    }

    /** Side-menu items for the merchant portal's "代理店" group: [label, url, icon, active route]. */
    public static function menu(MerchantUser $user): array
    {
        if ($user->role !== 'owner') {
            return [];
        }
        $agent = self::agentFor($user);
        if ($agent && $agent->status === 'active') {
            return collect(self::TARGETS)->filter(fn ($v, $route) => \Route::has($route))
                ->map(fn ($v, $route) => [$v[0], route('merchant.agent.open', ['to' => $route]), $v[1], null])->values()->all();
        }

        return [[$agent || self::openApplication($user) ? '代理店（お申込み状況）' : '代理店に申し込む', route('merchant.agent.show'), 'badge', 'merchant.agent.show']];
    }
}
