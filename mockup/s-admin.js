{
const {h, yen, ap, COINS, COIN_NAME, CHAIN, RATE, fq, ico, cq, MERCHANTS, AGENTS, TX, VOL, CNT, badge, tbl, stat, kpis, card, fld, tabsP, steps, bars, hbars, tl, sample, progress, coinCards, txRow, TXCOLS, TXSEL, paper, loginBox, def, on} = MP;
const A = [['Admin','a-dash']], D = '決定', Q = '要確認';
const RANKS = ['L1 ベーシック','L2 スタンダード','L3 プレミアム','L4 エグゼクティブ','L5 マスター'];

/* ---- shared documents (also used by merchant / agent portals) ---- */
const FIX = {BTC:14610000, ETH:509800, SOL:21110, XRP:338.9, JPYC:1};
MP.feeInvoice = (no = 'INV-2611-0001', to = '喫茶みなと') => {
  const v = {BTC:0.0213, ETH:0.3412, SOL:4.12, XRP:402.3, JPYC:51200};
  let sub = 0; const rows = COINS.map(c => { const f = v[c] * MP.FEE, y = Math.floor(f * FIX[c]); sub += y; return [`${c}（${CHAIN[c]}）`, `${fq(v[c], c)} ${c}`, `${fq(f, c)} ${c}`, yen(FIX[c]), yen(y)]; });
  const tax = Math.floor(sub * 0.1);
  return paper('請求書', `<div class="two"><div><div class="to">${h(to)} 御中</div><p>加盟店コード：M-0001<br>下記のとおりご請求申し上げます。</p><div class="amt"><span>ご請求金額（税込）</span><b>${yen(sub + tax)}</b></div><p>支払期限：<b>2026-12-31</b></p></div>
    <div style="text-align:right"><p>請求番号：${h(no)}<br>発行日：2026-12-01</p><img class="logo-p" src="img/logo.png" alt="みなペイ Crypto"><p>MinaPay Crypto 運営会社（サンプル）<br>〒000-0000 東京都（サンプル）<br>登録番号：T（要確認）</p><div class="seal">社印</div></div></div>
    <h3>対象期間：2026年11月1日〜11月30日（プラットフォーム利用料 ${MP.FEE * 100}%・サンプル料率）</h3>
    <table><thead><tr><th>通貨</th><th>受取数量（確定分）</th><th>利用料（暗号資産建て）</th><th>11/30 確定レート</th><th>金額</th></tr></thead><tbody>${rows.map(r => `<tr>${r.map((x, i) => `<td style="text-align:${i ? 'right' : 'left'}">${x}</td>`).join('')}</tr>`).join('')}</tbody></table>
    <table class="sum" style="margin-top:12px"><tbody><tr><td>小計（10%対象）</td><td style="text-align:right">${yen(sub)}</td></tr><tr><td>消費税（10%）</td><td style="text-align:right">${yen(tax)}</td></tr><tr><td><b>合計</b></td><td style="text-align:right"><b>${yen(sub + tax)}</b></td></tr></tbody></table>
    <h3>お振込先</h3><p>（運営指定口座：システム管理で設定）<br>※ お振込名義の前に加盟店コード「M0001」を入れてください。振込手数料はご負担ください。</p>
    <p class="hint">確定レートは 2026-11-30 23:59 時点の3ソース平均です。取引明細は加盟店管理画面の「プラットフォーム利用料」からご確認いただけます。</p>`, `${no}.pdf`);
};
MP.payNotice = () => paper('支払通知書', `<div class="two"><div><div class="to">株式会社サンプルリンク 御中</div><p>代理店コード：A-001（L3 プレミアム）<br>2026年11月分の代理店報酬を下記のとおりお支払いします。</p><div class="amt"><span>お支払い金額</span><b>${yen(121400)}</b></div><p>お支払い予定日：<b>2026-12-31</b></p></div>
  <div style="text-align:right"><p>通知番号：PN-2611-0001<br>発行日：2026-12-05</p><img class="logo-p" src="img/logo.png" alt="みなペイ Crypto"><p>MinaPay Crypto 運営会社（サンプル）</p></div></div>
  <table><thead><tr><th>区分</th><th>内容</th><th>数量</th><th>単価・料率</th><th>金額</th></tr></thead><tbody>
  <tr><td>端末販売報酬</td><td>T-00228 / T-00229 / T-00230</td><td style="text-align:right">3台</td><td style="text-align:right">${yen(40000)}</td><td style="text-align:right">${yen(120000)}</td></tr>
  <tr><td>継続報酬</td><td>紹介加盟店 12店の確定決済 ${ap(5233300)}</td><td></td><td style="text-align:right">0.6%</td><td style="text-align:right">${yen(31400)}</td></tr>
  <tr><td>代理店紹介報酬</td><td>該当なし</td><td></td><td style="text-align:right">7%</td><td style="text-align:right">${yen(0)}</td></tr>
  <tr><td>月額費用</td><td>2026年12月分</td><td></td><td></td><td style="text-align:right">−${yen(30000)}</td></tr></tbody></table>
  <table class="sum" style="margin-top:12px"><tbody><tr><td>報酬合計</td><td style="text-align:right">${yen(151400)}</td></tr><tr><td>差引（月額費用）</td><td style="text-align:right">−${yen(30000)}</td></tr><tr><td><b>お支払い金額</b></td><td style="text-align:right"><b>${yen(121400)}</b></td></tr></tbody></table>
  <h3>お振込先（ご登録口座）</h3><p>○○銀行 ○○支店 普通 ****567 カ）サンプルリンク</p><p class="hint">継続報酬の円換算は各決済の決済時レートです。明細は代理店管理画面の「報酬管理」で確認できます。</p>`, 'PN-2611-0001.pdf');
MP.orderInvoice = () => paper('請求書', `<div class="two"><div><div class="to">株式会社サンプルリンク 御中</div><p>代理店コード：A-001<br>端末のご注文ありがとうございます。下記のとおりご請求申し上げます。</p><div class="amt"><span>ご請求金額（税込）</span><b>（卸価格 要確認）</b></div><p>お支払い期限：<b>2026-12-11</b>（ご注文から7日）</p></div>
  <div style="text-align:right"><p>請求番号：OI-0081<br>注文番号：O-0081<br>発行日：2026-12-04</p><img class="logo-p" src="img/logo.png" alt="みなペイ Crypto"><p>MinaPay Crypto 運営会社（サンプル）<br>登録番号：T（要確認）</p></div></div>
  <table><thead><tr><th>品目</th><th>数量</th><th>単価（税別）</th><th>金額</th></tr></thead><tbody><tr><td>MinaPay 決済端末（ZCS Z108）</td><td style="text-align:right">5台</td><td style="text-align:right">（要確認）</td><td style="text-align:right">（要確認）</td></tr><tr><td>送料</td><td style="text-align:right">1</td><td style="text-align:right">（要確認）</td><td style="text-align:right">（要確認）</td></tr></tbody></table>
  <h3>お振込先</h3><p>（運営指定口座：システム管理で設定）<br>※ お振込名義の前に注文番号「O0081」を入れてください。</p>`, 'OI-0081.pdf');

/* ---- screens ---- */
def('a-login', 'admin', 'Admin ログイン', A, () => loginBox('Admin 管理画面', `${fld('メールアドレス','email',{req:1})}${fld('パスワード','password',{req:1})}`, 'a-2fa'), [[D,'ID・パスワードの次に2段階認証（標準はメール、選択で認証アプリ）。'],[D,'ログイン試行は5回失敗で15分ロックします。']]);

def('a-dash', 'admin', 'ダッシュボード', A, () => `${kpis([['今月の決済件数','1,284件','前月比 +8.1%'],['今月の受取総額（現在レート）', ap(COINS.reduce((s, c) => s + VOL[c] * RATE[c], 0)), '下の通貨別の合計'],['稼働加盟店','212店','審査中 9店'],['未対応アラート','<span style="color:var(--red)">3件</span>','承認遅延2・不足入金1']])}
  ${coinCards(VOL, CNT, '今月の受取数量（全加盟店・通貨別）')}
  <h2>収益サマリー（運営）</h2>${kpis([['今月の利用料（発生中）', ap(MP.REV.feeNow), '暗号資産建て・月末にレート確定'],['11月の売上（確定）', yen(MP.REV.SALES), '利用料・端末・代理店'],['11月の差引（粗利）', yen(MP.REV.SALES - MP.REV.COSTS), '報酬・CB '+yen(MP.REV.COSTS)+' を差引'],['未回収', '<span style="color:var(--red)">' + yen(MP.REV.unpaid) + '</span>', '<a href="#a-revenue">収益管理へ</a>']])}
  <div class="sec">${card('日別の決済件数（直近14日）', bars([8,11,9,14,12,7,6,15,17,13,16,18,11,19], ['11/23','','','','','','11/29','','','','','','','12/6'], 13))}${card('通貨別の構成（今月・件数）', hbars(COINS.map(c => [ico(c) + c, CNT[c], CNT[c] + '件'])))}</div>
  <div class="sec">${card('チャネル別（件数）', hbars([['端末',64,'64%'],['メールリンク',14,'14%'],['HTMLタグ',11,'11%'],['API',8,'8%'],['請求書',3,'3%']]))}${card('対応が必要なもの', `<ul style="margin:0;padding-left:18px;line-height:2"><li><a href="#a-alerts">ブロックチェーンアラート 3件</a></li><li><a href="#a-review">加盟店審査待ち 9件／変更申請 4件</a></li><li><a href="#a-orders">端末の受注（入金確認済・出荷準備中）5件</a></li><li><a href="#a-settle">プラットフォーム利用料の未入金 7件</a></li><li><a href="#a-settle">11月分の月末レート確定：未実行</a></li></ul>`)}</div>
  <h2>最新の取引</h2>${tbl(TXCOLS(), TX.slice(0, 6).map(t => txRow(t)), {nofilter:true, link:'a-tx-detail', act:[['詳細','a-tx-detail']]})}${sample}`,
  [[D,'暗号資産を主役に表示し、円は「≒」を付けた換算額として添えます。'],[D,'通貨カードの円換算は「現在レート」、取引一覧の円換算は「決済時レート」です（どちらか明記）。'],[Q,'ダッシュボードで必ず見たい指標が他にあれば挙げてください。']]);

def('a-map', 'admin', 'マーケティング（Live MAP）', A, () => `<div class="filters"><div class="tabs" style="margin:0;border:0"><button class="on" data-h="map" data-v="jp">日本</button><button data-h="map" data-v="world">世界</button></div><select aria-label="期間"><option>リアルタイム（直近60分）</option><option>今日</option><option>今月</option></select><select aria-label="通貨"><option>全通貨</option>${COINS.map(c => `<option>${c}</option>`).join('')}</select><select aria-label="業種"><option>全業種</option><option>飲食</option><option>小売</option><option>宿泊</option></select><span class="sp"></span><button class="btn s" data-csv>CSVダウンロード</button></div>
  <div class="sec" style="grid-template-columns:minmax(0,1.6fr) minmax(0,1fr)"><div class="card"><div class="map" id="map"></div><p class="hint" style="margin:8px 0 0">赤い点：加盟店の所在地で決済が発生（直近60分）。点の大きさ＝件数。</p></div>
  <div>${card('地域別（今月・件数）', `<div id="mapRank">${hbars([['東京',38,'38%'],['大阪',17,'17%'],['福岡',9,'9%'],['札幌',7,'7%'],['その他',29,'29%']])}</div>`)}${card('通貨別（今月）', hbars(COINS.map(c => [ico(c) + c, CNT[c], `${fq(VOL[c], c)}`])))}</div></div>
  <div class="grid g3">${card('業種別（今月・件数）', hbars([['飲食',44,'44%'],['小売',23,'23%'],['宿泊',18,'18%'],['美容',8,'8%'],['その他',7,'7%']]))}${card('時間帯別（今月・件数）', bars([2,3,6,9,12,18,14,10,9,13,16,11], ['9','','','12','','','15','','','18','','21']))}${card('分析指標', `<dl class="kv"><dt>平均決済額</dt><dd>${ap(14350)}</dd><dt>リピート率（同一ウォレット）</dt><dd>27%</dd><dt>新規ウォレット数</dt><dd>842</dd><dt>新規加盟店（今月）</dt><dd>18店</dd></dl>`)}</div>${sample}`,
  [[D,'地図は日本／世界を切り替えられます。点は加盟店の登録住所の位置（お客様の位置ではありません）。'],[D,'地図データは Natural Earth（世界）と国土数値情報ベースの都道府県境界（日本）を使います。'],[Q,'参考にしたい他社画面（RazPay / SWAPay の Live MAP）のスクリーンショットがあれば共有してください。']],
  () => drawMap('jp'));
function drawMap(kind) {
  const g = window.GEO[kind], el = document.getElementById('map'); if (!el) return;
  const cnt = {tokyo:9,yokohama:4,osaka:6,kyoto:3,fukuoka:4,sapporo:3,nagoya:4,kobe:2,sendai:2,naha:2,hiroshima:2,kanazawa:1,seoul:3,taipei:4,hongkong:2,singapore:3,bangkok:2,sydney:1,losangeles:2,newyork:2,london:1,dubai:1};
  const pts = Object.entries(g.pts).map(([k, [x, y]]) => { const r = (kind === 'jp' ? 4 : 3) + (cnt[k] || 1) * (kind === 'jp' ? 1.2 : .8); return `<circle class="ring" cx="${x}" cy="${y}" r="${r}"/><circle class="pt" cx="${x}" cy="${y}" r="${r}"><title>${k}</title></circle>`; }).join('');
  el.innerHTML = `<svg viewBox="0 0 ${g.w} ${g.h}" role="img" aria-label="${kind === 'jp' ? '日本' : '世界'}地図上の決済発生地点（サンプル）">${g.sphere ? `<path class="sea" d="${g.sphere}"/>` : ''}<g>${g.paths.map(d => `<path class="land" d="${d}"/>`).join('')}</g>${pts}</svg>`;
  const rank = document.getElementById('mapRank');
  if (rank) rank.innerHTML = kind === 'jp' ? hbars([['東京',38,'38%'],['大阪',17,'17%'],['福岡',9,'9%'],['札幌',7,'7%'],['その他',29,'29%']]) : hbars([['日本',84,'84%'],['台湾',5,'5%'],['韓国',4,'4%'],['シンガポール',3,'3%'],['その他',4,'4%']]);
}
on('map', b => { b.parentElement.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); drawMap(b.dataset.v); });

