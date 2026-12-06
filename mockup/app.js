{
/* ===== helpers ===== */
const h = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const yen = n => '¥' + Math.round(n).toLocaleString('ja-JP');
const COINS = ['BTC','ETH','SOL','XRP','JPYC'];
const COIN_NAME = {BTC:'Bitcoin',ETH:'Ethereum',SOL:'Solana',XRP:'XRP Ledger',JPYC:'JPYC (Ethereum)'};
// required confirmations per mode (values taken from the Android app's PaymentMonitor)
const NEED = {BTC:[0,1,6],ETH:[0,1,12],SOL:[0,1,32],XRP:[0,1,1],JPYC:[0,1,12]};
const MODES = ['スピード','ノーマル','セキュリティ'];
let seed = 7; const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
const pick = a => a[Math.floor(rnd() * a.length)];

/* ===== sample data (fictional) ===== */
const MERCHANTS = [
  ['M-0001','喫茶みなと','飲食','端末+オンライン','稼働中','A-001','ノーマル'],
  ['M-0002','ラーメン北斗','飲食','端末','稼働中','A-001','スピード'],
  ['M-0003','セレクトショップ灯','小売','端末+オンライン','稼働中','A-002','ノーマル'],
  ['M-0004','民泊しらかわ','宿泊','オンライン','稼働中','A-003','セキュリティ'],
  ['M-0005','ネイルサロン凪','美容','端末','審査中','A-002','ノーマル'],
  ['M-0006','オンライン古書いろは','EC','オンライン','稼働中','—','セキュリティ'],
  ['M-0007','焼肉くろべえ','飲食','端末','停止中','A-001','ノーマル'],
  ['M-0008','ゲストハウス港','宿泊','端末+オンライン','審査中','A-004','ノーマル'],
  ['M-0009','整体院ひだまり','サービス','端末','稼働中','A-003','スピード'],
  ['M-0010','雑貨店そよかぜ','小売','端末','書類不備','A-004','ノーマル'],
];
const AGENTS = [
  ['A-001','株式会社サンプルリンク','L3 プレミアム','稼働中',14,3],
  ['A-002','合同会社テストパートナーズ','L2 スタンダード','稼働中',8,1],
  ['A-003','個人事業 山田（サンプル）','L1 ベーシック','稼働中',4,0],
  ['A-004','株式会社デモ商事','L2 スタンダード','稼働中',6,0],
  ['A-005','株式会社モック販売','L4 エグゼクティブ','審査中',0,0],
];
const TX = [];
for (let i = 0; i < 36; i++) {
  const m = pick(MERCHANTS.filter(x => x[4] === '稼働中'));
  const coin = pick(COINS), mode = MODES.indexOf(m[6]);
  const need = NEED[coin][mode];
  const st = i === 2 ? '承認待ち' : i === 5 ? '要確認' : i === 9 ? '不足入金' : i === 13 ? '期限切れ' : '完了';
  const conf = st === '承認待ち' ? Math.max(1, need - 3) : st === '完了' ? need : 0;
  const amt = Math.round((800 + rnd() * 48000) / 10) * 10;
  TX.push({id:'P' + (240100 + i), d:`2026-12-${String(6 - Math.floor(i / 8)).padStart(2,'0')} ${String(9 + (i * 7) % 12).padStart(2,'0')}:${String((i * 13) % 60).padStart(2,'0')}`,
    m:m[1], mc:m[0], ag:m[5], ch: m[3] === 'オンライン' ? pick(['メールリンク','HTMLタグ','API','請求書']) : pick(['端末','端末','端末','メールリンク']),
    coin, amt, mode:m[6], need, conf, st});
}
const BADGE = {'稼働中':'ok','完了':'ok','承認済':'ok','入金済':'ok','出荷済':'ok','有効':'ok','審査中':'i','承認待ち':'i','未入金':'w','出荷待ち':'w','書類不備':'w','督促中':'r','要確認':'r','不足入金':'r','停止中':'r','期限切れ':'','未処理':'w','却下':'r'};
const badge = s => `<span class="b ${BADGE[s] || ''}">${h(s)}</span>`;

/* ===== building blocks ===== */
let tblN = 0;
function tbl(cols, rows, o = {}) {
  const id = 't' + (++tblN);
  const sel = (o.sel || []).map(([label, idx, opts]) => `<select data-col="${idx}" aria-label="${h(label)}"><option value="">${h(label)}：すべて</option>${opts.map(v => `<option>${h(v)}</option>`).join('')}</select>`).join('');
  const f = o.nofilter ? '' : `<div class="filters" data-t="${id}"><input type="search" placeholder="${h(o.ph || 'キーワード検索（全項目）')}" aria-label="検索">${sel}${o.date ? '<input type="date" aria-label="開始日"><span>〜</span><input type="date" aria-label="終了日">' : ''}<span class="sp"></span><span class="hint" data-count></span><button class="btn s" data-csv>CSVダウンロード</button></div>`;
  const head = cols.map(c => `<th class="${c.endsWith('#') ? 'n' : ''}">${h(c.replace(/#$/, ''))}</th>`).join('');
  const body = rows.map(r => `<tr${o.link ? ` class="click" data-go="${o.link}"` : ''}>${r.map((v, i) => `<td class="${cols[i].endsWith('#') ? 'n' : ''}">${v}</td>`).join('')}</tr>`).join('');
  return `${f}<div class="tw"><table id="${id}"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></div>`;
}
const kpis = a => `<div class="grid g4">${a.map(([l, v, d]) => `<div class="card kpi"><div class="l">${h(l)}</div><div class="v">${v}</div><div class="d">${h(d || '')}</div></div>`).join('')}</div>`;
const card = (t, b) => `<div class="card">${t ? `<h3 style="margin-top:0">${h(t)}</h3>` : ''}${b}</div>`;
const fld = (l, type = 'text', o = {}) => `<div class="f"><label>${h(l)}${o.req ? ' <span class="req">*</span>' : ''}</label>${type === 'select' ? `<select>${(o.opts || []).map(v => `<option>${h(v)}</option>`).join('')}</select>` : type === 'textarea' ? `<textarea>${h(o.v || '')}</textarea>` : `<input type="${type}" value="${h(o.v || '')}" placeholder="${h(o.ph || '')}">`}${o.hint ? `<div class="hint">${h(o.hint)}</div>` : ''}</div>`;
const tabs = (names, on = 0) => `<div class="tabs" role="tablist">${names.map((n, i) => `<button role="tab" class="${i === on ? 'on' : ''}" data-tab>${h(n)}</button>`).join('')}</div>`;
const steps = (names, cur) => `<div class="steps">${names.map((n, i) => `<div class="${i < cur ? 'done' : i === cur ? 'cur' : ''}">${i + 1}. ${h(n)}</div>`).join('')}</div>`;
const bars = (vals, labels, hl = -1) => { const mx = Math.max(...vals); return `<div class="chart" role="img" aria-label="棒グラフ">${vals.map((v, i) => `<div class="${i === hl ? 'hl' : ''}" style="height:${(v / mx * 100).toFixed(1)}%" title="${h(labels[i])}: ${v}"></div>`).join('')}</div><div class="axis">${labels.map(l => `<span>${h(l)}</span>`).join('')}</div>`; };
const hbars = rows => { const mx = Math.max(...rows.map(r => r[1])); return rows.map(([l, v, t]) => `<div class="hbar"><span>${h(l)}</span><div class="bar"><i style="width:${(v / mx * 100).toFixed(1)}%"></i></div><span style="text-align:right">${h(t)}</span></div>`).join(''); };
const sample = '<p class="hint">※ 表示している店舗名・金額はすべて画面確認用のサンプルです。</p>';
const progress = (c, n) => n === 0 ? '<span class="hint">即時</span>' : `<div style="min-width:110px"><div class="bar"><i style="width:${Math.min(100, c / n * 100)}%"></i></div><span class="hint">${c} / ${n} 承認</span></div>`;
const txRows = (list, withM = true) => list.map(t => [t.d, h(t.id), ...(withM ? [h(t.m)] : []), h(t.ch), t.coin, yen(t.amt), t.mode, progress(t.conf, t.need), badge(t.st)]);
const TXCOLS = (withM = true) => ['日時','決済ID', ...(withM ? ['加盟店'] : []), 'チャネル','通貨','金額#','モード','承認状況','状態'];
const TXSEL = [['通貨', -1, COINS], ['状態', -1, ['完了','承認待ち','要確認','不足入金','期限切れ']], ['チャネル', -1, ['端末','メールリンク','HTMLタグ','API','請求書']]];
const qr = () => { let s = ''; seed = 99; for (let y = 0; y < 25; y++) for (let x = 0; x < 25; x++) { const f = (x < 7 && y < 7) || (x > 17 && y < 7) || (x < 7 && y > 17); const on = f ? ((x % 6 === 0 || y % 6 === 0 || (x % 18 > 1 && x % 18 < 5 && y % 18 > 1 && y % 18 < 5)) && !(x % 18 === 6 && y > 17) ) : rnd() > .5; if (on) s += `<rect x="${x}" y="${y}" width="1" height="1"/>`; } return `<svg class="qr" viewBox="-1 -1 27 27" role="img" aria-label="支払い用QRコード（ダミー）"><rect x="-1" y="-1" width="27" height="27" fill="#fff"/><g fill="#16181d">${s}</g></svg>`; };

/* ===== menus ===== */
const MENU = {
  spec: [['はじめに', [['画面一覧','home'],['決済判定と待ち時間の仕様','s-confirm'],['報酬・費用の計算仕様','s-reward'],['未決事項・確認したいこと','s-open']]]],
  admin: [['', [['ログイン','a-login'],['ダッシュボード','a-dash'],['マーケティング（Live MAP）','a-map']]],
    ['加盟店', [['加盟店審査','a-review'],['加盟店管理','a-merchants'],['変更申請','a-changes']]],
    ['取引', [['取引管理','a-tx'],['ブロックチェーンアラート','a-alerts']]],
    ['精算', [['加盟店精算（月次請求）','a-settle'],['入金消込（全銀CSV）','a-zengin'],['キャッシュバック支払','a-cashback']]],
    ['代理店', [['代理店管理','a-agents'],['代理店審査','a-agent-review'],['代理店精算','a-agent-settle']]],
    ['端末', [['端末販売・出荷管理','a-orders'],['端末台帳','a-devices']]],
    ['システム', [['為替レート管理','a-rates'],['料率・ランクマスタ','a-master'],['担当者管理','a-staff'],['システム管理','a-system']]]],
  merchant: [['', [['ログイン','m-login'],['ダッシュボード','m-dash']]],
    ['決済', [['取引管理','m-tx'],['メールリンク決済','m-link'],['請求書決済','m-invoice'],['HTMLタグ決済','m-tag'],['API・開発者','m-api']]],
    ['管理', [['端末管理','m-devices'],['精算・請求書','m-settle'],['キャッシュバック','m-cashback'],['ウォレット管理','m-wallets'],['加盟店情報','m-profile'],['設定（決済モード）','m-settings']]]],
  agent: [['', [['代理店申込フォーム','g-apply'],['ログイン','g-login'],['ダッシュボード','g-dash']]],
    ['営業', [['紹介URL（セールスパートナー）','g-urls'],['紹介加盟店','g-merchants'],['取引・継続報酬','g-tx'],['代理店紹介','g-refer']]],
    ['端末', [['端末購入','g-shop'],['注文・請求書','g-orders'],['保有端末・出荷','g-stock']]],
    ['精算', [['報酬明細','g-rewards'],['代理店情報・口座','g-profile']]]],
  consumer: [['公開ページ', [['加盟店申込フォーム','c-apply']]],
    ['消費者決済', [['決済ページ（ホスト型）','c-checkout'],['モーダル決済（ECサイト埋め込み）','c-modal'],['メールリンク受信〜決済','c-mail'],['請求書ページ','c-invoice']]]],
  api: [['REST API', [['概要・認証','x-overview'],['決済API','x-payments'],['Webhook','x-webhooks'],['テストモード','x-sandbox'],['端末API（内部）','x-terminal']]]],
};
const PORTALS = [['spec','仕様メモ','home'],['admin','Admin管理画面','a-dash'],['merchant','加盟店管理画面','m-dash'],['agent','代理店管理画面','g-dash'],['consumer','消費者決済画面','c-checkout'],['api','API','x-overview']];

/* ===== screens ===== */
const S = {};
const def = (id, p, t, crumbs, r, n = []) => S[id] = {p, t, crumbs, r, n};
const A = [['Admin','a-dash']], M = [['加盟店管理画面','m-dash']], G = [['代理店管理画面','g-dash']], C = [['消費者決済画面','c-checkout']], X = [['API','x-overview']], P = [['仕様メモ','home']];
const D = '決定', Q = '要確認';

/* --- spec --- */
def('home', 'spec', '画面一覧（紙芝居）', [], () => {
  const portals = PORTALS.filter(p => p[0] !== 'spec').map(([k, l]) => `<h2>${h(l)}</h2><div class="idx">${Object.entries(S).filter(([, s]) => s.p === k).map(([id, s]) => `<a href="#${id}"><b>${h(s.t)}</b><br><small>${s.n.length ? `論点 ${s.n.length} 件` : '論点なし'}</small></a>`).join('')}</div>`).join('');
  return `<div class="alert i">この紙芝居は、画面の構成と項目を合意するためのモックです。データはすべてサンプルで、ボタンを押しても保存はされません。各画面の右側に、その画面の「決定事項」と「要確認」を書いています。</div>
  <div class="card"><b>読み方</b><ul style="margin:6px 0 0"><li>上のタブで管理画面を切り替え、左のメニューで画面を選びます。</li><li>すべての画面にパンくずリストと「戻る」ボタンを置いています。</li><li>一覧画面にはキーワード検索・絞り込み・CSVダウンロードを共通で置いています（検索はこのモック上でも動きます）。</li><li>対応通貨は Android アプリに合わせて <b>BTC・ETH・SOL・XRP・JPYC</b> の5種類です。</li></ul></div>${portals}`;
});
def('s-confirm', 'spec', '決済判定と待ち時間の仕様', P, () => `
  <h2>1. 3つの決済モードと必要な承認数</h2>
  ${tbl(['通貨','スピード','ノーマル','セキュリティ','承認の目安時間（セキュリティ）'], [
    ['BTC','送金を検知した時点','1承認','6承認','約60分'],['ETH','送金を検知した時点','1承認','12承認','約3分'],['SOL','送金を検知した時点','1承認','32スロット（finalized）','約15秒'],
    ['XRP','台帳で検証済み（validated）','同左','同左','約4秒（XRPは1承認で確定）'],['JPYC','送金を検知した時点','1承認','12承認','約3分']], {nofilter:true})}
  <p class="hint">承認数は現行 Android アプリ（PaymentMonitor）の値をそのまま使っています。時間はネットワークの平均的な値で、保証値ではありません。</p>
  <h2>2. 長く待つ決済で次の決済を止めない仕組み</h2>
  <div class="card"><ol>
   <li><b>「受付」と「確定」を分けます。</b>正しい金額の送金をブロックチェーン上で検知した時点で「受付済み」とし、端末・決済ページはそこで次へ進めます。</li>
   <li><b>承認待ちはサーバーが引き継ぎます。</b>サーバーのバッチ（Xserver の cron、1分間隔）が承認数を追い、「2 / 6 承認」のように加盟店画面・Admin に表示します。</li>
   <li><b>確定したら通知します。</b>加盟店にはメール、オンライン決済の連携先には Webhook（payment.confirmed）を送ります。</li>
   <li><b>規定時間内に確定しなければアラート。</b>BTC は 120分、その他は 30分を初期値とし、Admin で変更できます。</li>
   <li><b>端末では「受付控え」を印刷できます。</b>確定前に商品を渡すかは加盟店の判断です。そのリスクは設定画面で明示します。</li></ol></div>
  <h2>3. どの入金がどの決済かを見分ける方法</h2>
  ${tbl(['通貨','見分け方','理由'], [
    ['XRP','決済ごとに固有の宛先タグ（Destination Tag）','XRP 標準の仕組みで確実'],
    ['SOL','Solana Pay の reference キーを送金に含める','Solana Pay 標準の仕組みで確実'],
    ['BTC','金額の末尾に決済ごとの端数を付ける（例：0.00123417 BTC）','同時刻・同アドレス・同額の決済が重ならないよう端数を割り当て'],
    ['ETH','同上（wei 単位の端数）','同上'],
    ['JPYC','同上（小数点以下の端数）','同上。※ JPYC の最小単位で表現可能か実装前に検証']], {nofilter:true})}
  <h2>4. 入金額が合わない場合</h2>
  ${tbl(['ケース','扱い'], [['不足入金','「不足入金」として保留し、加盟店と Admin にアラート。差額の追加送金で完了にできる'],['過剰入金','完了扱い。差額は「過剰入金」として記録（返金は加盟店が自分のウォレットから行う）'],['期限切れ後の入金','「期限後入金」として記録しアラート。加盟店が手動で取引に紐付け'],['返金','ノンカストディのため、システムは送金しない。加盟店が返金した送金記録（TxID）を登録できる']], {nofilter:true})}`,
  [[D,'受付と確定を分け、承認待ちはサーバーが引き継ぐ方式で進めます。'],[D,'見分け方は XRP=宛先タグ、SOL=reference、BTC/ETH/JPYC=端数。'],[Q,'規定時間（BTC 120分／その他 30分）の初期値でよいか。'],[Q,'サーバー側の監視には Xserver の cron を使います。1分間隔が使えるか（プラン依存）を確認してください。']]);
def('s-reward', 'spec', '報酬・費用の計算仕様', P, () => `
  <h2>代理店ランク（いただいた資料のとおり）</h2>
  ${tbl(['ランク','加盟金#','月額費用#','端末販売報酬（1台）#','継続報酬','紹介報酬'], [
    ['L1 ベーシック','0円','3,000円','20,000円','0.2%','5%'],['L2 スタンダード','398,000円','10,000円','30,000円','0.4%','6%'],['L3 プレミアム','980,000円','30,000円','40,000円','0.6%','7%'],['L4 エグゼクティブ','5,000,000円','50,000円','50,000円','0.8%','8%'],['L5 マスター','10,000,000円','0円','60,000円','1.0%','10%']], {nofilter:true})}
  <h2>計算式（システムでの実装方法）</h2>
  <div class="card"><ol>
   <li><b>端末販売報酬</b> = 出荷した台数 × 自分のランクの1台あたり報酬。出荷日の月に計上。</li>
   <li><b>継続報酬</b> = 紹介加盟店のその月の「確定」決済額の合計 × 自分のランクの料率。端末決済は端末アクティベート後、オンライン決済は加盟店画面の利用開始後の分が対象。</li>
   <li><b>代理店紹介報酬</b> = 紹介された代理店の加盟金（相手のランク） × 紹介した代理店の料率（自分のランク）。加盟金の入金確認後に計上。</li>
   <li><b>代理店の月額費用</b>は、報酬から相殺するか別途請求するかを選べるようにします（下の要確認）。</li></ol></div>
  <h2>加盟店キャッシュバック</h2>
  <div class="card"><p>その月の決済の回数目に応じて、<b>その決済の金額に料率を掛けます</b>：1回目 0.1%、2回目 0.2%、3回目 0.3%、4回目 0.4%、5回目以降 0.5%。毎月1日にリセット。月末締め・翌月払い、1万円未満は翌月へ繰り越し。</p>
  <p class="hint">例：同じ月に 1万円 × 6回の決済 → 10 + 20 + 30 + 40 + 50 + 50 = 200円</p></div>`,
  [[Q,'キャッシュバックの解釈：「n回目の決済にn回目の料率」と読みました。「月の回数で決まった料率を月の全決済に掛ける」なのかを確認してください。'],[Q,'1万円未満は翌月繰り越しでよいか（資料には繰り越しの記載がありません）。'],[Q,'代理店の月額費用は、報酬から相殺しますか、別途請求書を出しますか。'],[Q,'ランクの昇格・降格はありますか。ある場合、月の途中で変わったときの料率の扱い。'],[Q,'加盟店の決済手数料は「実質0円」とありますが、元の仕様では「毎月末に手数料を締めて加盟店へ請求」となっています。加盟店へ請求するもの（端末代・手数料など）を確定させてください。'],[Q,'継続報酬・キャッシュバックの「決済額」は円換算額でよいか（決済時のレートで換算）。']]);
def('s-open', 'spec', '未決事項・確認したいこと', P, () => {
  const all = []; Object.entries(S).forEach(([id, s]) => s.n.forEach(([k, t]) => { if (k === Q) all.push([`<a href="#${id}">${h(s.t)}</a>`, h(t)]); }));
  return `<p>各画面の「要確認」をここに集めています（${all.length}件）。</p>${tbl(['画面','内容'], all, {ph:'論点を検索'})}`;
});

/* --- admin --- */
def('a-login', 'admin', 'Admin ログイン', A, () => `<div class="co"><h2 style="margin-top:0">MinaPay Crypto Admin</h2><div class="form">${fld('メールアドレス','email',{req:1})}${fld('パスワード','password',{req:1})}${fld('2段階認証コード（6桁）','text',{hint:'認証アプリのコード。全担当者に必須'})}<button class="btn p" data-go="a-dash">ログイン</button><a class="hint" href="#a-login">パスワードを忘れた方</a></div></div>`, [[D,'Admin は2段階認証を必須にします。'],[D,'ログイン試行は5回失敗で15分ロックします。']]);
def('a-dash', 'admin', 'ダッシュボード', A, () => `${kpis([['今月の決済額', yen(18420300), '前月比 +12.4%'],['今月の決済件数','1,284件','前月比 +8.1%'],['稼働加盟店','212店','審査中 9店'],['未対応アラート','<span style="color:var(--red)">3件</span>','承認遅延2・不足入金1']])}
  <div class="split">${card('日別決済額（直近14日）', bars([8,11,9,14,12,7,6,15,17,13,16,18,11,19], ['11/23','','','','','','11/29','','','','','','','12/6'], 13))}${card('通貨別の構成（今月・円換算）', hbars([['BTC',41,'41%'],['ETH',22,'22%'],['XRP',18,'18%'],['SOL',12,'12%'],['JPYC',7,'7%']]))}</div>
  <div class="split">${card('チャネル別', hbars([['端末',64,'64%'],['メールリンク',14,'14%'],['HTMLタグ',11,'11%'],['API',8,'8%'],['請求書',3,'3%']]))}${card('対応が必要なもの', `<ul style="margin:0;padding-left:18px"><li><a href="#a-alerts">ブロックチェーンアラート 3件</a></li><li><a href="#a-review">加盟店審査待ち 9件</a></li><li><a href="#a-changes">変更申請 4件</a></li><li><a href="#a-orders">端末の出荷指示待ち 5台</a></li><li><a href="#a-settle">加盟店請求の未入金 7件</a></li></ul>`)}</div>
  <h2>最新の取引</h2>${tbl(TXCOLS(), txRows(TX.slice(0, 6)), {nofilter:true, link:'a-tx-detail'})}${sample}`, [[D,'数値はすべて「確定」決済の円換算（決済時レート）で集計します。'],[Q,'ダッシュボードで必ず見たい指標が他にあれば挙げてください。']]);
def('a-map', 'admin', 'マーケティング（Live MAP）', A, () => {
  const pts = [[63,38,'東京'],[60,44,'横浜'],[45,55,'大阪'],[47,52,'京都'],[30,62,'福岡'],[70,18,'札幌'],[53,50,'名古屋'],[40,58,'神戸'],[66,34,'さいたま'],[22,70,'那覇']];
  return `<div class="filters"><select aria-label="期間"><option>リアルタイム（直近60分）</option><option>今日</option><option>今月</option></select><select aria-label="通貨"><option>全通貨</option>${COINS.map(c => `<option>${c}</option>`).join('')}</select><select aria-label="業種"><option>全業種</option><option>飲食</option><option>小売</option><option>宿泊</option></select><span class="sp"></span><button class="btn s" data-csv>CSVダウンロード</button></div>
  <div class="card"><div class="map" role="img" aria-label="日本地図上の決済発生地点（ダミー）"><svg viewBox="0 0 100 80" preserveAspectRatio="none" aria-hidden="true"><path d="M72 6 L80 12 L76 22 L70 20 Z M64 26 L70 30 L66 42 L58 48 L50 50 L44 54 L36 58 L30 60 L26 64 L30 66 L38 62 L46 58 L54 54 L62 48 L68 40 Z M20 68 L24 72 L22 74 Z" fill="#dfe3e8"/></svg>${pts.map(([x, y, l]) => `<span class="dot" style="left:${x}%;top:${y}%" title="${l}"></span>`).join('')}</div></div>
  <div class="grid g3">${card('地域別（今月）', hbars([['東京',38,'38%'],['大阪',17,'17%'],['福岡',9,'9%'],['札幌',7,'7%'],['その他',29,'29%']]))}${card('業種別（今月）', hbars([['飲食',44,'44%'],['小売',23,'23%'],['宿泊',18,'18%'],['美容',8,'8%'],['その他',7,'7%']]))}${card('時間帯別（今月）', bars([2,3,6,9,12,18,14,10,9,13,16,11], ['9','','','12','','','15','','','18','','21']))}</div>
  ${card('分析指標', tbl(['指標','値#','前月比#'], [['平均客単価',yen(14350),'+3.2%'],['リピート率（同一ウォレット）','27%','+2pt'],['新規ウォレット数','842','+15%'],['海外ウォレットからの決済比率（推定）','31%','+4pt']], {nofilter:true}))}${sample}`;
}, [[D,'地図は加盟店の登録住所の位置に、決済発生をリアルタイムで点滅表示します（お客様の位置ではありません）。'],[Q,'「海外ウォレット比率」はブロックチェーンからは確実に判定できないため、取引所アドレスの既知リスト等からの推定値になります。表示してよいか。'],[Q,'参考にしたい他社画面（RazPay / SWAPay）のスクリーンショットがあれば共有してください。']]);
def('a-review', 'admin', '加盟店審査', [...A, ['加盟店審査','a-review']], () => `${steps(['書類確認','審査（反社・業種）','契約・アカウント発行'], -1)}
  ${tbl(['申込日','申込ID','店舗名','種別','紹介代理店','ステップ','状態','担当'], [
    ['2026-12-05','R-1093','ネイルサロン凪','端末','A-002','2. 審査',badge('審査中'),'佐藤'],['2026-12-05','R-1092','ゲストハウス港','端末+オンライン','A-004','1. 書類確認',badge('審査中'),'—'],
    ['2026-12-04','R-1090','雑貨店そよかぜ','端末','A-004','1. 書類確認',badge('書類不備'),'鈴木'],['2026-12-03','R-1088','バー月光','オンライン','—','3. 契約',badge('審査中'),'佐藤']],
    {link:'a-review-detail', sel:[['ステップ',5,['1. 書類確認','2. 審査','3. 契約']],['状態',6,['審査中','書類不備','却下']]], date:1})}${sample}`,
  [[D,'審査は「書類確認 → 審査 → 契約・アカウント発行」の3ステップです。'],[D,'紹介 URL 経由の申込は、紹介代理店が自動で入ります。'],[Q,'審査で確認する項目（反社チェックの方法、取扱禁止業種など）の社内基準があれば共有してください。']]);
def('a-review-detail', 'admin', '加盟店審査：ネイルサロン凪', [...A, ['加盟店審査','a-review'], ['R-1093','a-review-detail']], () => `${steps(['書類確認','審査（反社・業種）','契約・アカウント発行'], 1)}
  <div class="split">${card('申込内容', `<dl class="kv"><dt>申込種別</dt><dd>端末あり（1台）</dd><dt>法人/個人</dt><dd>個人事業主</dd><dt>店舗名</dt><dd>ネイルサロン凪</dd><dt>業種</dt><dd>美容</dd><dt>代表者</dt><dd>（サンプル）</dd><dt>月間想定決済額</dt><dd>${yen(300000)}</dd><dt>紹介代理店</dt><dd><a href="#a-agent">A-002 合同会社テストパートナーズ</a></dd></dl>`)}
  ${card('提出書類', tbl(['書類','状態',''], [['本人確認書類', badge('承認済'), '<button class="btn s">表示</button>'],['開業届の控え', badge('承認済'), '<button class="btn s">表示</button>'],['店舗写真', badge('未処理'), '<button class="btn s">表示</button>']], {nofilter:true}))}</div>
  ${card('ステップ2：審査', `<div class="form">${fld('反社チェック結果','select',{opts:['問題なし','要追加確認','NG']})}${fld('業種判定','select',{opts:['取扱可','取扱不可']})}${fld('審査メモ','textarea')}<div class="row"><button class="btn p">ステップ3へ進める</button><button class="btn">書類の再提出を依頼（メール送信）</button><button class="btn r">却下</button></div></div>`)}
  ${card('ステップ3でやること', '<ul style="margin:0;padding-left:18px"><li>加盟店コード（M-xxxx）発行、加盟店画面のアカウント作成</li><li>アカウント通知メール送信（ログインURL・ID・初期パスワード設定リンク）</li><li>端末ありの場合：紹介代理店へ「出荷指示」を自動作成 → <a href="#a-orders">端末販売・出荷管理</a></li></ul>')}`,
  [[D,'各ステップの操作者・日時は履歴に残します。'],[D,'アカウント通知メールには初期パスワードを書かず、パスワード設定リンク（24時間有効）を送ります。']]);
def('a-merchants', 'admin', '加盟店管理', [...A, ['加盟店管理','a-merchants']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><button class="btn p">加盟店を新規登録</button></div>
  ${tbl(['加盟店コード','店舗名','業種','種別','紹介代理店','決済モード','今月決済額#','状態'], MERCHANTS.map(m => [m[0], h(m[1]), m[2], m[3], m[5], m[6], yen(Math.round(rnd() * 900000)), badge(m[4])]), {link:'a-merchant', sel:[['業種',2,['飲食','小売','宿泊','美容','EC','サービス']],['状態',7,['稼働中','審査中','停止中','書類不備']],['種別',3,['端末','オンライン','端末+オンライン']]]})}${sample}`,
  [[D,'行をクリックで加盟店詳細へ。詳細から取引・端末・請求・変更申請・ログをすべて見られます。']]);
def('a-merchant', 'admin', '加盟店詳細：喫茶みなと', [...A, ['加盟店管理','a-merchants'], ['M-0001','a-merchant']], () => `<div class="row" style="margin-bottom:12px">${badge('稼働中')}<span class="hint">M-0001 ／ 紹介代理店 A-001 ／ 契約開始 2026-08-01</span><span class="sp"></span><button class="btn">加盟店画面を代理ログインで確認</button><button class="btn r">利用停止</button></div>
  ${tabs(['基本情報','取引','端末','ウォレット','請求・入金','キャッシュバック','変更申請','操作ログ'])}
  ${kpis([['今月の決済額',yen(842100),'48件'],['累計決済額',yen(6210400),''],['未入金の請求','0件',''],['アラート','0件','']])}
  ${card('基本情報', `<dl class="kv"><dt>店舗名</dt><dd>喫茶みなと</dd><dt>法人名</dt><dd>（サンプル）</dd><dt>住所</dt><dd>東京都（サンプル）</dd><dt>担当者</dt><dd>（サンプル）</dd><dt>決済モード</dt><dd>ノーマル</dd><dt>キャッシュバック振込口座</dt><dd>○○銀行 ○○支店 普通 ****123</dd></dl><div class="row" style="margin-top:12px"><button class="btn">編集</button></div>`)}
  <h2>直近の取引</h2>${tbl(TXCOLS(false), txRows(TX.filter(t => t.mc === 'M-0001').slice(0, 5), false), {nofilter:true, link:'a-tx-detail'})}`,
  [[D,'Admin は加盟店の情報を直接編集できます（変更申請は不要）。編集は操作ログに残ります。'],[Q,'加盟店のキャッシュバック振込口座を持つ必要があります。現行DBの merchants テーブルには口座項目がないため追加します。']]);
def('a-changes', 'admin', '変更申請', [...A, ['加盟店管理','a-merchants'], ['変更申請','a-changes']], () => `${tbl(['申請日時','加盟店','項目','変更前','変更後','状態','処理者',''], [
  ['2026-12-05 14:02','M-0003 セレクトショップ灯','電話番号','03-0000-0000','03-1111-1111',badge('未処理'),'—','<button class="btn s p">承認</button> <button class="btn s">却下</button>'],
  ['2026-12-04 10:31','M-0001 喫茶みなと','ウェブサイト','—','https://example.com',badge('未処理'),'—','<button class="btn s p">承認</button> <button class="btn s">却下</button>'],
  ['2026-12-01 09:12','M-0009 整体院ひだまり','住所','（旧住所）','（新住所）',badge('承認済'),'佐藤','']], {sel:[['状態',5,['未処理','承認済','却下']]], date:1})}`,
  [[D,'申請中も決済は止めません。申請中の値は「申請中」と表示し、承認されると反映します。'],[D,'却下時は理由を入力し、加盟店にメールで通知します。'],[D,'申請できる項目は、店舗名・電話・郵便番号・住所・ウェブサイト・担当者名・担当者電話の7項目です（現行の加盟店画面と同じ）。'],[Q,'Admin が「承認しない」としたときに決済を止める運用は、この画面ではなく加盟店詳細の「利用停止」で行う形でよいか。']]);
def('a-tx', 'admin', '取引管理', [...A, ['取引管理','a-tx']], () => `${kpis([['表示中の件数', TX.length + '件',''],['合計（円換算）', yen(TX.reduce((s, t) => s + t.amt, 0)), ''],['承認待ち', TX.filter(t => t.st === '承認待ち').length + '件',''],['要対応', TX.filter(t => ['要確認','不足入金'].includes(t.st)).length + '件','']])}
  ${tbl([...TXCOLS(), '代理店'], txRows(TX).map((r, i) => [...r, TX[i].ag]), {link:'a-tx-detail', date:1, sel:[['通貨',4,COINS],['状態',8,['完了','承認待ち','要確認','不足入金','期限切れ']],['チャネル',3,['端末','メールリンク','HTMLタグ','API','請求書']],['モード',6,MODES]]})}${sample}`,
  [[D,'全加盟店の取引を、加盟店・通貨・日時・チャネル・状態・代理店で絞り込めます。'],[D,'金額は決済時のレートで円換算した値を表示し、暗号資産の数量は詳細画面に表示します。']]);
def('a-tx-detail', 'admin', '取引詳細：P240102', [...A, ['取引管理','a-tx'], ['P240102','a-tx-detail']], () => `<div class="row" style="margin-bottom:12px">${badge('承認待ち')}<span class="hint">セキュリティモード ／ BTC ／ 端末決済</span></div>
  <div class="split">${card('決済内容', `<dl class="kv"><dt>加盟店</dt><dd><a href="#a-merchant">M-0004 民泊しらかわ</a></dd><dt>端末</dt><dd>T-00231</dd><dt>請求額</dt><dd>${yen(24800)}</dd><dt>請求数量</dt><dd>0.00170417 BTC（末尾 17 が識別用の端数）</dd><dt>適用レート</dt><dd>1 BTC = ${yen(14552300)}（3ソース平均）</dd><dt>受取アドレス</dt><dd><code>bc1q…7k2m</code>（加盟店登録ウォレット）</dd><dt>作成</dt><dd>2026-12-06 11:42:10</dd><dt>期限</dt><dd>2026-12-06 11:52:10</dd></dl>`)}
  ${card('ブロックチェーン状況', `<dl class="kv"><dt>TxID</dt><dd><code>9f3c…a81e</code> <a href="#a-tx-detail">エクスプローラで開く</a></dd><dt>受取数量</dt><dd>0.00170417 BTC（一致）</dd><dt>検知</dt><dd>2026-12-06 11:44:51（受付済み）</dd><dt>承認</dt><dd>${progress(3, 6)}</dd><dt>確定予定</dt><dd>約30分後</dd><dt>アラート期限</dt><dd>2026-12-06 13:44（受付から120分）</dd></dl>`)}</div>
  ${card('履歴', tbl(['日時','イベント'], [['11:42:10','決済作成（端末 T-00231）'],['11:44:51','送金を検知 → 受付済み（端末は次の決済へ）'],['11:58:03','1承認'],['12:09:40','2承認'],['12:21:15','3承認']], {nofilter:true}))}
  <div class="row"><button class="btn">メモを追加</button><button class="btn">手動で完了にする（理由必須）</button><button class="btn">返金TxIDを登録</button></div>`,
  [[D,'手動での状態変更は理由の入力を必須にし、操作ログに残します。']]);
def('a-alerts', 'admin', 'ブロックチェーンアラート', [...A, ['取引管理','a-tx'], ['アラート','a-alerts']], () => `${tbl(['発生日時','種類','決済ID','加盟店','通貨','内容','状態',''], [
  ['2026-12-06 12:10','承認遅延','P240102','民泊しらかわ','BTC','受付から90分経過、3/6承認',badge('未処理'),'<button class="btn s">対応済にする</button>'],
  ['2026-12-06 10:02','不足入金','P240109','喫茶みなと','ETH','請求 0.0112 ETH に対し 0.0110 ETH',badge('未処理'),'<button class="btn s">対応済にする</button>'],
  ['2026-12-05 18:40','期限後入金','—','ラーメン北斗','XRP','期限切れ後に宛先タグ一致の入金',badge('未処理'),'<button class="btn s">取引に紐付け</button>'],
  ['2026-12-04 09:15','ノード接続エラー','—','—','SOL','監視APIに5分間接続できず（自動復旧）',badge('完了'),'']], {link:'a-tx-detail', sel:[['種類',1,['承認遅延','不足入金','過剰入金','期限後入金','ノード接続エラー']],['状態',6,['未処理','完了']]], date:1})}`,
  [[D,'同じアラートは加盟店画面にも表示し、メールでも通知します（監視系エラーは Admin のみ）。'],[Q,'アラートの通知先（メールアドレス・Slack など）を決めてください。']]);
def('a-settle', 'admin', '加盟店精算（月次請求）', [...A, ['加盟店精算','a-settle']], () => `${kpis([['対象月','2026年11月','11/30締め'],['請求総額',yen(1284000),'212店'],['入金済',yen(1012000),'186店'],['未入金・督促中',yen(272000),'26店']])}
  <div class="row" style="margin-bottom:10px"><button class="btn">締め処理を実行（11月分）</button><button class="btn">請求書を一括発行・メール送信</button><span class="sp"></span><a class="btn" href="#a-zengin">入金CSVで消込</a></div>
  ${tbl(['請求番号','加盟店','対象月','請求項目','請求額#','支払期限','状態'], [
    ['INV-2611-0001','喫茶みなと','2026-11','（項目は要確認）',yen(4210),'2026-12-31',badge('入金済')],['INV-2611-0002','ラーメン北斗','2026-11','（項目は要確認）',yen(3880),'2026-12-31',badge('未入金')],
    ['INV-2610-0017','焼肉くろべえ','2026-10','（項目は要確認）',yen(5120),'2026-11-30',badge('督促中')]], {link:'a-settle', sel:[['状態',6,['入金済','未入金','督促中']]], date:1})}
  ${card('督促の自動化', '<ul style="margin:0;padding-left:18px"><li>支払期限の7日前：お知らせメール</li><li>期限翌日：未入金のお知らせ（1回目）</li><li>期限＋7日：督促（2回目）、Admin にアラート</li><li>期限＋30日：Admin が利用停止を判断（自動停止はしない）</li></ul>')}`,
  [[D,'毎月末に締め、請求書を加盟店画面に発行し、翌月末を支払期限とします。'],[Q,'加盟店への請求項目が資料と食い違っています（「決済手数料は実質0円」）。請求するのは何か（手数料率、端末代、その他）を確定させてください。'],[Q,'適格請求書（インボイス）の登録番号を請求書に記載します。番号を教えてください。'],[Q,'長期未入金時に自動で利用停止してよいか（案では Admin の判断）。']]);
def('a-zengin', 'admin', '入金消込（全銀CSV）', [...A, ['加盟店精算','a-settle'], ['入金消込','a-zengin']], () => `${card('ファイルをアップロード', `<div class="form">${fld('入出金明細ファイル（全銀協フォーマット）','file')}<div class="row"><button class="btn p">読み込んで照合</button></div><p class="hint">振込依頼人名と金額で請求と自動照合し、一致しないものは手動で紐付けます。</p></div>`)}
  <h2>照合結果（例）</h2>${tbl(['入金日','振込依頼人名','金額#','照合結果','紐付け先',''], [['2026-12-03','ｷﾂｻﾐﾅﾄ',yen(4210),badge('完了'),'INV-2611-0001',''],['2026-12-04','ﾔﾏﾀﾞ ﾀﾛｳ',yen(3880),badge('要確認'),'候補：INV-2611-0002','<button class="btn s">紐付け</button>'],['2026-12-04','ｶ)ﾃﾞﾓ',yen(10000),badge('不足入金'),'—','<button class="btn s">紐付け</button>']], {nofilter:true})}`,
  [[Q,'取引銀行と、その銀行がダウンロードできる明細ファイルの実物（サンプル）を共有してください。全銀協フォーマットは銀行ごとに細部が異なるため、実物で検証します。'],[D,'照合のキーは「振込依頼人名（カナ）＋金額」。請求書に「振込時は加盟店コードを名義の前に入れてください」と記載して照合精度を上げます。']]);
def('a-cashback', 'admin', 'キャッシュバック支払', [...A, ['加盟店精算','a-settle'], ['キャッシュバック','a-cashback']], () => `${kpis([['対象月','2026年11月',''],['支払対象','63店','1万円以上'],['支払総額',yen(1032400),''],['繰越','149店','1万円未満']])}
  <div class="row" style="margin-bottom:10px"><button class="btn">11月分を計算</button><button class="btn">振込データ（全銀形式）を作成</button></div>
  ${tbl(['加盟店','決済回数#','対象決済額#','キャッシュバック#','繰越分#','支払額#','状態'], [['喫茶みなと','48',yen(842100),yen(4130),yen(7020),yen(11150),badge('未処理')],['セレクトショップ灯','122',yen(2400000),yen(11980),yen(0),yen(11980),badge('未処理')],['ラーメン北斗','31',yen(310000),yen(1460),yen(2100),'—','繰越']], {sel:[['状態',6,['未処理','入金済','繰越']]]})}${sample}`,
  [[Q,'キャッシュバックの計算方法と繰り越しの扱い（仕様メモ「報酬・費用の計算仕様」参照）。'],[Q,'キャッシュバックの原資と、加盟店への請求と相殺するかどうか。']]);
def('a-agents', 'admin', '代理店管理', [...A, ['代理店管理','a-agents']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><button class="btn p">代理店を新規登録</button></div>
  ${tbl(['代理店コード','代理店名','ランク','紹介加盟店#','保有端末#','状態'], AGENTS.map(a => [a[0], h(a[1]), a[2], a[4], a[5], badge(a[3])]), {link:'a-agent', sel:[['ランク',2,['L1 ベーシック','L2 スタンダード','L3 プレミアム','L4 エグゼクティブ','L5 マスター']],['状態',5,['稼働中','審査中','停止中']]]})}${sample}`, [[D,'代理店詳細から、その代理店の精算・端末・紹介加盟店・紹介代理店をすべて見られます。']]);
def('a-agent', 'admin', '代理店詳細：株式会社サンプルリンク', [...A, ['代理店管理','a-agents'], ['A-001','a-agent']], () => `<div class="row" style="margin-bottom:12px">${badge('稼働中')}<span class="hint">A-001 ／ L3 プレミアム ／ 紹介元 —</span><span class="sp"></span><button class="btn">ランク変更</button><button class="btn r">利用停止</button></div>
  ${tabs(['概要','紹介加盟店','端末','報酬・精算','紹介代理店','注文','口座情報','操作ログ'])}
  ${kpis([['今月の継続報酬（見込）',yen(31400),'紹介加盟店の確定決済 × 0.6%'],['今月の端末販売報酬',yen(120000),'3台 × 40,000円'],['月額費用',yen(30000),''],['保有端末（未出荷）','3台','']])}
  <h2>紹介加盟店</h2>${tbl(['加盟店','状態','今月決済額#','継続報酬#'], MERCHANTS.filter(m => m[5] === 'A-001').map(m => [h(m[1]), badge(m[4]), yen(300000), yen(1800)]), {nofilter:true})}`, []);
def('a-agent-review', 'admin', '代理店審査', [...A, ['代理店管理','a-agents'], ['代理店審査','a-agent-review']], () => `${tbl(['申込日','代理店名','希望ランク','紹介元代理店','加盟金#','入金','状態',''], [['2026-12-02','株式会社モック販売','L4 エグゼクティブ','A-001',yen(5000000),badge('未入金'),badge('審査中'),'<button class="btn s p">承認</button> <button class="btn s">却下</button>']], {sel:[['状態',6,['審査中','承認済','却下']]]})}
  ${card('承認時に自動で行うこと', '<ul style="margin:0;padding-left:18px"><li>代理店コード発行、代理店画面アカウント作成、通知メール送信</li><li>加盟金がある場合：加盟金の請求書を発行（振込先は「システム管理」で設定した口座）</li><li>紹介元代理店がいる場合：加盟金の入金確認後に紹介報酬を計上</li></ul>')}`,
  [[D,'代理店審査はワンクリック承認の簡易フローにします。'],[Q,'加盟金の入金前に代理店を「稼働中」にしてよいか、入金確認後に稼働とするか。']]);
def('a-agent-settle', 'admin', '代理店精算', [...A, ['代理店管理','a-agents'], ['代理店精算','a-agent-settle']], () => `<div class="row" style="margin-bottom:10px"><button class="btn">11月分を計算</button><button class="btn">支払通知書を一括発行</button><button class="btn">振込データ（全銀形式）を作成</button></div>
  ${tbl(['代理店','対象月','端末販売報酬#','継続報酬#','紹介報酬#','月額費用#','差引支払額#','状態'], [['株式会社サンプルリンク','2026-11',yen(120000),yen(31400),yen(0),'−' + yen(30000),yen(121400),badge('未処理')],['合同会社テストパートナーズ','2026-11',yen(60000),yen(9600),yen(58800),'−' + yen(10000),yen(118400),badge('未処理')],['個人事業 山田（サンプル）','2026-11',yen(0),yen(1200),yen(0),'−' + yen(3000),'−' + yen(1800),'請求']], {sel:[['状態',7,['未処理','入金済','請求']]], date:1})}${sample}`,
  [[Q,'月額費用を報酬から差し引く案で作っています。差し引けずマイナスになる場合は請求書を発行します。この扱いでよいか。'],[Q,'代理店への報酬の支払日（例：翌月末）と、源泉徴収の要否（個人代理店の場合）。']]);
def('a-orders', 'admin', '端末販売・出荷管理', [...A, ['端末販売・出荷管理','a-orders']], () => `${tabs(['代理店からの注文','出荷指示（加盟店向け）'])}
  ${tbl(['注文日','注文番号','代理店','台数#','金額#','支払','端末番号の割当','状態',''], [['2026-12-04','O-0081','株式会社サンプルリンク','5',yen(0) + '（要確認）',badge('未入金'),'未割当',badge('出荷待ち'),'<button class="btn s">端末番号を割当</button>'],['2026-11-20','O-0078','合同会社テストパートナーズ','3','—',badge('入金済'),'T-00228〜00230',badge('出荷済'),'']], {sel:[['状態',7,['出荷待ち','出荷済']]], date:1})}
  <h2>出荷指示（加盟店審査完了 → 代理店から加盟店へ）</h2>
  ${tbl(['指示日','加盟店','担当代理店','端末番号','出荷期限','代理店の出荷登録','状態'], [['2026-12-05','ネイルサロン凪','A-002','T-00229','2026-12-12','未登録',badge('出荷待ち')],['2026-11-28','整体院ひだまり','A-003','T-00215','2026-12-05','2026-12-01 発送（追跡番号あり）',badge('出荷済')]], {nofilter:true})}`,
  [[D,'代理店の注文 → Admin が端末番号（シリアル／APK固有ID）を割当てて代理店へ出荷 → 端末は代理店の在庫になります。'],[D,'加盟店審査が完了すると、紹介代理店に「どの端末をいつまでに出荷するか」の出荷指示を自動で出します。'],[Q,'代理店が端末を購入する価格（卸値）を教えてください。資料には加盟店向け 12万円（税別）のみ記載があります。'],[Q,'端末代 12万円は、加盟店がどこ（運営か代理店か）に支払いますか。']]);
def('a-devices', 'admin', '端末台帳', [...A, ['端末販売・出荷管理','a-orders'], ['端末台帳','a-devices']], () => `${tbl(['端末番号','シリアル','所有代理店','設置加盟店','アクティベート日','最終通信','状態'], [['T-00231','Z108-24A0091','A-003','民泊しらかわ','2026-10-02','1分前',badge('稼働中')],['T-00229','Z108-24A0089','A-002','（出荷待ち）','—','—',badge('出荷待ち')],['T-00215','Z108-24A0075','A-003','整体院ひだまり','2026-12-02','5分前',badge('稼働中')]], {sel:[['状態',6,['稼働中','出荷待ち','停止中']]]})}`,
  [[D,'端末の一生（入荷 → 代理店割当 → 加盟店出荷 → アクティベート → 稼働/停止）をこの台帳で追います。'],[D,'端末の遠隔停止（API キー無効化）ができます。']]);
def('a-rates', 'admin', '為替レート管理', [...A, ['為替レート管理','a-rates']], () => `${tbl(['通貨','CoinGecko#','CoinMarketCap#','bitFlyer#','平均（採用）#','乖離','更新'], [['BTC',yen(14560200),yen(14548900),yen(14547800),yen(14552300),'0.09%','30秒前'],['ETH',yen(512400),yen(511900),yen(512800),yen(512367),'0.18%','30秒前'],['SOL',yen(21480),yen(21460),'—',yen(21470),'0.09%','30秒前'],['XRP',yen(342.1),yen(341.8),yen(342.5),yen(342.1),'0.20%','30秒前'],['JPYC','—','—','—','¥1（固定）','—','—']], {nofilter:true})}
  ${card('設定', `<div class="form">${fld('更新間隔','select',{opts:['30秒','60秒','5分']})}${fld('レートの上乗せ（マークアップ）','text',{v:'1.0%',hint:'現行アプリの rate_markup_percent と同じ考え方'})}${fld('ソース間の乖離がこの値を超えたら決済を止めてアラート','text',{v:'2.0%'})}<div class="row"><button class="btn p">保存</button></div></div>`)}`,
  [[D,'3つ以上の API の平均を採用し、端末・オンライン決済とも同じレートを使います（端末が個別に CoinGecko を見る現行方式から変更）。'],[Q,'使う API の候補（CoinGecko / CoinMarketCap / 国内取引所など）。有料 API キーが必要なものがあります。'],[Q,'JPYC は 1円固定でよいか。']]);
def('a-master', 'admin', '料率・ランクマスタ', [...A, ['料率・ランクマスタ','a-master']], () => `${tbl(['ランク','加盟金#','月額費用#','端末販売報酬#','継続報酬','紹介報酬',''], [['L1 ベーシック',yen(0),yen(3000),yen(20000),'0.2%','5%','<button class="btn s">編集</button>'],['L2 スタンダード',yen(398000),yen(10000),yen(30000),'0.4%','6%','<button class="btn s">編集</button>'],['L3 プレミアム',yen(980000),yen(30000),yen(40000),'0.6%','7%','<button class="btn s">編集</button>'],['L4 エグゼクティブ',yen(5000000),yen(50000),yen(50000),'0.8%','8%','<button class="btn s">編集</button>'],['L5 マスター',yen(10000000),yen(0),yen(60000),'1.0%','10%','<button class="btn s">編集</button>']], {nofilter:true})}
  <h2>加盟店キャッシュバック</h2>${tbl(['月内の決済回数目','料率',''], [['1回目','0.1%',''],['2回目','0.2%',''],['3回目','0.3%',''],['4回目','0.4%',''],['5回目以降','0.5%','']], {nofilter:true})}
  ${card('', `<div class="form">${fld('キャッシュバック支払の最低額','text',{v:'10,000円'})}${fld('加盟店の端末価格（税別）','text',{v:'120,000円'})}${fld('加盟店の決済手数料','text',{v:'',ph:'要確認'})}</div>`)}`,
  [[D,'料率は画面から変更でき、変更は「適用開始日」付きで履歴管理します（過去の計算が変わらないように）。']]);
def('a-staff', 'admin', '担当者管理', [...A, ['担当者管理','a-staff']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><button class="btn p">担当者を追加</button></div>
  ${tbl(['氏名','メール','権限','2段階認証','最終ログイン','状態'], [['佐藤（サンプル）','sato@example.com','スーパー管理者','設定済','今日 09:12',badge('有効')],['鈴木（サンプル）','suzuki@example.com','審査担当','設定済','昨日 18:40',badge('有効')],['田中（サンプル）','tanaka@example.com','閲覧のみ','未設定','—',badge('停止中')]], {sel:[['権限',2,['スーパー管理者','管理者','審査担当','経理担当','閲覧のみ']]]})}
  ${card('権限一覧', tbl(['権限','できること'], [['スーパー管理者','すべて（担当者・システム設定を含む）'],['管理者','システム設定以外すべて'],['審査担当','加盟店・代理店の審査、変更申請'],['経理担当','精算・入金消込・報酬支払'],['閲覧のみ','閲覧とCSV出力のみ']], {nofilter:true}))}`,
  [[Q,'権限の種類はこの5つでよいか。現行DBは super / admin / viewer の3種類なので追加が必要です。']]);
def('a-system', 'admin', 'システム管理', [...A, ['システム管理','a-system']], () => `${tabs(['メール設定','メールテンプレート','振込先口座','運営ウォレット','端末アプリ（APK）配信','メンテナンス','操作ログ'])}
  <div class="grid g2">${card('メール送信（SMTP）', `<div class="form">${fld('送信サーバー','text',{v:'sv17308.xserver.jp'})}${fld('送信元アドレス','email',{v:'no-reply@minapay-crypto.com'})}<div class="row"><button class="btn">テスト送信</button><button class="btn p">保存</button></div></div>`)}
  ${card('振込先口座（代理店の端末購入・加盟金・加盟店請求）', `<div class="form">${fld('銀行名・支店','text',{ph:'未設定'})}${fld('口座種別・番号','text',{ph:'未設定'})}${fld('口座名義（カナ）','text',{ph:'未設定'})}</div>`)}
  ${card('運営の受取ウォレット（将来：端末の暗号資産購入用）', `<div class="form">${COINS.map(c => fld(c + ' アドレス','text',{ph:'未設定'})).join('')}</div>`)}
  ${card('端末アプリ（APK）配信', tbl(['バージョン','公開日','配信対象','状態'], [['1.8.0','2026-12-01','全端末',badge('有効')],['1.7.2','2026-11-10','—','終了']], {nofilter:true}))}</div>`,
  [[D,'本番のファイル更新は Git → 自動デプロイで行い、この画面からはファイルを編集しません（現行の deploy-zip 機能は廃止予定）。'],[D,'Admin・加盟店・代理店のすべての操作を操作ログに残します。']]);

/* --- merchant --- */
def('m-login', 'merchant', '加盟店ログイン', M, () => `<div class="co"><h2 style="margin-top:0">加盟店ログイン</h2><div class="form">${fld('加盟店コード または メールアドレス','text',{req:1})}${fld('パスワード','password',{req:1})}<button class="btn p" data-go="m-dash">ログイン</button><a class="hint" href="#m-login">パスワードを忘れた方</a></div></div>`, [[Q,'加盟店にも2段階認証を必須にするか（推奨は任意設定）。']]);
def('m-dash', 'merchant', 'ダッシュボード', M, () => `<div class="alert w">承認待ちの決済が1件あります（BTC 3/6 承認）。<a href="#m-tx-detail">確認する</a></div>
  ${kpis([['今日の売上',yen(84200),'12件'],['今月の売上',yen(842100),'前月比 +9.8%'],['今月のキャッシュバック（見込）',yen(4130),'5回目以降 0.5%'],['平均客単価',yen(17544),'']])}
  <div class="split">${card('日別売上（今月）', bars([3,5,4,7,6,8,2], ['12/1','12/2','12/3','12/4','12/5','12/6','今日'], 6))}${card('通貨別', hbars([['BTC',38,'38%'],['XRP',27,'27%'],['ETH',18,'18%'],['SOL',11,'11%'],['JPYC',6,'6%']]))}</div>
  <div class="split">${card('チャネル別', hbars([['端末',71,'71%'],['メールリンク',17,'17%'],['HTMLタグ',12,'12%']]))}${card('時間帯別', bars([1,2,5,8,4,3,6,9,7,3], ['9','','11','','13','','15','','17','']))}</div>
  <h2>最新の取引</h2>${tbl(TXCOLS(false), txRows(TX.slice(0, 5), false), {nofilter:true, link:'m-tx-detail'})}${sample}`, [[D,'加盟店のダッシュボードには、運営の手数料内訳は出さず「売上」「キャッシュバック」を中心に見せます。']]);
def('m-tx', 'merchant', '取引管理', [...M, ['取引管理','m-tx']], () => `${tbl(TXCOLS(false), txRows(TX.filter((t, i) => i % 2 === 0), false), {link:'m-tx-detail', date:1, sel:[['通貨',3,COINS],['状態',7,['完了','承認待ち','要確認','不足入金','期限切れ']],['チャネル',2,['端末','メールリンク','HTMLタグ','API','請求書']]]})}${sample}`, [[D,'端末とオンラインの決済を1つの一覧で管理します。問題がある取引は「要確認」「不足入金」として目立たせます。']]);
def('m-tx-detail', 'merchant', '取引詳細：P240102', [...M, ['取引管理','m-tx'], ['P240102','m-tx-detail']], () => `<div class="row" style="margin-bottom:12px">${badge('承認待ち')}<span class="hint">セキュリティモード（BTC は 6 承認で確定）</span></div>
  ${card('', `<dl class="kv"><dt>金額</dt><dd>${yen(24800)}</dd><dt>受取数量</dt><dd>0.00170417 BTC</dd><dt>承認</dt><dd>${progress(3, 6)}</dd><dt>受付</dt><dd>2026-12-06 11:44（端末は次の決済に進んでいます）</dd><dt>TxID</dt><dd><code>9f3c…a81e</code> <a href="#m-tx-detail">エクスプローラで開く</a></dd><dt>受取ウォレット</dt><dd><code>bc1q…7k2m</code></dd></dl>`)}
  <div class="row"><button class="btn">レシートを再発行（PDF）</button><button class="btn">返金した送金を記録</button></div>`, [[D,'返金はノンカストディのため、加盟店が自分のウォレットから送金し、その TxID を記録する形です。']]);
def('m-link', 'merchant', 'メールリンク決済', [...M, ['メールリンク決済','m-link']], () => `<div class="split">${card('新しい決済リンクを作成', `<div class="form">${fld('金額（円）','number',{req:1})}${fld('件名・商品名','text',{req:1})}${fld('お客様のメールアドレス','email',{hint:'空欄ならリンクだけ発行してコピーできます'})}${fld('有効期限','select',{opts:['24時間','3日','7日','30日']})}${fld('利用回数','select',{opts:['1回のみ','何度でも（定額商品向け）']})}<div class="row"><button class="btn p">作成してメール送信</button><button class="btn">リンクだけ作成</button></div></div>`)}
  ${card('お客様に届くメール（プレビュー）', `<p><b>件名：</b>喫茶みなと からのお支払いのお願い</p><p>コーヒー豆 定期便（12月分）<br>お支払い金額：${yen(3240)}</p><p><a class="btn r" href="#c-mail">お支払いはこちら</a></p><p class="hint">リンクの有効期限：2026-12-13</p>`)}</div>
  <h2>発行済みのリンク</h2>${tbl(['作成日','件名','金額#','送信先','期限','利用','状態'], [['2026-12-05','コーヒー豆 定期便',yen(3240),'k***@example.com','12-12','0/1',badge('有効')],['2026-12-01','貸切予約 デポジット',yen(20000),'—','12-08','1/1',badge('完了')]], {sel:[['状態',6,['有効','完了','期限切れ']]], date:1})}`, []);
def('m-invoice', 'merchant', '請求書決済', [...M, ['請求書決済','m-invoice']], () => `<div class="row" style="margin-bottom:10px"><span class="sp"></span><button class="btn p">請求書を作成</button></div>
  ${tbl(['発行日','請求書番号','宛先','金額#','支払期限','状態'], [['2026-12-02','MP-INV-0012','株式会社サンプル 御中',yen(165000),'2026-12-31',badge('未入金')],['2026-11-15','MP-INV-0011','（サンプル）様',yen(48400),'2026-11-30',badge('完了')]], {link:'c-invoice', sel:[['状態',5,['未入金','完了','期限切れ']]], date:1})}
  ${card('請求書の作成項目', '<ul style="margin:0;padding-left:18px"><li>宛先（会社名・担当者・メール）</li><li>明細（品目・数量・単価・税率）、小計・消費税・合計</li><li>支払期限、備考、加盟店のインボイス登録番号（任意）</li><li>送信すると、お客様は請求書ページから暗号資産で支払えます</li></ul>')}`, [[D,'請求書ページの支払いは、金額を確定した「メールリンク決済」と同じ仕組みで動きます。']]);
def('m-tag', 'merchant', 'HTMLタグ決済', [...M, ['HTMLタグ決済','m-tag']], () => `<div class="split">${card('ボタンの設定', `<div class="form">${fld('金額の指定','select',{opts:['固定金額','サイト側で指定（data-amount）']})}${fld('金額（円）','number',{v:'5500'})}${fld('商品名','text',{v:'オリジナルTシャツ'})}${fld('表示方法','select',{opts:['モーダル（ページ上に重ねて表示）','新しいページへ移動']})}${fld('ボタンの文言','text',{v:'暗号資産で支払う'})}${fld('支払い後の戻り先URL','url',{ph:'https://'})}</div>`)}
  ${card('貼り付けるコード', `<pre>&lt;script src="https://pay.minapay-crypto.com/v1/button.js"&gt;&lt;/script&gt;
&lt;button class="minapay-button"
  data-key="pk_live_xxxxxxxx"
  data-amount="5500"
  data-item="オリジナルTシャツ"
  data-mode="modal"&gt;暗号資産で支払う&lt;/button&gt;</pre><div class="row"><button class="btn" data-copy>コードをコピー</button><a class="btn" href="#c-modal">動作プレビュー</a></div><p class="hint">公開キー（pk_）のみを使います。秘密キー（sk_）は絶対にサイトに貼らないでください。</p>`)}</div>`, [[D,'タグで使うのは公開キーだけです。金額の改ざんを防ぐため、固定金額ボタンはサーバー側に保存した金額を使います。']]);
def('m-api', 'merchant', 'API・開発者', [...M, ['API・開発者','m-api']], () => `<div class="alert i">本番キーとテストキーを切り替えて使えます。テストモードでは実際の送金は発生しません。</div>
  ${tbl(['種類','キー','作成日','最終利用',''], [['公開キー（本番）','<code>pk_live_51Hx…9aQ</code>','2026-11-01','今日',''],['秘密キー（本番）','<code>sk_live_••••••••••••3kd</code>','2026-11-01','今日','<button class="btn s">再発行</button>'],['公開キー（テスト）','<code>pk_test_51Hx…2bR</code>','2026-11-01','昨日',''],['秘密キー（テスト）','<code>sk_test_••••••••••••8fe</code>','2026-11-01','昨日','<button class="btn s">再発行</button>']], {nofilter:true})}
  <h2>Webhook</h2>${tbl(['送信先URL','イベント','状態',''], [['https://example.com/minapay/webhook','payment.detected, payment.confirmed, payment.failed',badge('有効'),'<button class="btn s">テスト送信</button>']], {nofilter:true})}
  <h2>API の呼び出し履歴</h2>${tbl(['日時','メソッド','パス','結果'], [['12-06 11:42','POST','/v1/payments','201'],['12-06 11:42','GET','/v1/payments/P240102','200'],['12-05 20:13','POST','/v1/payments','401（キー誤り）']], {date:1})}
  <p><a href="#x-overview">API ドキュメントを見る</a></p>`, [[D,'秘密キーは発行時に1度だけ全体を表示し、以降は末尾のみ表示します（DBにはハッシュで保存）。'],[D,'テスト用アカウントは不要で、同じアカウントのテストキーで試せる方式にします（Stripe と同じ）。']]);
def('m-devices', 'merchant', '端末管理', [...M, ['端末管理','m-devices']], () => `${tbl(['端末番号','設置場所（任意）','アクティベートキー','アクティベート日','最終通信','状態',''], [['T-00231','レジ1','<code>act_••••••7Q</code>','2026-10-02','1分前',badge('稼働中'),'<button class="btn s">停止</button>'],['T-00244','（未設定）','<code>act_••••••K2</code>','—','—',badge('出荷待ち'),'<button class="btn s">キーを表示</button>']], {})}
  ${card('端末のアクティベート手順', '<ol style="margin:0;padding-left:18px"><li>端末アプリを起動し、加盟店コードとパスワードでログイン</li><li>この画面の「アクティベートキー」を端末に入力（またはQRを読み取り）</li><li>端末がサーバーから店舗名・受取ウォレット・決済モードを取得して利用開始</li></ol>')}`,
  [[D,'端末内の設定ファイル（demo_config.json）に受取アドレスを書く現行方式をやめ、サーバーから取得する方式にします。'],[D,'アクティベートした日から、その端末の決済が代理店の継続報酬の対象になります。']]);
def('m-settle', 'merchant', '精算・請求書', [...M, ['精算・請求書','m-settle']], () => `${kpis([['未払いの請求','0件',''],['次回の締め','2026-12-31',''],['今月の対象決済額',yen(842100),''],['支払先口座','運営指定口座','請求書に記載']])}
  ${tbl(['請求番号','対象月','請求項目','請求額#','支払期限','状態',''], [['INV-2611-0001','2026-11','（項目は要確認）',yen(4210),'2026-12-31',badge('入金済'),'<button class="btn s">PDF</button>'],['INV-2610-0001','2026-10','（項目は要確認）',yen(3980),'2026-11-30',badge('入金済'),'<button class="btn s">PDF</button>']], {date:1})}`,
  [[Q,'加盟店への請求項目（Admin の「加盟店精算」と同じ論点）。']]);
def('m-cashback', 'merchant', 'キャッシュバック', [...M, ['キャッシュバック','m-cashback']], () => `${kpis([['今月の決済回数','48回','5回目以降 0.5%'],['今月のキャッシュバック（見込）',yen(4130),''],['繰越額',yen(7020),'1万円未満のため'],['次回支払予定','2027-01-31','']])}
  ${tbl(['対象月','決済回数#','キャッシュバック#','繰越込み#','支払額#','支払日','状態'], [['2026-11','52',yen(3810),yen(7020),'—','—','繰越'],['2026-10','39',yen(3210),yen(3210),'—','—','繰越']], {date:1})}
  ${card('振込先口座', `<dl class="kv"><dt>口座</dt><dd>○○銀行 ○○支店 普通 ****123</dd></dl><div class="row" style="margin-top:8px"><a class="btn" href="#m-profile">変更を申請</a></div>`)}`, [[Q,'代理店報酬管理（加盟店が代理店にもなっている場合）は、代理店画面に統一し、加盟店画面には置かない案です。よいか。']]);
def('m-wallets', 'merchant', 'ウォレット管理', [...M, ['ウォレット管理','m-wallets']], () => `<div class="alert r">取引所のアドレスは登録しないでください。取引所によっては入金が反映されない、宛先タグが必要、などの理由で受け取れないことがあります。ご自身で秘密鍵を管理するウォレット（プライベートウォレット）を推奨します。</div>
  ${tbl(['通貨','受取アドレス','チェック結果','登録日',''], [['BTC','<code>bc1q…7k2m</code>',badge('完了') + ' 形式OK・取引所リスト該当なし','2026-08-01','<button class="btn s">変更</button>'],['XRP','<code>rN7…Qe1</code>',badge('要確認') + ' 宛先タグ必須の設定（取引所の可能性）','2026-08-01','<button class="btn s">変更</button>'],['ETH / JPYC','<code>0x9a…41c</code>',badge('完了') + ' 形式OK','2026-08-01','<button class="btn s">変更</button>'],['SOL','（未登録）','—','—','<button class="btn s p">登録</button>']], {nofilter:true})}
  ${card('登録時のチェック', '<ol style="margin:0;padding-left:18px"><li>アドレス形式のチェック（通貨ごと）</li><li>既知の取引所アドレスの一覧と照合 → 該当すれば警告</li><li>XRP：アカウントが「宛先タグ必須」設定なら取引所の可能性として警告</li><li>「取引所のアドレスではなく、自分で管理するウォレットです」の確認チェック（必須）</li><li>（任意）少額のテスト送金または署名で、本人のウォレットであることを確認</li></ol>')}`,
  [[D,'取引所アドレスを完全に判別する方法はないため、警告と本人確認チェックを組み合わせます。登録自体は止めません。'],[D,'アドレスの変更は即時反映ですが、メール通知と2段階認証（設定時）を必須にします（乗っ取り対策）。'],[Q,'アドレス変更を Admin 承認制にするか（安全だが、決済が止まる可能性）。案では承認不要＋通知。']]);
def('m-profile', 'merchant', '加盟店情報', [...M, ['加盟店情報','m-profile']], () => `<div class="alert i">変更内容は運営の確認後に反映されます。申請中も決済はこれまでどおり使えます。</div>
  <div class="form">${fld('店舗名','text',{v:'喫茶みなと',req:1})}${fld('電話番号','tel',{v:'03-0000-0000'})}${fld('郵便番号','text',{v:'000-0000'})}${fld('住所','text',{v:'東京都（サンプル）'})}${fld('ウェブサイト','url',{v:''})}${fld('担当者名','text',{v:'（サンプル）'})}${fld('担当者電話番号','tel',{v:''})}<h3>キャッシュバック振込口座</h3>${fld('銀行名・支店名','text')}${fld('口座種別・番号','text')}${fld('口座名義（カナ）','text')}<div class="row"><button class="btn p">変更を申請</button></div></div>
  <h2>申請履歴</h2>${tbl(['申請日','項目','変更後','状態','コメント'], [['2026-12-04','ウェブサイト','https://example.com',badge('未処理'),'']], {nofilter:true})}`,
  [[D,'申請中の項目は「申請中」と表示し、決済は止めません。'],[Q,'振込口座を申請項目に追加します（現行の7項目に加えて）。']]);
def('m-settings', 'merchant', '設定（決済モード）', [...M, ['設定','m-settings']], () => `${card('決済モード', `${['スピード','ノーマル','セキュリティ'].map((m, i) => `<label style="display:flex;gap:10px;padding:12px;border:1px solid var(--line);border-radius:8px;margin-bottom:8px;cursor:pointer"><input type="radio" name="mode" ${i === 1 ? 'checked' : ''}><span><b>${m}モード</b><br><span class="hint">${['送金を検知した時点で完了。最速ですが、BTC などでは送金が取り消されるリスクがあります。','1承認で完了。速度と安全性のバランス型。','通貨ごとの不可逆とされる承認数で完了（BTC 6 / ETH・JPYC 12 / SOL 32 / XRP 1）。'][i]}</span></span></label>`).join('')}<p class="hint">どのモードでも、送金を検知した時点で端末・決済ページは次へ進めます。承認待ちの決済は取引管理で追跡できます。</p><div class="row"><button class="btn p">保存</button></div>`)}
  ${card('通知', `<div class="form">${fld('通知メールの送信先','email',{v:'owner@example.com'})}${fld('通知するイベント','select',{opts:['すべて','完了・アラートのみ','アラートのみ']})}</div>`)}
  ${card('端末で使う通貨', COINS.map(c => `<label style="margin-right:16px"><input type="checkbox" checked> ${c}</label>`).join(''))}`,
  [[Q,'決済モードを通貨ごとに変えられるようにするか（例：BTC だけセキュリティ）。案では全通貨共通。'],[Q,'金額に応じた自動切替（例：5万円以上は自動でセキュリティ）を入れるか。']]);

/* --- agent --- */
def('g-apply', 'agent', '代理店申込フォーム', G, () => `<div class="form"><div class="alert i">紹介元代理店：A-001（紹介URL経由のため自動入力）</div>${fld('希望ランク','select',{opts:['L1 ベーシック（加盟金0円）','L2 スタンダード（39.8万円）','L3 プレミアム（98万円）','L4 エグゼクティブ（500万円）','L5 マスター（1,000万円）'],req:1})}${fld('法人／個人','select',{opts:['法人','個人事業主'],req:1})}${fld('会社名・屋号','text',{req:1})}${fld('代表者名','text',{req:1})}${fld('メールアドレス','email',{req:1})}${fld('電話番号','tel',{req:1})}${fld('住所','text',{req:1})}${fld('本人確認書類','file',{req:1})}<label><input type="checkbox"> 代理店規約に同意します <span class="req">*</span></label><button class="btn p">申し込む</button></div>`, [[Q,'代理店規約の文面をご用意ください。']]);
def('g-login', 'agent', '代理店ログイン', G, () => `<div class="co"><h2 style="margin-top:0">代理店ログイン</h2><div class="form">${fld('代理店コード または メールアドレス','text',{req:1})}${fld('パスワード','password',{req:1})}<button class="btn p" data-go="g-dash">ログイン</button></div></div>`, []);
def('g-dash', 'agent', 'ダッシュボード', G, () => `${kpis([['今月の報酬（見込）',yen(151400),'リアルタイム更新'],['紹介加盟店','14店','稼働 12'],['保有端末（未出荷）','3台',''],['出荷指示','1件','期限 12/12']])}
  <div class="alert w">出荷指示があります：ネイルサロン凪 へ 端末 T-00229 を 2026-12-12 までに出荷してください。<a href="#g-stock">出荷登録へ</a></div>
  <div class="split">${card('報酬の内訳（今月）', hbars([['端末販売',120000,yen(120000)],['継続',31400,yen(31400)],['紹介',0,yen(0)]]))}${card('紹介加盟店の決済額（日別）', bars([12,18,9,22,17,25,14], ['12/1','','','','','','今日'], 6))}</div>${sample}`, [[D,'紹介加盟店の取引と報酬は、決済が確定した時点でリアルタイムに反映します。']]);
def('g-urls', 'agent', '紹介URL（セールスパートナー）', [...G, ['紹介URL','g-urls']], () => `${tbl(['種類','URL',''], [['加盟店申込：端末あり','<code>https://minapay-crypto.com/apply?ref=A001&amp;type=terminal</code>','<button class="btn s" data-copy>コピー</button> <button class="btn s">QR</button>'],['加盟店申込：オンラインのみ','<code>https://minapay-crypto.com/apply?ref=A001&amp;type=online</code>','<button class="btn s" data-copy>コピー</button> <button class="btn s">QR</button>'],['加盟店申込：お店が選ぶ','<code>https://minapay-crypto.com/apply?ref=A001</code>','<button class="btn s" data-copy>コピー</button> <button class="btn s">QR</button>'],['代理店申込（代理店紹介）','<code>https://minapay-crypto.com/agent/apply?ref=A001</code>','<button class="btn s" data-copy>コピー</button> <button class="btn s">QR</button>']], {nofilter:true})}
  <h2>URL ごとの実績</h2>${tbl(['種類','クリック#','申込#','審査通過#'], [['端末あり','128','9','7'],['オンラインのみ','41','3','2'],['お店が選ぶ','66','4','3'],['代理店申込','12','1','0']], {nofilter:true})}`, [[D,'URL から申し込んだ加盟店・代理店は、自動でこの代理店に紐付きます（後から変更できるのは Admin のみ）。']]);
def('g-merchants', 'agent', '紹介加盟店', [...G, ['紹介加盟店','g-merchants']], () => `${tbl(['加盟店','種別','申込日','審査状況','端末','今月決済額#','今月の継続報酬#'], MERCHANTS.filter(m => m[5] === 'A-001').map(m => [h(m[1]), m[3], '2026-08-01', badge(m[4]), 'T-00' + (200 + m[1].length), yen(300000), yen(1800)]), {sel:[['審査状況',3,['稼働中','審査中','停止中']]]})}${sample}`, [[Q,'代理店に加盟店の個別取引（金額・日時）まで見せてよいか。案では件数と合計額のみ。']]);
def('g-tx', 'agent', '取引・継続報酬', [...G, ['取引・継続報酬','g-tx']], () => `${kpis([['今月の対象決済額',yen(5233300),'確定分のみ'],['継続報酬料率','0.6%','L3 プレミアム'],['今月の継続報酬',yen(31400),''],['承認待ち（未計上）',yen(24800),'確定後に計上']])}
  ${tbl(['日時','加盟店','チャネル','通貨','決済額#','継続報酬#','状態'], TX.filter(t => t.ag === 'A-001').slice(0, 10).map(t => [t.d, h(t.m), t.ch, t.coin, yen(t.amt), t.st === '完了' ? yen(t.amt * .006) : '—', badge(t.st)]), {date:1, sel:[['通貨',3,COINS]]})}${sample}`, []);
def('g-refer', 'agent', '代理店紹介', [...G, ['代理店紹介','g-refer']], () => `${tbl(['申込日','代理店名','ランク','加盟金#','紹介報酬（7%）#','状態'], [['2026-12-02','株式会社モック販売','L4 エグゼクティブ',yen(5000000),yen(350000),badge('審査中')]], {})}<p class="hint">紹介報酬 = 相手の加盟金（相手のランク）× 自分のランクの料率。加盟金の入金確認後に計上されます。</p>`, []);
def('g-shop', 'agent', '端末購入', [...G, ['端末購入','g-shop']], () => `<div class="split"><div class="card"><div style="height:200px;border-radius:8px;background:var(--bg2);display:flex;align-items:center;justify-content:center;color:var(--mute)">端末の写真</div><h2>MinaPay 決済端末（ZCS Z108）</h2><p>卸価格：<b>（要確認）</b>／台（税別）</p><div class="form">${fld('台数','number',{v:'5'})}${fld('支払い方法','select',{opts:['銀行振込（請求書発行）','クレジットカード（将来対応）','暗号資産（将来対応）']})}${fld('お届け先','text',{v:'登録住所'})}<button class="btn p">注文する</button></div></div>
  ${card('注文後の流れ', '<ol style="margin:0;padding-left:18px"><li>注文 → 請求書が発行されます（振込先は運営指定口座）</li><li>入金確認後、運営が端末番号を割り当てて発送します</li><li>届いた端末は「保有端末」に入ります</li><li>紹介した加盟店の審査が完了すると出荷指示が届くので、加盟店へ発送して出荷登録します</li></ol>')}</div>`, [[Q,'代理店の端末卸価格。'],[Q,'将来の暗号資産での購入は、MinaPay Crypto 自身の決済（運営ウォレット受取）で行う想定です。時期の目安は。']]);
def('g-orders', 'agent', '注文・請求書', [...G, ['注文・請求書','g-orders']], () => tbl(['注文日','注文番号','台数#','金額#','請求書','支払','状態'], [['2026-12-04','O-0081','5','（要確認）','<button class="btn s">PDF</button>',badge('未入金'),badge('出荷待ち')],['2026-10-11','O-0063','3','（要確認）','<button class="btn s">PDF</button>',badge('入金済'),badge('出荷済')]], {date:1}), []);
def('g-stock', 'agent', '保有端末・出荷', [...G, ['保有端末・出荷','g-stock']], () => `${tbl(['端末番号','入荷日','出荷先加盟店','出荷期限','出荷日','追跡番号','状態',''], [['T-00229','2026-11-25','ネイルサロン凪','2026-12-12','—','—',badge('出荷待ち'),'<button class="btn s p">出荷登録</button>'],['T-00230','2026-11-25','（未定）','—','—','—','在庫',''],['T-00228','2026-11-25','喫茶みなと','2026-12-01','2026-11-29','1234-5678-9012',badge('出荷済'),'']], {sel:[['状態',6,['出荷待ち','在庫','出荷済']]]})}`,
  [[D,'出荷登録した時点で、その端末の端末販売報酬が計上されます（資料の「出荷時」）。'],[Q,'販売報酬の計上は「代理店から加盟店への出荷時」でよいか、「運営から代理店への出荷時」か。']]);
def('g-rewards', 'agent', '報酬明細', [...G, ['報酬明細','g-rewards']], () => `${tbl(['対象月','端末販売#','継続#','紹介#','月額費用#','支払額#','支払日','状態',''], [['2026-11',yen(120000),yen(31400),yen(0),'−' + yen(30000),yen(121400),'2026-12-31',badge('未処理'),'<button class="btn s">明細PDF</button>'],['2026-10',yen(80000),yen(27100),yen(58800),'−' + yen(30000),yen(135900),'2026-11-30',badge('入金済'),'<button class="btn s">明細PDF</button>']], {date:1})}${sample}`, []);
def('g-profile', 'agent', '代理店情報・口座', [...G, ['代理店情報・口座','g-profile']], () => `<div class="form"><dl class="kv"><dt>代理店コード</dt><dd>A-001</dd><dt>ランク</dt><dd>L3 プレミアム</dd><dt>紹介元</dt><dd>—</dd></dl>${fld('会社名・屋号','text',{v:'株式会社サンプルリンク'})}${fld('担当者名','text')}${fld('メールアドレス','email')}${fld('電話番号','tel')}<h3>報酬の振込口座</h3>${fld('銀行名・支店名','text')}${fld('口座種別・番号','text')}${fld('口座名義（カナ）','text')}${fld('インボイス登録番号（任意）','text',{ph:'T + 13桁'})}<div class="row"><button class="btn p">保存</button></div></div>`, [[Q,'代理店の情報変更も Admin 承認制にするか（案では口座変更のみ承認制）。']]);

/* --- consumer --- */
def('c-apply', 'consumer', '加盟店申込フォーム', C, () => `<div class="form"><div class="alert i">紹介代理店：A-001（紹介URL経由のため自動入力）</div>
  <div class="f"><label>ご利用方法 <span class="req">*</span></label><div class="grid g2"><label class="card" style="margin:0;cursor:pointer"><input type="radio" name="t" checked> <b>端末あり</b><br><span class="hint">店頭で決済端末を使う＋オンライン決済</span></label><label class="card" style="margin:0;cursor:pointer"><input type="radio" name="t"> <b>オンラインのみ</b><br><span class="hint">メールリンク・請求書・HTMLタグ・API</span></label></div></div>
  ${fld('法人／個人','select',{opts:['法人','個人事業主'],req:1})}${fld('会社名・屋号','text',{req:1})}${fld('店舗名','text',{req:1})}${fld('業種','select',{opts:['飲食','小売','宿泊','美容','EC','サービス','その他'],req:1})}${fld('代表者名','text',{req:1})}${fld('メールアドレス','email',{req:1})}${fld('電話番号','tel',{req:1})}${fld('店舗住所','text',{req:1})}${fld('ウェブサイト','url')}${fld('月間の想定決済額','select',{opts:['〜10万円','10〜50万円','50〜100万円','100万円以上']})}${fld('端末の台数','number',{v:'1'})}${fld('本人確認書類','file',{req:1})}${fld('開業届・登記事項証明書','file',{req:1})}
  <label><input type="checkbox"> 加盟店規約に同意します <span class="req">*</span></label><button class="btn p">申し込む</button></div>`, [[D,'現行の加盟店申込フォーム（admin/public/register/merchant.php）の項目をベースに、「端末あり／オンラインのみ」の選択を追加します。']]);
let coStep = 0, coCoin = 'BTC';
const checkout = () => {
  const head = `<div class="row"><b>喫茶みなと</b><span class="sp"></span><span class="hint">MinaPay Crypto</span></div><p class="hint" style="margin:4px 0 0">コーヒー豆 定期便（12月分）</p><div class="amt">${yen(3240)}</div>`;
  const body = [
    `<h3>支払う通貨を選択</h3><div class="coins">${COINS.map(c => `<button class="coin ${c === coCoin ? 'on' : ''}" data-coin="${c}"><b>${c}</b><small>${h(COIN_NAME[c].split(' ')[0])}</small></button>`).join('')}</div><p class="hint">1 ${coCoin} = ${coCoin === 'JPYC' ? '¥1' : yen({BTC:14552300,ETH:512367,SOL:21470,XRP:342.1}[coCoin])}（レートは15分間固定）</p><button class="btn p" style="width:100%" data-co="1">次へ</button>`,
    `<h3>ウォレットで送金してください</h3>${qr()}<dl class="kv"><dt>送金額</dt><dd><b>${coCoin === 'BTC' ? '0.00022271' : coCoin === 'JPYC' ? '3240.17' : '…'} ${coCoin}</b> <button class="btn s" data-copy>コピー</button></dd><dt>送金先</dt><dd><code>bc1q…7k2m</code> <button class="btn s" data-copy>コピー</button></dd>${coCoin === 'XRP' ? '<dt>宛先タグ</dt><dd><b>104233</b>（必ず入力）</dd>' : ''}<dt>残り時間</dt><dd>14:32</dd></dl><p class="hint">金額は1桁でも違うと自動で確認できません。表示どおりの金額を送ってください。取引所から送る場合は手数料が差し引かれないかご確認ください。</p><button class="btn" style="width:100%" data-co="2">（デモ）送金を検知させる</button>`,
    `<h3>送金を受け付けました</h3><p>ブロックチェーンでの承認を待っています。このページを閉じても大丈夫です。確定したらメールでお知らせします。</p>${progress(2, 6)}<button class="btn" style="width:100%;margin-top:12px" data-co="3">（デモ）承認を完了させる</button>`,
    `<h3 style="color:var(--ok)">お支払いが完了しました</h3><dl class="kv"><dt>決済ID</dt><dd>P240140</dd><dt>TxID</dt><dd><code>9f3c…a81e</code></dd></dl><div class="form" style="margin-top:12px">${fld('領収書の送付先メール','email',{ph:'任意'})}</div><button class="btn p" style="width:100%;margin-top:8px" data-co="0">ショップに戻る</button>`][coStep];
  return `<div class="co">${head}<hr style="border:0;border-top:1px solid var(--line);margin:16px 0">${body}</div>`;
};
def('c-checkout', 'consumer', '決済ページ（ホスト型）', C, () => `<div style="padding:12px 0">${checkout()}</div>`, [[D,'白・黒・グレーを基本に、MinaPay の赤は最小限（強調とエラーのみ）にしています。'],[D,'送金を検知した時点で「受付」を表示し、お客様はページを閉じられます。'],[D,'スマホのウォレットアプリで開けるよう、QR の内容は各通貨の標準形式（BIP21 / EIP-681 / Solana Pay / XRP URI）にします。'],[Q,'お客様のメールアドレス入力は任意でよいか。']]);
def('c-modal', 'consumer', 'モーダル決済（ECサイト埋め込み）', C, () => `<div class="ec"><p class="hint">ここから下は加盟店の EC サイト（例）です</p><div class="row"><div style="width:120px;height:120px;background:var(--bg2);border-radius:8px"></div><div><b>オリジナルTシャツ</b><p>${yen(5500)}（税込）</p><button class="btn p" data-modal>暗号資産で支払う</button></div></div></div><div id="mdl"></div>`, [[D,'加盟店サイトには script タグを1行貼るだけで、ボタンを押すとページ上に決済画面が重なって開きます。']]);
def('c-mail', 'consumer', 'メールリンク受信〜決済', C, () => `<div class="split">${card('お客様に届くメール', `<p class="hint">差出人：MinaPay Crypto &lt;no-reply@minapay-crypto.com&gt;</p><p><b>喫茶みなと からのお支払いのお願い</b></p><p>コーヒー豆 定期便（12月分）<br>お支払い金額：${yen(3240)}</p><p><a class="btn r" href="#c-checkout">お支払いはこちら</a></p><p class="hint">有効期限：2026-12-13。心当たりのない場合はこのメールを破棄してください。</p>`)}${card('リンクを開いた後', '<p>決済ページ（ホスト型）と同じ画面が開きます。</p><a class="btn" href="#c-checkout">決済ページを見る</a>')}</div>`, [[D,'フィッシング対策として、メールには加盟店名と金額のみを書き、ウォレットアドレスは載せません（決済ページで表示）。']]);
def('c-invoice', 'consumer', '請求書ページ', C, () => `<div class="card" style="max-width:720px"><div class="row"><h2 style="margin:0">請求書</h2><span class="sp"></span><span class="hint">MP-INV-0012 ／ 発行日 2026-12-02</span></div><p>株式会社サンプル 御中</p>${tbl(['品目','数量#','単価#','金額#'], [['ケータリング（30名）','1',yen(150000),yen(150000)]], {nofilter:true})}<dl class="kv" style="margin-top:12px"><dt>小計</dt><dd>${yen(150000)}</dd><dt>消費税（10%）</dt><dd>${yen(15000)}</dd><dt><b>合計</b></dt><dd><b>${yen(165000)}</b></dd><dt>支払期限</dt><dd>2026-12-31</dd><dt>発行者</dt><dd>喫茶みなと（登録番号 T0000000000000）</dd></dl><div class="row" style="margin-top:16px"><a class="btn p" href="#c-checkout">暗号資産で支払う</a><button class="btn">PDFをダウンロード</button></div></div>`, []);

/* --- api --- */
def('x-overview', 'api', 'API 概要・認証', X, () => `<p>MinaPay Crypto の REST API で、自社サイトやシステムから決済を作成・確認できます。</p>
  ${card('基本', `<dl class="kv"><dt>ベースURL</dt><dd><code>https://api.minapay-crypto.com/v1</code></dd><dt>形式</dt><dd>JSON（UTF-8）</dd><dt>認証</dt><dd><code>Authorization: Bearer sk_live_…</code>（秘密キー）</dd><dt>テスト</dt><dd><code>sk_test_…</code> を使うとテストモード（実際の送金なし）</dd><dt>キーの取得</dt><dd>加盟店管理画面 › <a href="#m-api">API・開発者</a></dd><dt>冪等性</dt><dd><code>Idempotency-Key</code> ヘッダーで二重作成を防止</dd><dt>レート制限</dt><dd>100リクエスト／分（超過時 429）</dd></dl>`)}
  ${tbl(['メソッド','パス','用途'], [['POST','/v1/payments','決済を作成し、決済ページURLを受け取る'],['GET','/v1/payments/{id}','決済の状態を取得'],['GET','/v1/payments','決済の一覧（期間・状態で絞り込み）'],['POST','/v1/payments/{id}/cancel','未入金の決済を取り消す'],['POST','/v1/payment_links','メールリンクを作成'],['POST','/v1/invoices','請求書を作成'],['GET','/v1/rates','現在のレート']], {nofilter:true})}`, [[D,'API の設計は Stripe の形（Bearer 認証・公開/秘密キー・テストキー・Webhook 署名）に合わせます。']]);
def('x-payments', 'api', '決済API', [...X, ['決済API','x-payments']], () => `<h2>決済を作成</h2><pre>curl https://api.minapay-crypto.com/v1/payments \\
  -H "Authorization: Bearer sk_test_xxx" \\
  -H "Idempotency-Key: order-10023" \\
  -d amount_jpy=5500 \\
  -d description="オリジナルTシャツ" \\
  -d order_id=10023 \\
  -d success_url=https://shop.example.com/thanks</pre>
  <h3>レスポンス</h3><pre>{
  "id": "pay_8Hk2…",
  "status": "waiting_payment",
  "amount_jpy": 5500,
  "checkout_url": "https://pay.minapay-crypto.com/c/pay_8Hk2…",
  "expires_at": "2026-12-06T12:15:00+09:00",
  "livemode": false
}</pre>
  <h2>状態（status）</h2>${tbl(['値','意味'], [['waiting_payment','送金待ち'],['detected','送金を検知（受付済み）。承認待ち'],['confirmed','モードで決めた承認数に到達＝確定'],['underpaid','不足入金'],['expired','期限切れ'],['canceled','取り消し']], {nofilter:true})}
  <p class="hint">確定判定には加盟店が設定した決済モードを使います。決済ごとに指定したい場合は <code>confirmation_mode</code>（speed / normal / security）を渡せます。</p>`, [[Q,'決済ごとのモード指定を API で許すか。']]);
def('x-webhooks', 'api', 'Webhook', [...X, ['Webhook','x-webhooks']], () => `<p>決済の状態が変わると、登録した URL に POST で通知します。</p>${tbl(['イベント','タイミング'], [['payment.detected','送金を検知した（未確定）'],['payment.confirmed','確定した（商品の発送はこれを待つことを推奨）'],['payment.underpaid','不足入金'],['payment.expired','期限切れ'],['payment.alert','承認遅延などのアラート']], {nofilter:true})}
  <h3>署名の検証</h3><pre>MinaPay-Signature: t=1733456789,v1=5257a869e7ecebeda32a…
// v1 = HMAC-SHA256( webhook_secret, t + "." + 生のリクエストボディ )</pre><p class="hint">2xx 以外が返ると、最大24時間、間隔を空けて再送します。</p>`, []);
def('x-sandbox', 'api', 'テストモード', [...X, ['テストモード','x-sandbox']], () => `<p>テストキー（<code>sk_test_</code>）で作った決済は、実際のブロックチェーンを使いません。決済ページに「テスト」表示が出て、ボタンで各状態を再現できます。</p>${tbl(['テスト用の操作','結果'], [['「送金を検知」ボタン','payment.detected を送信'],['「確定」ボタン','payment.confirmed を送信'],['「不足入金」ボタン','payment.underpaid を送信'],['放置','期限で payment.expired']], {nofilter:true})}`, [[D,'別のテスト用アカウントは作らず、同じアカウントのテストキーで完結させます。']]);
def('x-terminal', 'api', '端末API（内部）', [...X, ['端末API','x-terminal']], () => `<p>Android 端末アプリとサーバーの連携用です（加盟店には公開しません）。</p>${tbl(['メソッド','パス','用途'], [['POST','/terminal/v1/activate','加盟店ログイン＋アクティベートキーで端末を有効化。端末トークンを発行'],['GET','/terminal/v1/config','店舗名・受取ウォレット・決済モード・使える通貨'],['GET','/terminal/v1/rates','サーバーの平均レート'],['POST','/terminal/v1/payments','決済を作成（端数・宛先タグ・reference はサーバーで割当）'],['GET','/terminal/v1/payments/{id}','状態（承認数）を取得'],['POST','/terminal/v1/heartbeat','端末の稼働状況（最終通信）']], {nofilter:true})}`,
  [[D,'決済の作成と監視をサーバー側に移し、端末は表示と印刷に専念します。端末の電源が切れても承認待ちの追跡が続きます。'],[Q,'端末がオフラインのとき（通信できないとき）は決済不可とする案です。よいか。']]);

/* ===== render ===== */
const app = document.getElementById('app');
const toast = t => { const el = document.getElementById('toast'); el.textContent = t; el.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => el.classList.remove('on'), 2200); };
const modalHtml = () => `<div class="modal-bg" data-close>${checkout().replace('<div class="co">', '<div class="co" role="dialog" aria-modal="true" aria-label="暗号資産で支払う"><div class="row"><span class="sp"></span><button class="btn s" data-close aria-label="閉じる">閉じる</button></div>')}</div>`;
const refreshCo = () => { const m = document.getElementById('mdl'); if (m && m.innerHTML) m.innerHTML = modalHtml(); else render(); };
function render() {
  const id = S[location.hash.slice(1)] ? location.hash.slice(1) : 'home';
  const s = S[id]; tblN = 0; seed = 7;
  document.title = s.t + '｜MinaPay Crypto 画面モック';
  document.querySelectorAll('.portals a').forEach(a => a.classList.toggle('on', a.dataset.p === s.p));
  const menu = MENU[s.p].map(([sec, items]) => `${sec ? `<h4>${h(sec)}</h4>` : ''}${items.map(([l, r]) => `<a href="#${r}" class="${r === id || (s.crumbs[1] && s.crumbs[1][1] === r) ? 'on' : ''}">${h(l)}</a>`).join('')}`).join('');
  const crumbs = [...s.crumbs]; if (!crumbs.length || crumbs[crumbs.length - 1][1] !== id) crumbs.push([s.t, id]);
  const parent = crumbs.length > 1 ? crumbs[crumbs.length - 2][1] : 'home';
  const crumbHtml = crumbs.map(([l, r], i) => i === crumbs.length - 1 ? `<span aria-current="page">${h(l)}</span>` : `<a href="#${r}">${h(l)}</a>`).join(' › ');
  const notes = s.n.length ? `<ol>${s.n.map(([k, t]) => `<li><span class="tag ${k === D ? 'd' : ''}">${k}</span>${h(t)}</li>`).join('')}</ol>` : '<p class="hint">この画面の論点はありません。</p>';
  app.innerHTML = `<nav class="side" aria-label="メニュー">${menu}</nav><main><div class="crumb"><button class="back" data-go="${parent}" aria-label="一つ上の画面に戻る">‹ 戻る</button>${crumbHtml}</div><h1>${h(s.t)}</h1>${s.r()}</main><aside class="notes" aria-label="この画面の論点"><h3>この画面の論点</h3>${notes}<p class="hint" style="margin-top:16px"><a href="#s-open">要確認の一覧へ</a></p></aside>`;
  document.querySelectorAll('.filters[data-t]').forEach(f => {
    const t = document.getElementById(f.dataset.t), cnt = f.querySelector('[data-count]');
    const run = () => { const q = f.querySelector('input[type=search]').value.trim().toLowerCase(); const sels = [...f.querySelectorAll('select[data-col]')].map(x => x.value);
      let n = 0; t.querySelectorAll('tbody tr').forEach(tr => { const txt = tr.textContent.toLowerCase(); const ok = (!q || txt.includes(q)) && sels.every(v => !v || [...tr.cells].some(c => c.textContent.trim() === v || c.textContent.includes(v))); tr.style.display = ok ? '' : 'none'; if (ok) n++; }); cnt.textContent = n + '件'; };
    f.addEventListener('input', run); run();
  });
  window.scrollTo(0, 0);
}
document.addEventListener('click', e => {
  const go = e.target.closest('[data-go]'); if (go && !e.target.closest('a,button:not([data-go])')) { location.hash = go.dataset.go; return; }
  if (go && go.tagName === 'BUTTON') { location.hash = go.dataset.go; return; }
  if (e.target.closest('[data-csv]')) toast('CSVダウンロード（モック）：実装時は絞り込み結果を Excel で開ける形式で出力します');
  if (e.target.closest('[data-copy]')) toast('コピーしました（モック）');
  const tab = e.target.closest('[data-tab]'); if (tab) { tab.parentElement.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === tab)); toast('タブ切替（モックでは先頭タブの内容のみ表示）'); }
  const coin = e.target.closest('[data-coin]'); if (coin) { coCoin = coin.dataset.coin; refreshCo(); return; }
  const co = e.target.closest('[data-co]'); if (co) { coStep = +co.dataset.co; refreshCo(); return; }
  if (e.target.closest('[data-modal]')) { coStep = 0; document.getElementById('mdl').innerHTML = modalHtml(); return; }
  const cl = e.target.closest('[data-close]'); if (cl && (e.target === cl || e.target.closest('button[data-close]'))) { document.getElementById('mdl').innerHTML = ''; coStep = 0; }
});
document.addEventListener('submit', e => e.preventDefault());
document.getElementById('portals').innerHTML = PORTALS.map(([k, l, r]) => `<a href="#${r}" data-p="${k}">${h(l)}</a>`).join('');
window.addEventListener('hashchange', () => { coStep = 0; render(); });
render();
}
