/* Screens added in v3: 2-step verification, manual refund records, operator revenue. */
{
const {h, yen, ap, COINS, RATE, VOL, CNT, FEE, fq, ico, cq, badge, tbl, stat, kpis, card, fld, tabsP, steps, bars, hbars, tl, sample, coinCards, def, on} = MP;
const D = '決定', Q = '要確認';
const A = [['Admin','a-dash']], M = [['加盟店管理画面','m-dash']], G = [['代理店管理画面','g-dash']];

/* ---------- 2-step verification (all portals) ---------- */
const PORT = {a:['Admin 管理画面','a-dash',A,'admin','sato@example.com'], m:['加盟店管理画面','m-dash',M,'merchant','owner@example.com'], g:['代理店管理画面','g-dash',G,'agent','partner@example.com']};
const mask = e => e.replace(/^(.).*@/, '$1***@');
const codeBox = (p, kind) => `<div class="login"><img class="lg" src="img/logo.png" alt="みなペイ Crypto"><p class="sub">${h(PORT[p][0])}：2段階認証</p><div class="form">
  ${kind === 'mail' ? `<p style="margin:0">登録メールアドレス <b>${mask(PORT[p][4])}</b> に6桁の確認コードを送りました（有効期限10分）。</p>` : `<p style="margin:0">認証アプリ（Google Authenticator など）に表示されている6桁のコードを入力してください。</p>`}
  <div class="otp" aria-label="確認コード6桁">${[1,2,3,4,5,6].map(i => `<input inputmode="numeric" maxlength="1" aria-label="${i}桁目" value="${i < 4 ? i * 2 : ''}">`).join('')}</div>
  ${p === 'a' ? '' : '<label class="chk"><input type="checkbox"> このブラウザでは30日間コードを省略する</label>'}
  <button class="btn p w" data-go="${PORT[p][1]}">確認してログイン</button>
  ${kind === 'mail' ? '<button class="btn w" data-toast="確認コードを再送しました（モック）">コードを再送（60秒後に可能）</button>' : '<a class="hint" href="#" data-toast="メールでコードを受け取る（モック）" style="text-align:center">認証アプリが使えない場合：メールでコードを受け取る</a>'}
  <a class="hint" href="#" data-toast="バックアップコード入力（モック）" style="text-align:center">バックアップコードを使う</a></div></div>`;
for (const p of ['a','m','g']) {
  def(p + '-2fa', PORT[p][3], '2段階認証（ログイン2段目）', [...PORT[p][2], ['2段階認証', p + '-2fa']], () => `<p>ID・パスワードの次に表示する画面です。標準はメール、認証アプリを設定した人は認証アプリのコードを入力します。</p>${tabsP([['メール（標準）', codeBox(p, 'mail')], ['認証アプリ（設定した場合）', codeBox(p, 'app')]])}`,
    [[D,'2段階認証は Admin・加盟店・代理店の全員に必須。方法はメールが標準で、各自の「セキュリティ」画面で認証アプリ（Google Authenticator など）に切り替えられます。'],[D,'コードは6桁・有効期限10分・5回間違えると15分ロック。'],[D,'加盟店・代理店は「このブラウザでは30日間コードを省略する」を選べます。Admin は毎回入力します。']]);
  def(p + '-security', PORT[p][3], 'セキュリティ（ログイン・2段階認証）', [...PORT[p][2], ['セキュリティ', p + '-security']], () => `
    ${card('2段階認証の方法', `<div class="opts">
      <label class="opt on"><input type="radio" name="mf${p}" checked><b>メール（標準）</b><span class="hint">ログインのたびに ${mask(PORT[p][4])} へ確認コードを送ります。</span></label>
      <label class="opt"><input type="radio" name="mf${p}"><b>認証アプリ</b><span class="hint">Google Authenticator・Microsoft Authenticator など。メールより安全で、メールが届かない時も使えます。</span></label></div>`)}
    ${card('認証アプリを設定する', `${steps(['アプリを入れる','QRを読み取る','コードで確認','バックアップコード保存'], 1)}<div class="sec" style="margin-top:12px"><div style="text-align:center"><div class="qrbox" style="width:160px;height:160px;margin:auto">${MP.qrSvg()}</div><p class="hint">読み取れない場合のキー<br><code>JBSW Y3DP EHPK 3PXP</code></p></div><div class="form">${fld('アプリに表示された6桁のコード','text',{req:1, ph:'123456'})}<button class="btn p" data-toast="認証アプリを有効にしました（モック）">確認して有効にする</button><p class="hint">有効にすると、次回から認証アプリのコードでログインします。メールでの受け取りは「アプリが使えない場合」の予備として残ります。</p></div></div>`)}
    ${card('バックアップコード', `<p class="hint" style="margin-top:0">スマホを紛失した時に1回ずつ使えるコードです（10個）。</p><div class="row"><button class="btn" data-toast="バックアップコードを発行（モック）">発行する</button><button class="btn" data-toast="ダウンロード（モック）">ダウンロード</button></div>`)}
    ${card('ログイン履歴', tbl(['日時','方法','IPアドレス','ブラウザ','結果'], [['2026-12-06 09:12','メール','203.0.113.24','Chrome / Mac',badge('完了')],['2026-12-05 18:40','メール','203.0.113.24','Safari / iPhone',badge('完了')],['2026-12-05 03:11','—','198.51.100.7','不明',badge('却下')]], {nofilter:true}))}
    ${card('パスワード', `<div class="form" style="max-width:420px">${fld('現在のパスワード','password')}${fld('新しいパスワード','password',{hint:'12文字以上、英字と数字を含む'})}<button class="btn" data-toast="パスワードを変更しました（モック）">変更する</button></div>`)}`,
    [[D,'認証アプリへの切替・解除・バックアップコード発行は、現在のパスワードとコードの再入力を求め、本人にメールで通知します。'],[D,'認証アプリを失くした場合はバックアップコード、それも無い場合は Admin が本人確認のうえメール方式に戻します（操作ログに記録）。']]);
}

/* ---------- Refunds: manual records (non-custodial) ---------- */
const RF = [
  ['2026-12-05 16:20','RF-0012','P240088','ETH',0.0213,10900,'暗号資産（同じ通貨）','0x8a1f…c42d','返金済','店長 A'],
  ['2026-12-04 12:02','RF-0011','P240071','XRP',31.5,10780,'現金','—','返金済','スタッフ B'],
  ['2026-12-04 10:40','RF-0010','P240066','BTC',0.00041,5960,'銀行振込','—','対応中','店長 A'],
  ['2026-12-02 19:15','RF-0009','P240041','JPYC',3300,3300,'暗号資産（同じ通貨）','0x51be…77a0','返金済','店長 A'],
  ['2026-12-01 11:03','RF-0008','P240020','SOL',0.21,4510,'暗号資産（同じ通貨）','—','取消済','店長 A']];
const rfRows = (adm) => RF.map(r => [r[0], h(r[1]), `<a href="#${adm ? 'a' : 'm'}-tx-detail">${r[2]}</a>`, ...(adm ? ['喫茶みなと'] : []), cq(r[3], r[4], r[5]), r[6], yen(r[5]), r[7] === '—' ? '—' : `<code>${r[7]}</code>`, badge(r[8]), r[9]]);
const RFCOLS = adm => ['記録日時','返金ID','決済ID', ...(adm ? ['加盟店'] : []), '元の決済（数量・円換算）','返金方法','返金額（円）#','返金のTxHash','状態','担当'];
const rfNotes = [[D,'返金した決済も、プラットフォーム利用料・キャッシュバックの対象のまま月次精算に含めます。'],[D,'暗号資産の決済はブロックチェーン上で取り消せません。またノンカストディのため、代金はすでに加盟店のウォレットに入っています。返金は加盟店が自分で行い、このシステムには「返金の記録」を残します（システムは送金しません）。'],[D,'決済そのものの状態（完了）は変えず、別に「返金状況」（なし／返金対応中／一部返金済／全額返金済）を持たせます。'],[D,'記録は削除できません。誤りは「取消」（理由必須）で無効にし、編集・取消の履歴をすべて残します。']];

def('m-refunds', 'merchant', '返金管理', [...M, ['返金管理','m-refunds']], () => `<div class="alert i">暗号資産の決済は取り消せないため、返金はお店からお客様へ<b>個別に</b>行い、その内容をここに記録します。記録すると取引の「返金状況」に反映されます。</div>
  <div class="row" style="margin-bottom:12px"><span class="sp"></span><a class="btn p" href="#m-tx">＋ 取引を選んで返金を記録</a></div>
  ${stat([['すべて',5],['対応中',1],['返金済',3],['取消済',1]])}
  ${tbl(RFCOLS(false), rfRows(false), {link:'m-refund', act:[['詳細','m-refund'],['編集','m-refund-new']], date:1, sel:[['返金方法',['暗号資産（同じ通貨）','暗号資産（別の通貨）','現金','銀行振込','その他']],['通貨',COINS]]})}${sample}`, rfNotes);

const methodPane = {
  crypto: `<div class="sec">${fld('返金する通貨','select',{opts:['ETH（元の決済と同じ）','BTC','SOL','XRP','JPYC']})}${fld('返金した数量','text',{req:1, v:'0.0213', hint:'手数料（ガス代）はお店の負担です。'})}</div>
    <div class="sec">${fld('送金元（お店のウォレット）','select',{opts:['登録済み ETH ウォレット 0x3b…91fe','その他のウォレット']})}${fld('返金先アドレス（お客様）','text',{req:1, v:'0x7c2e…a913', hint:'元の決済の送金元が取引所のアドレスだと届かないことがあります。お客様に受取アドレスを確認してください。'})}</div>
    <div class="sec">${fld('トランザクションハッシュ（TxHash）','text',{v:'0x8a1f…c42d', hint:'送金後に入力。送金前は空欄で「対応中」として保存できます。'})}${fld('送金日時','datetime-local',{v:'2026-12-05T16:12'})}</div>
    <div class="alert ok" style="margin-top:4px">チェーン上で確認：このハッシュの送金があり、送金先と数量が入力内容と一致しています（2026-12-05 16:21 確認）</div>`,
  cash: `<div class="sec">${fld('返金日時','datetime-local',{req:1, v:'2026-12-04T12:00'})}${fld('受け取った方（お客様名など・任意）','text')}</div>${fld('控え（受領書の写真など・任意）','file')}`,
  bank: `<div class="sec">${fld('振込日','date',{req:1})}${fld('振込先（お客様）','text',{ph:'○○銀行 ○○支店 普通 ****'})}</div>${fld('振込の控え（任意）','file')}`,
  other: `${fld('返金の方法（具体的に）','text',{req:1, ph:'例：次回利用時に値引き'})}`};
const MLAB = {crypto:'暗号資産で返金', cash:'現金で返金', bank:'銀行振込で返金', other:'その他'};
let rfm = 'crypto';
const rfForm = () => `<div class="form" style="max-width:820px">
  ${card('元の決済', `<dl class="kv"><dt>決済ID</dt><dd><a href="#m-tx-detail">P240088</a>（2026-12-02 14:31・端末 T-00228）</dd><dt>受け取った数量</dt><dd>${cq('ETH', 0.0213, 10900)}</dd><dt>決済時レート</dt><dd>1 ETH ${ap(511700)}</dd><dt>送金元（お客様）</dt><dd><code>0x7c2e…a913</code></dd><dt>これまでの返金</dt><dd>なし</dd></dl>`)}
  ${card('返金の内容', `<div class="sec">${fld('返金の範囲','select',{opts:['全額','一部']})}${fld('返金額（円・記録用）','text',{req:1, v:'10,900', hint:'帳簿・レポート用の円の金額です。'})}</div>
    ${fld('理由','select',{opts:['お客様都合のキャンセル','商品・サービスの不備','過剰入金の返還','二重払い','期限切れ後の入金の返還','その他']})}
    <label style="font-size:13px;font-weight:600;display:block;margin:14px 0 6px">返金方法 <span class="req">*</span></label>
    <div class="opts" role="radiogroup">${Object.entries(MLAB).map(([k, l]) => `<button type="button" class="opt ${k === rfm ? 'on' : ''}" data-h="rfm" data-v="${k}" role="radio" aria-checked="${k === rfm}"><b>${l}</b></button>`).join('')}</div>
    <div id="rfpane" style="margin-top:14px">${methodPane[rfm]}</div>`)}
  ${card('メモ・状態', `${fld('メモ（社内用）','textarea',{v:'12/2 お客様より電話。注文取り消しのため全額返金。'})}<div class="sec">${fld('状態','select',{opts:['返金済','対応中（これから返金する）']})}<label class="chk" style="align-self:end"><input type="checkbox" checked> お客様に返金完了メールを送る（メールアドレスが分かる場合）</label></div>
    <div class="row"><button class="btn p" data-toast="返金を記録しました（モック）">返金を記録する</button><a class="btn" href="#m-tx-detail">戻る</a></div>`)}</div>`;
on('rfm', b => { rfm = b.dataset.v; b.parentElement.querySelectorAll('.opt').forEach(x => { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', x === b); }); document.getElementById('rfpane').innerHTML = methodPane[rfm]; });
def('m-refund-new', 'merchant', '返金を記録：P240088', [...M, ['取引管理','m-tx'], ['P240088','m-tx-detail'], ['返金を記録','m-refund-new']], rfForm,
  [[D,'返金方法は「暗号資産・現金・銀行振込・その他」から選び、方法ごとに必要な項目だけを出します。'],[D,'暗号資産で返金した場合は TxHash を記録します。入力されたハッシュはチェーン上で存在・送金先・数量を自動で照合し、結果を表示します（記録の裏付け用。照合できなくても保存は可能）。'],[D,'返金額は「円（記録用）」で必ず残し、暗号資産で返した場合は数量も残します。'],[D,'返金した決済も、プラットフォーム利用料・キャッシュバックの対象のまま月次精算に含めます（返金記録は精算に影響しません）。']]);

const rfDetail = (adm) => `<div class="card"><div class="hero">${ico('ETH', '')}<div><div class="q">0.0213 ETH を返金</div><div class="y">返金額 ${yen(10900)}（記録用）／ 暗号資産（同じ通貨）</div></div><span class="sp"></span>${badge('返金済')}</div></div>
  <div class="sec">${card('返金の内容', `<dl class="kv"><dt>返金ID</dt><dd>RF-0012</dd><dt>元の決済</dt><dd><a href="#${adm ? 'a' : 'm'}-tx-detail">P240088</a>（全額返金 → 返金状況：全額返金済）</dd>${adm ? '<dt>加盟店</dt><dd><a href="#a-merchant">M-0001 喫茶みなと</a></dd>' : ''}<dt>理由</dt><dd>お客様都合のキャンセル</dd><dt>送金元</dt><dd><code>0x3b…91fe</code>（登録済みウォレット）</dd><dt>返金先</dt><dd><code>0x7c2e…a913</code></dd><dt>TxHash</dt><dd><code>0x8a1f…c42d</code> <button class="btn s" data-toast="ブロックエクスプローラを開く（モック）">エクスプローラ</button></dd><dt>チェーン照合</dt><dd>${badge('完了')} 送金先・数量が一致</dd><dt>メモ</dt><dd>12/2 お客様より電話。注文取り消しのため全額返金。</dd><dt>お客様への通知</dt><dd>返金完了メール送信済（12/05 16:20）</dd></dl>`)}
  ${card('履歴（変更・取消もすべて残ります）', tl([['12/02 15:05','店長 A：返金を記録（対応中）'],['12/05 16:12','店長 A がウォレットから送金'],['12/05 16:20','店長 A：TxHash を入力 → 返金済'],['12/05 16:21','チェーン照合 OK']]))}</div>
  ${adm ? '<p class="hint">Admin は閲覧のみです（加盟店とお客様の間の返金のため）。</p>' : `<div class="row"><a class="btn" href="#m-refund-new">編集</a><button class="btn o" data-toast="記録を取消（理由必須）（モック）">記録を取消</button><button class="btn" data-toast="返金控えPDF（モック）">返金控え（PDF）</button></div>`}`;
def('m-refund', 'merchant', '返金の記録：RF-0012', [...M, ['返金管理','m-refunds'], ['RF-0012','m-refund']], () => rfDetail(false), [[D,'取消した記録も一覧に「取消済」として残ります。']]);
def('a-refunds', 'admin', '返金記録（全加盟店）', [...A, ['取引管理','a-tx'], ['返金記録','a-refunds']], () => `${kpis([['今月の返金記録','5件','対応中 1件'],['返金額（記録）',yen(35450),'決済額の 0.2%'],['暗号資産での返金','3件','チェーン照合 OK 2件'],['返金の多い加盟店','喫茶みなと','5件']])}${tbl(RFCOLS(true), rfRows(true), {link:'a-refund', act:[['詳細','a-refund']], date:1, sel:[['状態',['対応中','返金済','取消済']]]})}${sample}`,
  [[D,'Admin は全加盟店の返金記録を閲覧・CSV出力できます（編集はしない）。返金が多い加盟店は審査・モニタリングの参考にします。'], ...rfNotes.slice(0, 1)]);
def('a-refund', 'admin', '返金の記録：RF-0012', [...A, ['取引管理','a-tx'], ['返金記録','a-refunds'], ['RF-0012','a-refund']], () => rfDetail(true), []);

/* refund block shown inside the payment detail */
MP.refundBlock = (admin) => card('返金', `<dl class="kv"><dt>返金状況</dt><dd>${badge('なし')} <span class="hint">確定後に返金を記録できます</span></dd></dl>
  <div class="row">${admin ? '<a class="btn" href="#a-refunds">返金記録の一覧</a>' : '<a class="btn" href="#m-refund-new">返金を記録</a><a class="btn" href="#m-refunds">返金管理へ</a>'}</div>
  <p class="hint">暗号資産の決済は取り消せません。返金はお店のウォレットからの送金・現金などで個別に行い、ここに記録します。</p>`);

/* ---------- Operator revenue ---------- */
const NOV = {fee:[1284000,1012000], term:[14 * 132000,1584000], join:[398000,398000], mon:[186000,176000]};
const SALES = NOV.fee[0] + NOV.term[0] + NOV.join[0] + NOV.mon[0];
const COST = {term:420000, cont:384500, ref:19900, cb:384200, cogs:14 * 33000}; // cogs: 14 units x cost 30,000 + tax
const COSTS = COST.term + COST.cont + COST.ref + COST.cb + COST.cogs;
const unpaid = Object.values(NOV).reduce((s, [a, b]) => s + a - b, 0);
const feeNow = COINS.reduce((s, c) => s + VOL[c] * MP.FEEI * RATE[c], 0);
MP.REV = {SALES, COSTS, unpaid, feeNow};
const feeVol = Object.fromEntries(COINS.map(c => [c, VOL[c] * MP.FEEI]));
def('a-revenue', 'admin', '収益管理', [...A, ['収益管理','a-revenue']], () => `<div class="filters" style="margin-bottom:14px"><select aria-label="対象月"><option>2026年11月（確定）</option><option>2026年12月（今月・発生中）</option><option>2026年10月</option></select><select aria-label="集計基準"><option>請求ベース（発生した月）</option><option>入金ベース（入金された月）</option></select><span class="sp"></span><button class="btn" data-csv>CSV</button><button class="btn" data-toast="会計ソフト用の仕訳CSV（モック）">仕訳CSV</button></div>
  ${kpis([['11月の売上（税込）', yen(SALES), '利用料・端末・代理店'],['11月の支払・原価（税込）', yen(COSTS), '報酬・CB・端末仕入原価'],['差引（粗利・税込）', yen(SALES - COSTS), '売上 − 支払・原価'],['未回収', `<span style="color:var(--red)">${yen(unpaid)}</span>`, '請求済・未入金']])}
  <div>${card('売上の内訳（2026年11月・税込）', tbl(['収益の種類','件数#','請求額#','入金済#','未入金#'], [
    ['プラットフォーム利用料','212店',yen(NOV.fee[0]),yen(NOV.fee[1]),yen(NOV.fee[0] - NOV.fee[1])],
    ['端末販売（税込 ¥132,000 × 14台・仮）','14台',yen(NOV.term[0]),yen(NOV.term[1]),yen(NOV.term[0] - NOV.term[1])],
    ['代理店加盟金','1件（L2）',yen(NOV.join[0]),yen(NOV.join[1]),'¥0'],
    ['代理店月会費','38社',yen(NOV.mon[0]),yen(NOV.mon[1]),yen(NOV.mon[0] - NOV.mon[1])],
    ['<b>合計</b>','',`<b>${yen(SALES)}</b>`,`<b>${yen(SALES - unpaid)}</b>`,`<b>${yen(unpaid)}</b>`]], {nofilter:true, act:[['明細']]}))}
  ${card('支払・原価の内訳（2026年11月・税込）', tbl(['種類','対象#','金額#','状態'], [
    ['代理店：端末報酬','14台',yen(COST.term),badge('未処理')],['代理店：継続報酬','38社',yen(COST.cont),badge('未処理')],['代理店：紹介報酬','1件',yen(COST.ref),badge('未処理')],['加盟店：キャッシュバック','63店',yen(COST.cb),badge('未処理')],['端末の仕入原価（税込 ¥33,000 × 14台）','14台',yen(COST.cogs),'—'],['<b>合計</b>','',`<b>${yen(COSTS)}</b>`,'']], {nofilter:true}))}</div>
  <div class="sec">${card('月別の売上と粗利（直近12か月）', bars([1.1,1.3,1.4,1.6,1.9,2.0,2.2,2.5,2.4,2.9,3.1,3.5], ['1月','','','4月','','','7月','','','10月','','11月'], 11) + '<p class="hint" style="margin:6px 0 0">単位：百万円（サンプル）</p>')}
  ${card('売上の構成（11月）', hbars([['プラットフォーム利用料', 36, '36%'],['端末販売', 47, '47%'],['代理店加盟金', 11, '11%'],['代理店月会費', 5, '5%']]))}</div>
  ${coinCards(feeVol, CNT, '今月発生中のプラットフォーム利用料（税込・暗号資産建て・12/1〜12/6）')}
  <div class="alert i">今月の利用料は暗号資産建てで発生し、月末日に運営がレートを確定して円の請求額が決まります（上の円換算は現在レートでの目安）。</div>
  <div>${card('利用料の多い加盟店（11月）', tbl(['加盟店','決済額（円換算）#','利用料#','入金'], [['セレクトショップ灯',ap(2400000),yen(24000),badge('入金済')],['焼肉くろべえ',ap(1920000),yen(19200),badge('未入金')],['民泊しらかわ',ap(1650000),yen(16500),badge('入金済')],['喫茶みなと',ap(842100),yen(8421),badge('入金済')]], {nofilter:true, link:'a-merchant'}))}
  ${card('代理店別（11月）', tbl(['代理店','売上（端末・会費）#','支払（報酬）#'], [['A-001 株式会社サンプル販売',yen(690000),yen(214000)],['A-002 合同会社テストパートナーズ',yen(408000),yen(156200)],['A-004 デモ商事',yen(250000),yen(88000)]], {nofilter:true, link:'a-agent'}))}</div>${sample}`,
  [[D,'収益は「プラットフォーム利用料・端末販売・代理店加盟金・代理店月会費」、支払は「代理店報酬（端末・継続・紹介）・キャッシュバック」で集計し、差引を出します。'],[D,'請求ベース（発生月）と入金ベース（入金月）を切り替えられます。'],[D,'金額はすべて税込で表示します。'],[D,'端末の仕入原価は「料率・ランクマスタ」で運営が編集でき、その値で原価を計算します（初期値 ¥30,000 税抜）。返金した決済の利用料・キャッシュバックも集計に含めます。'],[Q,'代理店への端末卸価格（サンプルは ¥120,000 税抜で計算。マスタで後から設定できます）。'],[Q,'会計ソフトは未定。決まったら仕訳CSVの形式を合わせます。']]);
}
// Keep radio-card highlight in sync (2-step method selector etc.)
document.addEventListener('change', e => { const r = e.target; if (r.type === 'radio' && r.closest('.opt')) r.closest('.opts').querySelectorAll('.opt').forEach(o => o.classList.toggle('on', o.contains(r))); });