const REV = [['2026-12-05','R-1093','ネイルサロン凪','新規','端末','A-002','審査中','佐藤'],['2026-12-05','R-1092','ゲストハウス港','新規','端末+オンライン','A-004','書類確認','—'],['2026-12-04','R-1090','雑貨店そよかぜ','新規','端末','A-004','書類不備','鈴木'],['2026-12-03','R-1088','バー月光','新規','オンライン','—','契約・発行','佐藤'],['2026-12-01','R-1084','カフェ朝凪','新規','端末','A-001','完了','佐藤'],['2026-11-29','R-1080','（サンプル）商店','新規','端末','—','却下','鈴木']];
def('a-review', 'admin', '加盟店審査・変更申請', [...A, ['加盟店審査・変更申請','a-review']], () => `<div class="row" style="margin-bottom:12px"><span class="sp"></span><a class="btn p" href="#a-merchant-new">＋ 加盟店を代理登録</a></div>
  ${tabsP([['新規審査', `${stat([['すべて',REV.length],['書類確認',1],['審査中',1],['契約・発行',1],['書類不備',1],['完了',1],['却下',1]])}
  ${tbl(['申込日','申込ID','店舗名','申込経路','種別','紹介代理店','ステップ','担当'], REV.map(r => [r[0], r[1], h(r[2]), r[1] === 'R-1088' ? 'Admin代理登録' : 'Webフォーム', r[4], r[5], badge(r[6]), r[7]]), {link:'a-review-detail', act:[['詳細','a-review-detail'],['担当を割当']], date:1, sel:[['種別',['端末','オンライン','端末+オンライン']]]})}`, 6],
  ['変更申請', `${stat([['すべて',3],['未処理',2],['承認済',1],['却下',0]])}${tbl(['申請日時','加盟店','項目','変更前','変更後','状態','処理者'], [
    ['2026-12-05 14:02','M-0003 セレクトショップ灯','電話番号','03-0000-0000','03-1111-1111',badge('未処理'),'—'],
    ['2026-12-04 10:31','M-0001 喫茶みなと','振込口座','○○銀行 ****123','△△銀行 ****456',badge('未処理'),'—'],
    ['2026-12-01 09:12','M-0009 整体院ひだまり','住所','（旧住所）','（新住所）',badge('承認済'),'佐藤']], {link:'a-change-detail', act:[['詳細','a-change-detail']], date:1})}`, 2]])}${sample}`,
  [[D,'審査は「書類確認 → 審査 → 契約・アカウント発行」の3ステップ。上部の件数をクリックすると、そのステータスだけを表示します。'],[D,'加盟店からの変更申請も、この画面の「変更申請」タブで審査します。'],[D,'Admin からの代理登録と、Web フォームからの申込の両方をここで扱います（申込経路を表示）。'],[Q,'審査で確認する項目（反社チェックの方法、取扱禁止業種など）の社内基準があれば共有してください。']]);

