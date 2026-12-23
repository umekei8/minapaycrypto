<?php

/*
 * Side menus, same groups and labels as the screen mockup.
 * [label, route name, icon, (admin roles allowed)]. Items whose route does not exist yet are shown as "準備中".
 */
return [
    'admin' => [
        ['', [['ダッシュボード', 'admin.dashboard', 'dash'], ['Live MAP', 'admin.map', 'map']]],
        ['加盟店', [['審査・変更申請', 'admin.reviews.index', 'check'], ['加盟店管理', 'admin.merchants.index', 'store'], ['加盟店の代理登録', 'admin.merchants.create', 'userplus', ['super', 'admin', 'reviewer']]]],
        ['取引', [['取引管理', 'admin.payments.index', 'list'], ['返金記録', 'admin.refunds.index', 'receipt'], ['承認アラート', 'admin.alerts.index', 'alert'], ['未照合の入金', 'admin.unmatched.index', 'alert']]],
        ['精算', [['収益管理', 'admin.revenue', 'chart', ['super', 'admin', 'accounting']], ['利用料の月次請求', 'admin.fee-invoices.index', 'yen'], ['入金消込', 'admin.bank-imports.index', 'bank', ['super', 'admin', 'accounting']], ['キャッシュバック', 'admin.cashback.index', 'gift', ['super', 'admin', 'accounting']]]],
        ['代理店', [['代理店管理', 'admin.agents.index', 'users'], ['代理店審査', 'admin.agent-reviews.index', 'badge'], ['代理店の代理登録', 'admin.agents.create', 'userplus', ['super', 'admin']], ['代理店精算', 'admin.agent-rewards.index', 'receipt', ['super', 'admin', 'accounting']]]],
        ['端末', [['端末の受注管理', 'admin.terminal-orders.index', 'cart'], ['出荷指示', 'admin.shipping.index', 'truck'], ['端末管理', 'admin.terminals.index', 'device']]],
        ['名刺', [['名刺の受注', 'admin.business-card-orders.index', 'badge']]],
        ['システム', [['為替レート管理', 'admin.rates.index', 'rate'], ['料率・ランクマスタ', 'admin.masters.index', 'sliders'], ['担当者管理', 'admin.staff.index', 'users', ['super']], ['セキュリティ', 'admin.security', 'shield'], ['システム管理', 'admin.system', 'gear', ['super', 'admin']], ['アップデート', 'admin.updates.index', 'upload', ['super', 'admin']]]],
        ['サポート', [['お問い合わせ', 'admin.inquiries.index', 'mail'], ['マニュアル', 'admin.manual', 'help'], ['規約の管理', 'admin.terms.index', 'file'], ['メールテンプレート', 'admin.mail-templates.index', 'file']]],
    ],
    'merchant' => [
        ['', [['ダッシュボード', 'merchant.dashboard', 'dash']]],
        ['決済', [['取引管理', 'merchant.payments.index', 'list'], ['返金管理', 'merchant.refunds.index', 'receipt'], ['未照合の入金', 'merchant.unmatched.index', 'alert'], ['メールリンク決済', 'merchant.links.index', 'link'], ['請求書決済', 'merchant.invoices.index', 'file'], ['HTMLタグ決済', 'merchant.buttons.index', 'code'], ['API・開発者', 'merchant.api', 'key']]],
        ['管理', [['端末管理', 'merchant.terminals.index', 'device'], ['利用料・請求書', 'merchant.fee-invoices.index', 'yen'], ['キャッシュバック', 'merchant.cashback.index', 'gift'], ['ウォレット管理', 'merchant.wallets.index', 'wallet'], ['加盟店情報', 'merchant.profile', 'store'], ['設定', 'merchant.settings', 'gear'], ['セキュリティ', 'merchant.security', 'shield']]],
        ['サポート', [['マニュアル', 'merchant.manual', 'help'], ['加盟店規約', 'terms.merchant', 'file']]],
    ],
    'agent' => [
        ['', [['ダッシュボード', 'agent.dashboard', 'dash']]],
        ['営業', [['紹介URL', 'agent.urls', 'share'], ['紹介加盟店', 'agent.merchants.index', 'store'], ['取引・継続報酬', 'agent.payments.index', 'list'], ['代理店紹介', 'agent.referrals.index', 'users']]],
        ['端末', [['端末購入（仕入れ）', 'agent.shop', 'cart'], ['注文・請求管理', 'agent.orders.index', 'receipt'], ['保有・出荷管理', 'agent.stock.index', 'box']]],
        ['名刺', [['名刺発注', 'agent.business-cards.shop', 'badge'], ['名刺の注文履歴', 'agent.business-cards.index', 'list']]],
        ['精算', [['報酬管理', 'agent.rewards.index', 'yen'], ['代理店情報', 'agent.profile', 'info'], ['セキュリティ', 'agent.security', 'shield']]],
        ['サポート', [['マニュアル', 'agent.manual', 'help'], ['代理店規約', 'terms.agent', 'file']]],
    ],
];