def('a-review-detail', 'admin', '加盟店審査：ネイルサロン凪', [...A, ['加盟店審査・変更申請','a-review'], ['R-1093','a-review-detail']], () => `${steps(['書類確認','審査（反社・業種）','契約・アカウント発行'], 1)}
  <div class="sec">${card('申込内容 <button class="btn s" data-toast="申込内容の編集（モック）" style="float:right">編集</button>', `<dl class="kv"><dt>申込経路</dt><dd>Webフォーム（紹介URL）</dd><dt>申込種別</dt><dd>端末あり（1台）</dd><dt>法人/個人</dt><dd>個人事業主</dd><dt>店舗名</dt><dd>ネイルサロン凪</dd><dt>業種</dt><dd>美容</dd><dt>代表者</dt><dd>（サンプル）</dd><dt>月間想定決済額</dt><dd>${yen(300000)}</dd><dt>紹介者コード</dt><dd><a href="#a-agent">A-002 合同会社テストパートナーズ</a></dd></dl>`)}
  ${card('提出書類', tbl(['書類','状態'], [['本人確認書類', badge('承認済')],['開業届の控え', badge('承認済')],['店舗写真', badge('未処理')]], {nofilter:true, act:[['表示'],['差し戻し']]}))}</div>
  ${card('ステップ2：審査', `<div class="form">${fld('反社チェック結果','select',{opts:['問題なし','要追加確認','NG']})}${fld('業種判定','select',{opts:['取扱可','取扱不可']})}${fld('審査メモ','textarea')}<div class="row"><button class="btn p" data-toast="ステップ3へ進めました（モック）">ステップ3へ進める</button><button class="btn" data-go="e-mail">書類の再提出を依頼（メール）</button><button class="btn o" data-toast="却下（理由入力・メール通知）（モック）">却下</button></div></div>`)}
  ${card('審査履歴', tl([['2026-12-05 10:12','Web フォームから申込（紹介者コード A-002）'],['2026-12-05 13:40','佐藤：書類確認 完了 → ステップ2へ'],['','ステップ3：加盟店コード発行・アカウント通知メール・紹介代理店へ出荷指示', 1]]))}`,
  [[D,'ステップ3で、加盟店コード発行・アカウント通知メール（パスワード設定リンク）・端末ありの場合は紹介代理店への出荷指示を自動で行います。'],[D,'各ステップの操作者・日時は履歴に残します。']]);

def('a-change-detail', 'admin', '変更申請：喫茶みなと（振込口座）', [...A, ['加盟店審査・変更申請','a-review'], ['変更申請','a-change-detail']], () => `<div class="alert i">申請中も加盟店は決済を使えます。問題がある場合は加盟店の利用停止ができます。</div>
  ${card('申請内容', tbl(['項目','現在の値','申請された値'], [['振込口座','○○銀行 ○○支店 普通 ****123','△△銀行 △△支店 普通 ****456']], {nofilter:true}))}
  <div class="sec">${card('申請者', `<dl class="kv"><dt>加盟店</dt><dd><a href="#a-merchant">M-0001 喫茶みなと</a></dd><dt>申請日時</dt><dd>2026-12-04 10:31</dd><dt>申請者</dt><dd>加盟店画面（owner@example.com）</dd><dt>添付</dt><dd>通帳の写し.pdf</dd></dl>`)}
  ${card('審査', `<div class="form">${fld('コメント（却下時は必須・加盟店に通知）','textarea')}<div class="row"><button class="btn p" data-toast="承認し反映しました（モック）">承認して反映</button><button class="btn o" data-toast="却下しました（モック）">却下</button><button class="btn" data-toast="加盟店を利用停止（モック）">加盟店を利用停止</button></div></div>`)}</div>`,
  [[D,'承認すると加盟店情報に即時反映し、加盟店にメールで通知します。']]);

const regForm = (agent) => `<div class="form">
  <div class="alert i">Admin が申込者に代わって登録します。登録後は通常の審査フローに入ります。</div>
  ${agent ? fld('ランク','select',{opts:RANKS,req:1}) : `<div class="f"><label>ご利用方法 <span class="req">*</span></label><select><option>端末あり（端末＋オンライン）</option><option>オンラインのみ</option></select></div>`}
  ${fld('紹介者コード','text',{ph:'例：A-001（代理店コード）', hint:'紹介した代理店がいれば入力。紹介URL経由の申込では自動入力されます'})}
  ${fld('法人／個人','select',{opts:['法人','個人事業主'],req:1})}${fld('会社名・屋号','text',{req:1})}${agent ? '' : fld('店舗名','text',{req:1}) + fld('業種','select',{opts:['飲食','小売','宿泊','美容','EC','サービス','その他'],req:1})}${fld('代表者名','text',{req:1})}${fld('メールアドレス','email',{req:1})}${fld('電話番号','tel',{req:1})}${fld('住所','text',{req:1})}${fld('本人確認書類','file')}
  ${fld('審査の開始位置','select',{opts:['ステップ1：書類確認から','ステップ2：審査から（書類受領済み）']})}
  <label class="chk"><input type="checkbox" checked> 登録後、申込者に「申込受付」メールを送る</label>
  <div class="agree"><label class="chk"><input type="checkbox" data-agree> 申込者から<a href="#${agent ? 'c-terms-agent' : 'c-terms-merchant'}" target="_blank">${agent ? '代理店規約' : '加盟店規約'}</a>（第1.0版）への同意を取得済み <span class="req">*</span></label>${fld('同意の記録（同意書・メール等の写し）','file')}</div>
  <div class="row"><button class="btn p" data-needs-agree disabled data-toast="代理登録しました（モック）">代理登録する</button><button class="btn" data-go="${agent ? 'a-agent-review' : 'a-review'}">キャンセル</button></div></div>`;
def('a-merchant-new', 'admin', '加盟店の代理登録', [...A, ['加盟店審査・変更申請','a-review'], ['代理登録','a-merchant-new']], () => regForm(false), [[D,'代理登録の項目は Web の加盟店申込フォームと同じです。']]);

def('a-merchants', 'admin', '加盟店管理', [...A, ['加盟店管理','a-merchants']], () => `${stat([['すべて',MERCHANTS.length],['稼働中',6],['審査中',2],['書類不備',1],['停止中',1]])}
  ${tbl(['加盟店コード','店舗名','業種','種別','紹介代理店','決済モード','利用料負担','今月件数#','状態'], MERCHANTS.map(m => [m[0], h(m[1]), m[2], m[3], m[5], m[6], m[7], Math.round(MP.rnd() * 120), badge(m[4])]), {link:'a-merchant', act:[['詳細','a-merchant'],['編集','a-merchant-edit']], sel:[['業種',['飲食','小売','宿泊','美容','EC','サービス']],['種別',['端末','オンライン','端末+オンライン']]]})}${sample}`,
  [[D,'各行の「詳細」から、取引・端末・ウォレット・請求・キャッシュバック・変更申請・操作ログをすべて見られます。']]);

def('a-merchant', 'admin', '加盟店詳細：喫茶みなと', [...A, ['加盟店管理','a-merchants'], ['M-0001','a-merchant']], () => {
  const v = {BTC:0.0213, ETH:0.3412, SOL:4.12, XRP:402.3, JPYC:51200}, c = {BTC:9, ETH:11, SOL:6, XRP:14, JPYC:8};
  return `<div class="row" style="margin-bottom:14px">${badge('稼働中')}<span class="hint">M-0001 ／ 紹介代理店 A-001 ／ 契約開始 2026-08-01</span><span class="sp"></span><a class="btn" href="#a-merchant-edit">編集</a><button class="btn" data-toast="加盟店画面を代理ログインで閲覧（操作ログに記録）（モック）">加盟店画面を確認</button><button class="btn o" data-toast="利用停止（理由入力・メール通知）（モック）">利用停止</button></div>
  ${tabsP([['概要', `${coinCards(v, c, '今月の受取数量')}${card('基本情報', `<dl class="kv"><dt>店舗名</dt><dd>喫茶みなと</dd><dt>法人名</dt><dd>（サンプル）</dd><dt>住所</dt><dd>東京都（サンプル）</dd><dt>担当者</dt><dd>（サンプル）</dd><dt>決済モード</dt><dd>ノーマル</dd><dt>利用料の負担</dt><dd>加盟店</dd><dt>キャッシュバック振込口座</dt><dd>○○銀行 ○○支店 普通 ****123</dd></dl>`)}`],
    ['取引', tbl(TXCOLS(false), TX.filter(t => t.mc === 'M-0001').map(t => txRow(t, false)), {link:'a-tx-detail', act:[['詳細','a-tx-detail']], date:1})],
    ['端末', tbl(['端末番号','設置場所','アクティベート日','最終通信','状態'], [['T-00228','レジ1','2026-12-01','1分前',badge('稼働中')]], {nofilter:true, act:[['詳細','a-device']]})],
    ['ウォレット', tbl(['通貨','受取アドレス','チェック結果','最終変更'], COINS.map(c2 => [ico(c2) + c2, '<code>' + (c2 === 'BTC' ? 'bc1q…7k2m' : c2 === 'XRP' ? 'rN7…Qe1' : c2 === 'SOL' ? '9xQe…Kd2' : '0x9a…41c') + '</code>', badge('完了'), '2026-08-01']), {nofilter:true})],
    ['利用料・請求', tbl(['請求番号','対象月','請求額#','支払期限','状態'], [['INV-2611-0001','2026-11',yen(4210),'2026-12-31',badge('入金済')]], {nofilter:true, act:[['詳細','a-settle-detail']]})],
    ['キャッシュバック', tbl(['対象月','決済回数#','キャッシュバック#','支払額#','状態'], [['2026-11','52',yen(3810),'—',badge('繰越')]], {nofilter:true})],
    ['変更申請', tbl(['申請日','項目','変更後','状態'], [['2026-12-04','振込口座','△△銀行 ****456',badge('未処理')]], {nofilter:true, act:[['詳細','a-change-detail']]})],
    ['操作ログ', tbl(['日時','操作者','内容'], [['2026-12-04 10:31','加盟店','振込口座の変更を申請'],['2026-12-01 09:00','システム','11月分請求書を発行'],['2026-08-01 10:00','佐藤','アカウント発行']], {nofilter:true})]])}`;
}, [[D,'Admin は加盟店の情報を直接編集できます（変更申請は不要）。編集は操作ログに残ります。'],[D,'加盟店のキャッシュバック振込口座の項目を追加します（現行DBにはありません）。']]);

def('a-merchant-edit', 'admin', '加盟店の編集：喫茶みなと', [...A, ['加盟店管理','a-merchants'], ['M-0001','a-merchant'], ['編集','a-merchant-edit']], () => `<div class="form">${fld('店舗名','text',{v:'喫茶みなと',req:1})}${fld('業種','select',{opts:['飲食','小売','宿泊']})}${fld('住所','text',{v:'東京都（サンプル）'})}${fld('電話番号','tel',{v:'03-0000-0000'})}${fld('紹介代理店','text',{v:'A-001'})}${fld('決済モード','select',{opts:['ノーマル','スピード','セキュリティ']})}${fld('プラットフォーム利用料率','text',{v:(MP.FEE * 100) + '%（サンプル）',hint:'加盟店ごとに個別の料率を設定する場合'})}${fld('変更理由（操作ログに記録）','textarea',{req:1})}<div class="row"><button class="btn p" data-toast="保存しました（モック）">保存</button><a class="btn" href="#a-merchant">キャンセル</a></div></div>`, [[Q,'加盟店ごとに利用料率を変えられるようにするか。']]);

def('a-tx', 'admin', '取引管理', [...A, ['取引管理','a-tx']], () => `${stat([['すべて',TX.length],['完了',TX.filter(t => t.st === '完了').length],['承認待ち',1],['要確認',1],['不足入金',1],['期限切れ',1]])}
  ${tbl([...TXCOLS(), '代理店'], TX.map(t => [...txRow(t), t.ag]), {link:'a-tx-detail', act:[['詳細','a-tx-detail']], date:1, sel:[...TXSEL, ['モード', MP.MODES]]})}${sample}`,
  [[D,'受取数量（暗号資産）をメインに表示し、その下に決済時レートでの円換算を「≒」で表示します。'],[D,'加盟店・通貨・日時・チャネル・状態・モード・代理店で絞り込み、CSV 出力できます。']]);

MP.txDetail = (admin) => `<div class="card"><div class="hero">${ico('BTC', '')}<div><div class="q">0.00170417 BTC</div><div class="y">${ap(24800)}（決済時レート 1 BTC ${ap(14552300)}）</div></div><span class="sp"></span>${badge('承認待ち')}</div>
  <div style="margin-top:14px">${progress(3, 6)}<p class="hint" style="margin:4px 0 0">セキュリティモード：6承認で確定。確定予定 約30分後。受付済みのため端末は次の決済に進んでいます。</p></div></div>
  <div class="sec">${card('決済内容', `<dl class="kv"><dt>決済ID</dt><dd>P240102</dd>${admin ? '<dt>加盟店</dt><dd><a href="#a-merchant">M-0004 民泊しらかわ</a></dd>' : ''}<dt>チャネル</dt><dd>端末（T-00231）</dd><dt>請求額（円）</dt><dd>${yen(24800)}</dd><dt>請求数量</dt><dd>0.00170417 BTC<br><span class="hint">末尾 17 が識別用の端数</span></dd><dt>プラットフォーム利用料（税込）</dt><dd>0.00001874 BTC（加盟店負担・月末に円で請求。返金しても対象）</dd><dt>作成</dt><dd>2026-12-06 11:42:10</dd><dt>支払期限</dt><dd>2026-12-06 11:52:10</dd></dl>`)}
  ${card('ブロックチェーン', `<dl class="kv"><dt>ネットワーク</dt><dd>Bitcoin</dd><dt>受取アドレス</dt><dd><code>bc1q…7k2m</code> <button class="btn s" data-copy>コピー</button></dd><dt>TxID</dt><dd><code>9f3c…a81e</code> <button class="btn s" data-toast="ブロックエクスプローラを開く（モック）">エクスプローラ</button></dd><dt>受取数量</dt><dd>0.00170417 BTC（請求と一致）</dd><dt>送金元</dt><dd><code>bc1p…3hq0</code></dd><dt>承認数</dt><dd>3 / 6</dd>${admin ? '<dt>アラート期限</dt><dd>2026-12-06 13:44（受付から120分）</dd>' : ''}</dl>`)}</div>
  <div class="sec">${card('経過', tl([['11:42:10','決済作成（端末 T-00231）'],['11:44:51','送金を検知 → <b>受付済み</b>'],['11:58:03','1承認'],['12:09:40','2承認'],['12:21:15','3承認'],['','6承認で確定 → 加盟店にメール通知', 1]]))}
  ${card('操作', `<div class="row"><button class="btn" data-go="c-receipt">レシート・領収書を表示</button><button class="btn" data-toast="メモを追加（モック）">メモを追加</button>${admin ? '<button class="btn o" data-toast="手動で完了（理由必須・操作ログ）（モック）">手動で完了にする</button>' : ''}</div>`)}</div>${MP.refundBlock(admin)}`;
def('a-tx-detail', 'admin', '取引詳細：P240102', [...A, ['取引管理','a-tx'], ['P240102','a-tx-detail']], () => MP.txDetail(true), [[D,'手動での状態変更は理由の入力を必須にし、操作ログに残します。']]);

def('a-alerts', 'admin', 'ブロックチェーンアラート', [...A, ['取引管理','a-tx'], ['アラート','a-alerts']], () => `${stat([['すべて',4],['未処理',3],['完了',1]], 1)}${tbl(['発生日時','種類','決済ID','加盟店','通貨','内容','状態'], [
  ['2026-12-06 12:10','承認遅延','P240102','民泊しらかわ',ico('BTC') + 'BTC','受付から90分経過、3/6承認',badge('未処理')],
  ['2026-12-06 10:02','不足入金','P240109','喫茶みなと',ico('ETH') + 'ETH','請求 0.0112 ETH に対し 0.0110 ETH',badge('未処理')],
  ['2026-12-05 18:40','期限後入金','—','ラーメン北斗',ico('XRP') + 'XRP','期限切れ後に宛先タグ一致の入金',badge('未処理')],
  ['2026-12-04 09:15','ノード接続エラー','—','—',ico('SOL') + 'SOL','監視APIに5分間接続できず（自動復旧）',badge('完了')]], {link:'a-tx-detail', act:[['詳細','a-tx-detail'],['対応済にする']], sel:[['種類',['承認遅延','不足入金','過剰入金','期限後入金','ノード接続エラー']]], date:1})}`,
  [[D,'同じアラートは加盟店画面にも表示し、メールでも通知します（監視系エラーは Admin のみ）。'],[Q,'アラートの通知先（メールアドレス・Slack など）を決めてください。']]);

def('a-settle', 'admin', 'プラットフォーム利用料（月次請求）', [...A, ['プラットフォーム利用料','a-settle']], () => `${steps(['11/30 月末締め','月末レート確定','請求額の確定','請求書発行・メール配信','入金消込・督促'], 1)}
  ${card('2026年11月分の月末レート確定', `${tbl(['通貨','CoinGecko#','CoinMarketCap#','bitFlyer#','確定レート（平均）#'], COINS.map(c => [ico(c) + c, c === 'JPYC' ? '—' : yen(FIX[c] * 1.0004), c === 'JPYC' ? '—' : yen(FIX[c] * .9997), c === 'JPYC' || c === 'SOL' ? '—' : yen(FIX[c] * .9999), `<b>${yen(FIX[c])}</b>`]), {nofilter:true})}<p class="hint">2026-11-30 23:59 時点で取得した値です。確定すると11月分の請求額が確定し、変更できません。</p><div class="row"><button class="btn p" data-toast="11月分のレートを確定しました（モック）">このレートで確定する</button><button class="btn" data-toast="レートを再取得（モック）">再取得</button></div>`)}
  ${kpis([['対象月','2026年11月','11/30締め'],['請求総額（確定後）','—','レート確定後に計算'],['前月分 入金済',yen(1012000),'186店'],['前月分 未入金・督促中',yen(272000),'26店']])}
  ${stat([['すべて',3],['入金済',1],['未入金',1],['督促中',1]])}
  ${tbl(['請求番号','加盟店','対象月','確定レート日','請求額（税込）#','支払期限','状態'], [['INV-2610-0001','喫茶みなと','2026-10','10/31',yen(4210),'2026-11-30',badge('入金済')],['INV-2610-0002','ラーメン北斗','2026-10','10/31',yen(3880),'2026-11-30',badge('未入金')],['INV-2609-0017','焼肉くろべえ','2026-09','09/30',yen(5120),'2026-10-31',badge('督促中')]], {link:'a-settle-detail', act:[['詳細','a-settle-detail'],['再送']], date:1})}
  ${card('督促の自動化', '<ul style="margin:0;padding-left:18px"><li>支払期限の7日前：お知らせメール</li><li>期限翌日：未入金のお知らせ（1回目）</li><li>期限＋7日：督促（2回目）、Admin にアラート</li><li>期限＋30日：Admin が利用停止を判断（自動停止はしない）</li></ul>')}`,
  [[D,'月末日に運営がレートを確定し、利用料（暗号資産建て）× 確定レートで円の請求額を確定します。'],[D,'請求書は翌月1日に加盟店画面へ発行し、同時にメール配信。支払期限は翌月末。'],[Q,'適格請求書（インボイス）の登録番号を請求書に記載します。番号を教えてください。'],[Q,'長期未入金時に自動で利用停止してよいか（案では Admin の判断）。']]);
def('a-settle-detail', 'admin', '請求書：INV-2611-0001', [...A, ['プラットフォーム利用料','a-settle'], ['INV-2611-0001','a-settle-detail']], () => `<div class="row" style="margin-bottom:12px">${badge('入金済')}<span class="hint">2026-12-03 入金（全銀CSVで消込）</span><span class="sp"></span><button class="btn" data-go="e-mail">送信したメールを見る</button><button class="btn" data-toast="請求書を再送（モック）">再送</button></div>${MP.feeInvoice()}`, []);

def('a-zengin', 'admin', '入金消込（全銀CSV）', [...A, ['プラットフォーム利用料','a-settle'], ['入金消込','a-zengin']], () => `${card('ファイルをアップロード', `<div class="form">${fld('入出金明細ファイル（全銀協フォーマット）','file')}${fld('照合の対象','select',{opts:['すべて（利用料請求・端末注文・代理店加盟金）','プラットフォーム利用料','端末注文','代理店加盟金']})}<div class="row"><button class="btn p" data-toast="読み込んで照合しました（モック）">読み込んで照合</button></div><p class="hint">振込名義の先頭の番号（加盟店コード・注文番号）と金額で自動照合し、一致しないものは手動で紐付けます。</p></div>`)}
  <h2>照合結果（例）</h2>${stat([['すべて',4],['完了',2],['要確認',1],['不足入金',1]])}${tbl(['入金日','振込名義','金額#','照合結果','紐付け先'], [['2026-12-03','M0001 ｷﾂｻﾐﾅﾄ',yen(4210),badge('完了'),'INV-2611-0001（利用料）'],['2026-12-04','O0078 ｺﾞｳﾄﾞｳｶﾞｲｼﾔﾃｽﾄ','（卸価格×3）',badge('完了'),'O-0078（端末注文）'],['2026-12-04','ﾔﾏﾀﾞ ﾀﾛｳ',yen(3880),badge('要確認'),'候補：INV-2611-0002'],['2026-12-04','ｶ)ﾃﾞﾓ',yen(10000),badge('不足入金'),'—']], {act:[['紐付け'],['取消']]})}`,
  [[Q,'取引銀行と、その銀行がダウンロードできる明細ファイルの実物（サンプル）を共有してください。全銀協フォーマットは銀行ごとに細部が異なるため、実物で検証します。'],[D,'利用料請求・端末注文・代理店加盟金の入金を、1つの画面でまとめて消し込みます。']]);

def('a-cashback', 'admin', 'キャッシュバック支払', [...A, ['プラットフォーム利用料','a-settle'], ['キャッシュバック','a-cashback']], () => `${kpis([['対象月','2026年11月',''],['支払対象','63店','1万円以上'],['支払総額',yen(384200),''],['繰越','149店','1万円未満']])}
  <div class="row" style="margin-bottom:10px"><button class="btn" data-toast="11月分を計算（モック）">11月分を計算</button><button class="btn" data-toast="振込データを作成（モック）">振込データ（全銀形式）を作成</button></div>
  ${tbl(['加盟店','決済回数#','対象決済額（円換算）#','キャッシュバック#','繰越分#','支払額#','状態'], [['喫茶みなと','48',ap(842100),yen(4130),yen(7020),yen(11150),badge('未処理')],['セレクトショップ灯','122',ap(2400000),yen(11980),yen(0),yen(11980),badge('未処理')],['ラーメン北斗','31',ap(310000),yen(1460),yen(2100),'—',badge('繰越')]], {act:[['詳細','m-cashback-detail']]})}${sample}`,
  [[Q,'キャッシュバックの原資と、利用料の請求と相殺するかどうか。']]);

def('a-agents', 'admin', '代理店管理', [...A, ['代理店管理','a-agents']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><a class="btn p" href="#a-agent-new">＋ 代理店を代理登録</a></div>
  ${stat([['すべて',5],['稼働中',4],['審査中',1],['停止中',0]])}${tbl(['代理店コード','代理店名','ランク','紹介加盟店#','保有端末#','状態'], AGENTS.map(a => [a[0], h(a[1]), a[2], a[4], a[5], badge(a[3])]), {link:'a-agent', act:[['詳細','a-agent'],['編集']], sel:[['ランク',RANKS]]})}${sample}`, [[D,'代理店詳細から、その代理店の精算・端末・注文・出荷指示・紹介加盟店・紹介代理店をすべて見られます。']]);
def('a-agent', 'admin', '代理店詳細：株式会社サンプルリンク', [...A, ['代理店管理','a-agents'], ['A-001','a-agent']], () => `<div class="row" style="margin-bottom:14px">${badge('稼働中')}<span class="hint">A-001 ／ L3 プレミアム ／ 紹介元 —</span><span class="sp"></span><button class="btn" data-toast="ランク変更（モック）">ランク変更</button><button class="btn" data-toast="編集（モック）">編集</button><button class="btn o" data-toast="利用停止（モック）">利用停止</button></div>
  ${tabsP([['概要', `${kpis([['今月の報酬（見込）',yen(151400),'端末3台＋継続'],['紹介加盟店の今月受取',ap(5233300),'現在レート'],['月額費用',yen(30000),''],['保有端末（未出荷）','3台','']])}${card('紹介加盟店の今月の受取数量', hbars(COINS.map(c => [ico(c) + c, MP.VOL[c] * RATE[c] / 10, fq(MP.VOL[c] / 9, c)])))}`],
    ['紹介加盟店', tbl(['加盟店','状態','今月件数#','今月受取（円換算）#','継続報酬#'], MERCHANTS.filter(m => m[5] === 'A-001').map(m => [h(m[1]), badge(m[4]), '48', ap(300000), yen(1800)]), {nofilter:true, act:[['詳細','a-merchant']]})],
    ['注文', tbl(['注文日','注文番号','台数#','状態'], [['2026-12-04','O-0081','5',badge('入金待ち')]], {nofilter:true, act:[['詳細','a-order']]})],
    ['出荷指示', tbl(['指示日','加盟店','端末番号','期限','状態'], [['2026-12-05','カフェ朝凪','T-00230','2026-12-12',badge('出荷待ち')]], {nofilter:true, act:[['詳細','a-ship']]})],
    ['報酬・精算', tbl(['対象月','支払額#','状態'], [['2026-11',yen(121400),badge('未処理')],['2026-10',yen(135900),badge('支払済')]], {nofilter:true, act:[['支払通知書','a-agent-pay']]})],
    ['口座情報', `<dl class="kv"><dt>振込口座</dt><dd>○○銀行 ○○支店 普通 ****567</dd><dt>インボイス登録番号</dt><dd>T（サンプル）</dd></dl>`]])}`, []);
def('a-agent-review', 'admin', '代理店審査', [...A, ['代理店管理','a-agents'], ['代理店審査','a-agent-review']], () => `${stat([['すべて',2],['審査中',1],['加盟金入金待ち',1],['完了',0]])}${tbl(['申込日','代理店名','希望ランク','申込経路','紹介者コード','加盟金#','入金','状態'], [['2026-12-02','株式会社モック販売','L4 エグゼクティブ','Webフォーム','A-001',yen(5000000),badge('未入金'),badge('審査中')],['2026-11-30','（サンプル）合同会社','L1 ベーシック','Admin代理登録','—',yen(0),'—',badge('審査中')]], {act:[['詳細'],['承認'],['却下']]})}
  ${card('承認時に自動で行うこと', '<ul style="margin:0;padding-left:18px"><li>代理店コード発行、代理店画面アカウント作成、<a href="#e-mail">通知メール送信</a></li><li>加盟金がある場合：加盟金の請求書を発行（振込先は「システム管理」で設定した口座）</li><li>紹介者がいる場合：加盟金の入金確認後に紹介報酬を計上</li></ul>')}`,
  [[D,'代理店審査はワンクリック承認の簡易フローにします。'],[Q,'加盟金の入金前に代理店を「稼働中」にしてよいか、入金確認後に稼働とするか。']]);
def('a-agent-new', 'admin', '代理店の代理登録', [...A, ['代理店管理','a-agents'], ['代理登録','a-agent-new']], () => regForm(true), [[D,'項目は Web の代理店申込フォームと同じで、紹介者コードを入力できます。']]);
def('a-agent-settle', 'admin', '代理店精算', [...A, ['代理店管理','a-agents'], ['代理店精算','a-agent-settle']], () => `<div class="row" style="margin-bottom:10px"><button class="btn" data-toast="11月分を計算（モック）">11月分を計算</button><button class="btn" data-toast="支払通知書を一括発行（モック）">支払通知書を一括発行</button><button class="btn" data-toast="振込データを作成（モック）">振込データ（全銀形式）を作成</button></div>
  ${tbl(['代理店','対象月','端末販売報酬#','継続報酬#','紹介報酬#','月額費用#','差引支払額#','状態'], [['株式会社サンプルリンク','2026-11',yen(120000),yen(31400),yen(0),'−' + yen(30000),yen(121400),badge('未処理')],['合同会社テストパートナーズ','2026-11',yen(60000),yen(9600),yen(58800),'−' + yen(10000),yen(118400),badge('未処理')],['個人事業 山田（サンプル）','2026-11',yen(0),yen(1200),yen(0),'−' + yen(3000),'−' + yen(1800),'請求']], {act:[['支払通知書','a-agent-pay']], date:1})}${sample}`,
  [[Q,'月額費用を報酬から差し引き、マイナスになる場合は請求書を発行する案です。この扱いでよいか。'],[Q,'代理店への報酬の支払日（例：翌月末）と、源泉徴収の要否（個人代理店の場合）。']]);
def('a-agent-pay', 'admin', '支払通知書：PN-2611-0001', [...A, ['代理店管理','a-agents'], ['代理店精算','a-agent-settle'], ['支払通知書','a-agent-pay']], () => MP.payNotice(), []);

const ORD = [['2026-12-05','O-0082','合同会社テストパートナーズ','2','新規受注'],['2026-12-04','O-0081','株式会社サンプルリンク','5','入金待ち'],['2026-12-02','O-0080','株式会社デモ商事','3','入金確認済'],['2026-11-28','O-0079','個人事業 山田（サンプル）','1','出荷準備中'],['2026-11-20','O-0078','合同会社テストパートナーズ','3','発送済'],['2026-11-10','O-0074','株式会社サンプルリンク','3','到着確認済'],['2026-11-02','O-0071','株式会社デモ商事','2','キャンセル']];
def('a-orders', 'admin', '受注管理（端末販売）', [...A, ['受注管理','a-orders']], () => `${stat([['すべて',ORD.length],['新規受注',1],['入金待ち',1],['入金確認済',1],['出荷準備中',1],['発送済',1],['到着確認済',1],['キャンセル',1]])}
  ${tbl(['注文日','注文番号','代理店','台数#','支払方法','入金','端末番号','配送','状態'], ORD.map(o => [o[0], o[1], h(o[2]), o[3], '銀行振込', ['新規受注','入金待ち'].includes(o[4]) ? badge('未入金') : o[4] === 'キャンセル' ? '—' : badge('入金済'), ['発送済','到着確認済','出荷準備中'].includes(o[4]) ? 'T-00228〜' : '未割当', ['発送済','到着確認済'].includes(o[4]) ? 'ヤマト 1234-…' : '—', badge(o[4])]), {link:'a-order', act:[['詳細','a-order']], date:1})}
  <div class="row" style="margin-top:12px"><a class="btn" href="#a-zengin">振込を全銀CSVで一括消込</a></div>`,
  [[D,'ネットショップの受注管理と同じ流れ：新規受注 → 入金待ち（請求書発行）→ 入金確認済 → 出荷準備中（端末番号を割当）→ 発送済（追跡番号）→ 到着確認済。'],[D,'各段階で代理店にメールを自動送信します（注文受付・請求書、入金確認、発送）。'],[Q,'代理店の端末卸価格と送料を教えてください。']]);
def('a-order', 'admin', '受注詳細：O-0081', [...A, ['受注管理','a-orders'], ['O-0081','a-order']], () => `${steps(['新規受注','入金待ち','入金確認済','出荷準備中','発送済','到着確認済'], 1)}
  <div class="sec"><div>${card('注文内容', `<dl class="kv"><dt>代理店</dt><dd><a href="#a-agent">A-001 株式会社サンプルリンク</a></dd><dt>注文日時</dt><dd>2026-12-04 15:20</dd><dt>商品</dt><dd>MinaPay 決済端末（ZCS Z108）× 5台</dd><dt>金額</dt><dd>（卸価格 要確認）</dd><dt>お届け先</dt><dd>〒000-0000 東京都（サンプル） 株式会社サンプルリンク 御中</dd></dl>`)}
  ${card('支払い', `<dl class="kv"><dt>支払方法</dt><dd>銀行振込（請求書 OI-0081）</dd><dt>支払期限</dt><dd>2026-12-11</dd><dt>入金</dt><dd>${badge('未入金')}</dd></dl><div class="row" style="margin-top:10px"><button class="btn" data-go="g-order-invoice">請求書PDF</button><button class="btn" data-toast="入金を手動で確認済みにする（モック）">手動で入金確認</button><a class="btn" href="#a-zengin">全銀CSVで消込</a></div>`)}</div>
  <div>${card('端末番号の割当（入金確認後）', `<div class="form">${[1,2,3,4,5].map(i => fld(`${i}台目 シリアル／APK固有ID`,'text',{ph:'Z108-24A00xx'})).join('')}<button class="btn" data-toast="割当を保存（モック）">割当を保存</button></div>`)}
  ${card('配送', `<div class="form">${fld('配送業者','select',{opts:['ヤマト運輸','佐川急便','日本郵便']})}${fld('追跡番号','text')}<button class="btn p" data-toast="発送済にしてメール送信（モック）">発送済にする（代理店へメール）</button></div>`)}</div></div>
  ${card('履歴', tl([['2026-12-04 15:20','代理店が注文 → 注文受付・請求書メールを自動送信'],['','入金確認 → 入金確認メール', 1],['','端末番号割当 → 出荷準備中', 1],['','発送 → 発送メール（追跡番号）', 1]]))}`, []);
def('a-ship', 'admin', '出荷指示（加盟店向け）', [...A, ['受注管理','a-orders'], ['出荷指示','a-ship']], () => `<div class="alert i">加盟店の審査が完了すると、紹介代理店の在庫端末から出荷指示が自動で作られ、代理店にメールと代理店画面で通知されます。</div>
  ${stat([['すべて',3],['出荷待ち',1],['発送済',1],['期限超過',1]])}${tbl(['指示日','加盟店','担当代理店','端末番号','出荷期限','代理店の出荷登録','状態'], [['2026-12-05','カフェ朝凪','A-001','T-00230','2026-12-12','未登録',badge('出荷待ち')],['2026-11-28','整体院ひだまり','A-003','T-00215','2026-12-05','2026-12-01 発送（ヤマト 1234-…）',badge('発送済')],['2026-11-20','（サンプル）商店','A-004','T-00201','2026-11-27','未登録',badge('督促中')]], {act:[['詳細'],['代理店に再通知']], date:1})}`,
  [[D,'代理店に在庫がない場合は、代理店に端末の注文を促すアラートを出します。'],[Q,'紹介代理店がいない加盟店（直販）の端末は、運営から直接出荷する扱いでよいか。']]);
def('a-devices', 'admin', '端末管理', [...A, ['端末管理','a-devices']], () => `${stat([['すべて',5],['稼働中',2],['出荷待ち',1],['在庫',1],['停止中',1]])}${tbl(['端末番号','シリアル','所有代理店','設置加盟店','アクティベート日','最終通信','アプリ版','状態'], [['T-00231','Z108-24A0091','A-003','<a href="#a-merchant">民泊しらかわ</a>','2026-10-02','1分前','2.0.0',badge('稼働中')],['T-00228','Z108-24A0088','A-001','<a href="#a-merchant">喫茶みなと</a>','2026-12-01','1分前','2.0.0',badge('稼働中')],['T-00230','Z108-24A0090','A-001','（カフェ朝凪へ出荷待ち）','—','—','—',badge('出荷待ち')],['T-00232','Z108-24A0092','A-001','—','—','—','—',badge('在庫')],['T-00190','Z108-24A0050','A-002','<a href="#a-merchant">焼肉くろべえ</a>','2026-07-11','12日前','1.8.0',badge('停止中')]], {link:'a-device', act:[['詳細','a-device'],['編集','a-device']], sel:[['所有代理店',['A-001','A-002','A-003','A-004']]]})}`,
  [[D,'名称を「端末台帳」から「端末管理」に変更。詳細画面から編集・加盟店や代理店への移動ができます。']]);
def('a-device', 'admin', '端末詳細：T-00228', [...A, ['端末管理','a-devices'], ['T-00228','a-device']], () => `<div class="row" style="margin-bottom:14px">${badge('稼働中')}<span class="hint">Z108-24A0088 ／ アプリ 2.0.0 ／ 最終通信 1分前</span><span class="sp"></span><button class="btn o" data-toast="遠隔停止（アクティベート無効化）（モック）">遠隔停止</button></div>
  <div class="sec">${card('端末情報（編集できます）', `<div class="form">${fld('端末番号','text',{v:'T-00228',ro:1})}${fld('シリアル／APK固有ID','text',{v:'Z108-24A0088'})}${fld('所有代理店','text',{v:'A-001 株式会社サンプルリンク',hint:'変更すると報酬の対象代理店も変わります'})}${fld('設置加盟店','text',{v:'M-0001 喫茶みなと'})}${fld('設置場所メモ','text',{v:'レジ1'})}${fld('メモ','textarea')}<button class="btn p" data-toast="保存しました（モック）">保存</button></div>`)}
  <div>${card('関連', `<div class="row"><a class="btn" href="#a-merchant">加盟店：喫茶みなと</a><a class="btn" href="#a-agent">代理店：サンプルリンク</a><a class="btn" href="#a-order">受注：O-0074</a></div>`)}${card('この端末の今月の受取', hbars(COINS.map(c => [ico(c) + c, 3 + c.length, `${c.length + 1}件`])))}${card('履歴', tl([['2026-11-10','運営 → A-001 へ発送（O-0074）'],['2026-11-29','A-001 → 喫茶みなと へ発送'],['2026-12-01 10:20','加盟店がアクティベート'],['2026-12-06 11:40','最終通信']]))}</div></div>`, []);

def('a-rates', 'admin', '為替レート管理', [...A, ['為替レート管理','a-rates']], () => `${tbl(['通貨','CoinGecko#','CoinMarketCap#','bitFlyer#','平均（採用）#','乖離','更新'], COINS.map(c => [ico(c) + c, c === 'JPYC' ? '—' : yen(RATE[c] * 1.0005), c === 'JPYC' ? '—' : yen(RATE[c] * .9996), c === 'JPYC' || c === 'SOL' ? '—' : yen(RATE[c] * .9999), c === 'JPYC' ? '¥1（固定）' : yen(RATE[c]), c === 'JPYC' ? '—' : '0.09%', '30秒前']), {nofilter:true})}
  <h2>月末確定レートの履歴</h2>${tbl(['対象月','確定日時','確定者','BTC#','ETH#','SOL#','XRP#'], [['2026-11','（未確定）','—','—','—','—','—'],['2026-10','2026-10-31 23:59','佐藤',yen(15020000),yen(531000),yen(22800),yen(351.2)]], {nofilter:true, act:[['詳細','a-settle']]})}
  ${card('設定', `<div class="form">${fld('更新間隔','select',{opts:['30秒','60秒','5分']})}${fld('決済時のレートの上乗せ（マークアップ）','text',{v:'1.0%',hint:'現行アプリの rate_markup_percent と同じ考え方'})}${fld('ソース間の乖離がこの値を超えたら決済を止めてアラート','text',{v:'2.0%'})}<button class="btn p" data-toast="保存しました（モック）">保存</button></div>`)}`,
  [[D,'3つ以上の API の平均を採用し、端末・オンライン決済とも同じレートを使います。'],[Q,'使う API の候補（CoinGecko / CoinMarketCap / 国内取引所など）。有料 API キーが必要なものがあります。'],[Q,'JPYC は 1円固定でよいか。']]);
def('a-master', 'admin', '料率・ランクマスタ', [...A, ['料率・ランクマスタ','a-master']], () => `<h2>プラットフォーム利用料</h2>${tbl(['項目','値','適用開始日'], [['標準の利用料率（税抜）',(MP.FEE * 100) + '%（サンプル）','2026-12-01'],['負担者の初期値','加盟店','2026-12-01'],['消費税','10%（画面・請求書は税込で表示）','2026-12-01'],['返金した決済','利用料・キャッシュバックとも対象（精算に含める）','2026-12-01']], {nofilter:true, act:[['編集']]})}
  <h2>代理店ランク</h2>${tbl(['ランク','加盟金#','月額費用#','端末販売報酬#','継続報酬','紹介報酬'], [['L1 ベーシック',yen(0),yen(3000),yen(20000),'0.2%','5%'],['L2 スタンダード',yen(398000),yen(10000),yen(30000),'0.4%','6%'],['L3 プレミアム',yen(980000),yen(30000),yen(40000),'0.6%','7%'],['L4 エグゼクティブ',yen(5000000),yen(50000),yen(50000),'0.8%','8%'],['L5 マスター',yen(10000000),yen(0),yen(60000),'1.0%','10%']], {nofilter:true, act:[['編集']]})}
  <h2>加盟店キャッシュバック</h2>${tbl(['月内の決済回数目','料率'], [['1回目','0.1%'],['2回目','0.2%'],['3回目','0.3%'],['4回目','0.4%'],['5回目以降','0.5%']], {nofilter:true, act:[['編集']]})}
  <h2>端末の価格・原価</h2>${tbl(['項目','税抜#','消費税#','税込#','適用開始日'], [['加盟店向け販売価格',yen(120000),yen(12000),yen(132000),'2026-12-01'],['代理店への卸価格','未設定','—','—','—'],['仕入原価（収益管理の原価に使用）',yen(30000),yen(3000),yen(33000),'2026-12-01'],['送料（1台あたり）','未設定','—','—','—']], {nofilter:true, act:[['編集'],['履歴']]})}
  ${card('端末の価格を編集', `<div class="form" style="max-width:640px"><div class="sec">${fld('項目','select',{opts:['加盟店向け販売価格','代理店への卸価格','仕入原価','送料']})}${fld('適用開始日','date',{req:1, v:'2027-01-01'})}</div><div class="sec">${fld('金額（税抜）','text',{req:1, v:'120,000'})}${fld('消費税率','select',{opts:['10%','8%','0%（非課税）']})}</div><p class="hint" style="margin:0">税込額は自動で計算します。適用開始日より前の注文・収益の計算は変わりません。</p><div class="row"><button class="btn p" data-toast="端末の価格を保存しました（モック）">保存する</button></div></div>`)}
  ${card('その他', `<div class="form">${fld('キャッシュバック支払の最低額','text',{v:'10,000円'})}${fld('消費税率（利用料・端末・会費）','select',{opts:['10%']})}</div>`)}`,
  [[D,'料率・価格は「適用開始日」付きで履歴管理し、過去の計算が変わらないようにします。'],[D,'端末の販売価格・卸価格・仕入原価・送料は、運営がこの画面でいつでも編集できます（税抜で入力し、税込を自動計算）。'],[D,'画面の金額は税込で表示します（利用料・端末代・会費）。']]);
def('a-staff', 'admin', '担当者管理', [...A, ['担当者管理','a-staff']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><button class="btn p" data-toast="担当者を追加（モック）">＋ 担当者を追加</button></div>
  ${tbl(['氏名','メール','権限','2段階認証','最終ログイン','状態'], [['佐藤（サンプル）','sato@example.com','スーパー管理者','設定済','今日 09:12',badge('有効')],['鈴木（サンプル）','suzuki@example.com','審査担当','設定済','昨日 18:40',badge('有効')],['田中（サンプル）','tanaka@example.com','閲覧のみ','未設定','—',badge('停止中')]], {act:[['詳細'],['編集']], sel:[['権限',['スーパー管理者','管理者','審査担当','経理担当','閲覧のみ']]]})}
  ${card('権限一覧', tbl(['権限','できること'], [['スーパー管理者','すべて（担当者・システム設定を含む）'],['管理者','システム設定以外すべて'],['審査担当','加盟店・代理店の審査、変更申請'],['経理担当','利用料請求・入金消込・報酬支払・レート確定'],['閲覧のみ','閲覧とCSV出力のみ']], {nofilter:true}))}`,
  [[Q,'権限の種類はこの5つでよいか。現行DBは super / admin / viewer の3種類なので追加が必要です。']]);
def('a-system', 'admin', 'システム管理', [...A, ['システム管理','a-system']], () => tabsP([
  ['メール設定', card('メール送信（SMTP）', `<div class="form">${fld('送信サーバー','text',{v:'sv17308.xserver.jp'})}${fld('送信元アドレス','email',{v:'no-reply@minapay-crypto.com'})}${fld('送信元の名前','text',{v:'みなペイ Crypto'})}<div class="row"><button class="btn" data-toast="テスト送信（モック）">テスト送信</button><button class="btn p" data-toast="保存しました（モック）">保存</button><a class="btn" href="#e-mail">メールテンプレートを見る</a></div></div>`)],
  ['振込先口座', card('運営の振込先口座（利用料・端末代・加盟金）', `<div class="form">${fld('銀行名・支店','text',{ph:'未設定'})}${fld('口座種別・番号','text',{ph:'未設定'})}${fld('口座名義（カナ）','text',{ph:'未設定'})}<button class="btn p" data-toast="保存しました（モック）">保存</button></div>`)],
  ['運営ウォレット', card('運営の受取ウォレット（将来：端末の暗号資産購入用）', `<div class="form">${COINS.map(c => fld(c + ' アドレス','text',{ph:'未設定'})).join('')}</div>`)],
  ['端末アプリ配信', tbl(['バージョン','公開日','配信対象','状態'], [['2.0.0','2026-12-01','全端末',badge('有効')],['1.8.0','2026-11-10','—','期限切れ']], {nofilter:true, act:[['詳細']]})],
  ['メンテナンス', card('', `<div class="form">${fld('メンテナンス表示','select',{opts:['オフ','オン（Admin以外はメンテナンス画面）']})}${fld('お知らせ文','textarea')}</div>`)],
  ['操作ログ', tbl(['日時','操作者','画面','内容'], [['2026-12-06 09:12','佐藤','ログイン',''],['2026-12-05 13:40','佐藤','加盟店審査','R-1093 書類確認完了']], {date:1})]]),
  [[D,'Admin・加盟店・代理店のすべての操作を操作ログに残します。']]);
def('a-update', 'admin', 'システムアップデート', [...A, ['システムアップデート','a-update']], () => `<div class="sec">${card('現在のバージョン', `<dl class="kv"><dt>システム＋Web</dt><dd>v2.0.0（2026-12-01 適用）</dd><dt>DB スキーマ</dt><dd>v12</dd><dt>PHP</dt><dd>8.2</dd></dl>`)}
  ${card('アップデートを適用', `<div class="form">${fld('アップデートファイル（zip：システムとWebを一括）','file')}<p class="hint" style="margin:0">zip は GitHub の正式なリリースから作られたものだけを受け付けます（署名を確認）。</p><button class="btn p" data-toast="検証を開始（モック）">検証して適用</button></div>`)}</div>
  ${card('適用の手順（自動）', steps(['zip の署名・内容を検証','現在のファイルとDBをバックアップ','メンテナンス表示に切替','ファイル展開・DBマイグレーション','動作確認・メンテナンス解除'], -1))}
  <h2>適用履歴</h2>${tbl(['日時','バージョン','適用者','結果'], [['2026-12-01 02:10','v2.0.0','佐藤',badge('完了')],['2026-11-15 02:05','v1.9.1','佐藤',badge('完了')]], {nofilter:true, act:[['変更内容'],['この版に戻す']]})}`,
  [[D,'システム（Admin・加盟店・代理店・API）と Web（公開サイト）を1つの zip で更新します。'],[D,'zip は GitHub のコードから自動で作ります。サーバー上のファイルを直接編集する運用はやめ、ローカルとサーバーの食い違いを防ぎます。'],[D,'失敗したときは自動でバックアップから元に戻します。']]);
}
