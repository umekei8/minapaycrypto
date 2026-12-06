{
const {h, yen, ap, COINS, RATE, fq, ico, qrSvg, card, def} = MP;
const T = [['決済端末アプリ','t-flow']], D = '決定', Q = '要確認';
const tb = (title = '喫茶みなと') => `<div class="tb"><img src="img/logo.png" alt="みなペイ Crypto"><span class="sp"></span><span class="hint">${h(title)}</span><span aria-hidden="true">☰</span></div>`;
const dev = (cap, inner) => `<div><div class="dev"><div class="scr">${inner}</div></div><div class="cap"><b>${h(cap[0])}</b><br>${h(cap[1] || '')}</div></div>`;
const Y = 3240, q = c => fq(Y / RATE[c] + (c === 'JPYC' ? .17 : 0), c);

// Exact amount = server-assigned. BTC/ETH/JPYC get a unique tail; XRP/SOL use tag/reference instead.
const TAIL = {BTC:7e-8, ETH:7e-6, JPYC:.07, SOL:0, XRP:0};
let feeBy = 'merchant';
const fee = y => feeBy === 'consumer' ? Math.round((+y || 0) * MP.FEEI) : 0;
const tot = y => (+y || 0) + fee(y);
// Shown only when the merchant has set the platform fee to be paid by the customer.
const feeRows = (y, sz = 12) => feeBy === 'consumer' && y ? `<dl class="kv tfee" style="font-size:${sz}px"><dt>商品代金</dt><dd>${yen(+y)}</dd><dt>利用料（税込）</dt><dd>${yen(fee(y))}</dd><dt><b>お支払い合計</b></dt><dd><b>${yen(tot(y))}</b></dd></dl>` : '';
const est = (y, c) => tot(y) / RATE[c];
const exact = (y, c) => est(y, c) + TAIL[c];
const keypad = (live) => `<div class="keys">${['1','2','3','4','5','6','7','8','9','00','0','⌫'].map(k => live ? `<button data-h="tk" data-v="${k}" aria-label="${k === '⌫' ? '1文字消す' : k}">${k}</button>` : `<span>${k}</span>`).join('')}</div>`;
const chips = (c, live) => `<div class="tchips" role="radiogroup" aria-label="通貨">${COINS.map(x => `<${live ? 'button data-h="tc" data-v="' + x + '"' : 'span'} class="${x === c ? 'on' : ''}" role="radio" aria-checked="${x === c}">${ico(x, '')}<i>${x}</i></${live ? 'button' : 'span'}>`).join('')}</div>`;
const inputScr = (y, c, live) => `${tb()}<div class="bd"><span class="hint">お支払い金額（円）</span><div class="disp">${y ? yen(+y) : '<span style="color:#c4c7cc">¥0</span>'}</div>${feeBy === 'consumer' && y ? `<span class="hint" style="text-align:right">＋利用料（税込）${yen(fee(y))} ＝ お支払い <b>${yen(tot(y))}</b></span>` : ''}
  <div class="conv">${ico(c, '')}<div><b>${y ? fq(est(y, c), c) : '—'}</b> <small>${c}</small><br><span class="hint">1 ${c} ${ap(RATE[c])}（目安）</span></div></div>
  ${chips(c, live)}${keypad(live)}<button class="btn p w" style="height:48px" ${live ? 'data-h="tq"' : ''} ${y ? '' : 'disabled'}>QRを表示</button></div><div class="ft"><button class="btn s">履歴</button><button class="btn s">設定</button></div>`;
const qrScr = (y, c, live) => `${tb()}<div class="bd" style="align-items:center;text-align:center"><span class="hint">${yen(tot(y))} のお支払い</span><div class="big" style="margin:2px 0">${ico(c, '')}<div><b style="font-size:22px">${fq(exact(y, c), c)}</b> <small>${c}</small></div></div><div class="qrbox" style="width:170px;height:170px">${qrSvg()}${ico(c, '')}</div><span class="hint">${TAIL[c] ? '端数まで正確に送金してください' : c === 'XRP' ? '宛先タグ 48213 付き' : 'Solana Pay（reference付き）'}<br>残り 14:32 ／ 送金を待っています…</span></div><div class="ft"><button class="btn" ${live ? 'data-h="tb"' : ''}>戻る・取消</button>${live ? '<button class="btn" data-h="tr" style="flex:1.4">（デモ）送金を検知</button>' : ''}</div>`;
// Customer display: portrait 800x1280 (same as current SecondScreenRenderer). Never shows fees or merchant data.
const cscr = (k, y = '3240', c = 'BTC') => {
  const body = {
    idle: `<img src="img/logo.png" alt="みなペイ Crypto" style="width:78%"><b style="font-size:15px;margin-top:10px">いらっしゃいませ</b><span class="hint">暗号資産でお支払いいただけます</span><div style="display:flex;gap:4px;margin-top:6px">${COINS.map(x => ico(x, '')).join('')}</div>`,
    input: `<span class="hint">お支払い金額</span><b style="font-size:24px">${y ? yen(tot(y)) : '¥0'}</b>${feeRows(y)}<div class="big" style="margin:8px 0 0">${ico(c, '')}<div><b style="font-size:17px">${y ? fq(est(y, c), c) : '—'}</b> <small>${c}</small></div></div><span class="hint">目安の数量です（QR表示時に確定）</span>`,
    qr: `${feeRows(y, 11) || `<span class="hint">${yen(tot(y))}</span>`}<div class="big" style="margin:0">${ico(c, '')}<div><b style="font-size:16px">${fq(exact(y, c), c)}</b> <small>${c}</small></div></div><div class="qrbox" style="width:${feeBy === 'consumer' ? 120 : 150}px;height:${feeBy === 'consumer' ? 120 : 150}px;margin:6px auto">${qrSvg()}${ico(c, '')}</div><span class="hint">スマホのウォレットで読み取ってください<br>残り 14:32</span>`,
    recv: `<div style="font-size:40px;color:var(--info)">◔</div><b style="font-size:16px">送金を受け付けました</b><span class="hint">ブロックチェーンの承認を確認中です。<br>このままお帰りいただけます。</span>`,
    done: `<div style="font-size:44px;color:var(--ok)">✓</div><b style="font-size:17px">お支払い完了</b><div class="big" style="margin:4px 0 0">${ico(c, '')}<div><b style="font-size:15px">${fq(exact(y, c), c)}</b> <small>${c}</small></div></div><span class="hint">ありがとうございました</span>`,
  }[k];
  return `<div class="cust"><div class="scr">${body}</div></div>`;
};
const CCAP = {idle:'待機中', input:'金額入力中（店員の入力に合わせて変わる）', qr:'QR表示', recv:'受付', done:'完了'};
const custCard = (k, y, c) => `<div>${cscr(k, y, c)}<div class="cap"><b>お客様側：${CCAP[k]}</b></div></div>`;
const pair = (m, k, cap) => `<div class="pair">${m}<div class="cside">${cscr(k)}<div class="cap"><b>お客様側</b><br>${h(CCAP[k])}</div></div></div>`;
const SCR = {
  login: dev(['1. ログイン','加盟店コードとパスワード（加盟店管理画面と同じ）'], `<div class="bd" style="justify-content:center"><img src="img/logo.png" alt="みなペイ Crypto" style="width:80%;margin:0 auto 12px"><div class="f"><label>加盟店コード</label><input value="M-0001"></div><div class="f"><label>パスワード</label><input type="password" value="xxxxxxxx"></div><button class="btn p w">ログイン</button></div>`),
  act: dev(['2. アクティベート','加盟店画面で発行したキーを入力、またはQRを読み取り'], `${tb('初期設定')}<div class="bd"><p style="margin:0"><b>端末をアクティベート</b></p><p class="hint" style="margin:0">加盟店管理画面「端末管理」で発行したキーを入力してください。</p><div class="f"><label>アクティベートキー</label><input value="ACT-7Q4K-M2XP"></div><button class="btn w">QRコードを読み取る</button><span class="sp"></span><button class="btn p w">アクティベート</button></div>`),
  ready: dev(['3. 設定の受け取り','店舗名・受取ウォレット・決済モードをサーバーから取得'], `${tb('初期設定')}<div class="bd"><p style="margin:0;color:var(--ok)"><b>アクティベートしました</b></p><dl class="kv" style="grid-template-columns:80px 1fr;font-size:12px"><dt>店舗</dt><dd>喫茶みなと</dd><dt>端末</dt><dd>T-00244</dd><dt>モード</dt><dd>ノーマル</dd><dt>通貨</dt><dd>${COINS.map(c => ico(c)).join('')}</dd></dl><p class="hint">受取ウォレットは加盟店管理画面で管理され、この端末では変更できません。</p><span class="sp"></span><button class="btn p w">利用を開始</button></div>`),
  amount: dev(['4. 金額と通貨','円を入れて通貨を選ぶと、数量をその場で表示'], inputScr('3240', 'BTC')),
  qr: dev(['5. QR表示','お客様側ディスプレイにも同じQRを表示'], qrScr('3240', 'BTC')),
  recv: dev(['6. 受付（ノーマル・セキュリティ）','検知した時点で次の決済へ進める'], `${tb()}<div class="bd" style="text-align:center"><div style="font-size:40px;color:var(--info)">◔</div><b>送金を受け付けました</b><div class="big" style="margin:0">${ico('BTC', '')}<div><b style="font-size:20px">${q('BTC')}</b> <small>BTC</small></div></div><div style="text-align:left">${MP.progress(1, 6)}</div><p class="hint">承認はサーバーが引き続き確認します。確定すると履歴とメールでお知らせします。</p><span class="sp"></span><button class="btn w">受付控えを印刷</button><button class="btn p w" style="height:48px">次の決済へ</button></div>`),
  done: dev(['7. 完了','確定（スピードは検知時、ノーマルは1承認）'], `${tb()}<div class="bd" style="text-align:center"><div style="font-size:44px;color:var(--ok)">✓</div><b style="font-size:18px">お支払い完了</b><div class="big" style="margin:0">${ico('XRP', '')}<div><b style="font-size:20px">${q('XRP')}</b> <small>XRP</small></div></div><span class="hint">${ap(Y)}</span><span class="sp"></span><button class="btn w">レシートを印刷</button><button class="btn p w" style="height:48px">次の決済へ</button></div>`),
  receipt: dev(['8. レシート（印刷イメージ）','プリンター部分は現行コードを流用'], `<div class="bd" style="background:#fafafa"><div style="background:#fff;border:1px dashed #ccc;padding:14px;font-family:ui-monospace,monospace;font-size:11px;line-height:1.6"><div style="text-align:center"><img src="img/logo.png" alt="" style="width:70%"><br>喫茶みなと<br>東京都（サンプル）</div>------------------------------<br>2026-12-06 12:04　T-00228<br>決済ID P240140<br>------------------------------<br>金額　　　　　　　 ${yen(Y)}<br>通貨　　　　　　　 XRP<br>数量　　　 ${q('XRP')} XRP<br>レート　1 XRP ${ap(RATE.XRP)}<br>状態　　　　　　　 確定<br>TxID 9f3c…a81e<br>------------------------------<br><div style="text-align:center">ありがとうございました</div></div></div>`),
  hist: dev(['9. 取引履歴','承認待ちの進み具合も表示'], `${tb()}<div class="bd"><b>取引履歴（今日）</b>${MP.TX.slice(0, 5).map(t => `<div style="display:flex;gap:8px;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">${ico(t.coin)}<div style="flex:1"><b style="font-size:12px">${fq(t.q, t.coin)} ${t.coin}</b><br><span class="hint">${t.d.slice(11)} ／ ${ap(t.amt)}</span></div>${MP.badge(t.st)}</div>`).join('')}</div><div class="ft"><button class="btn">戻る</button></div>`),
  set: dev(['10. 設定','閲覧のみ。変更は加盟店管理画面で'], `${tb()}<div class="bd"><b>設定</b><dl class="kv" style="grid-template-columns:90px 1fr;font-size:12px"><dt>店舗</dt><dd>喫茶みなと</dd><dt>端末</dt><dd>T-00228</dd><dt>決済モード</dt><dd>ノーマル</dd><dt>受取ウォレット</dt><dd>加盟店管理画面で設定済み（5通貨）</dd><dt>アプリ版</dt><dd>2.0.0</dd><dt>通信</dt><dd>オンライン</dd></dl><button class="btn w">プリンターのテスト印刷</button><button class="btn w">サポートに連絡</button><button class="btn w">利用規約・アプリ情報</button><span class="sp"></span><button class="btn o w">ログアウト</button></div>`),
};
const cust = `<h2>お客様側ディスプレイ</h2><div class="devs">${['idle','input','qr','recv','done'].map(k => custCard(k)).join('')}</div>`;
const row = keys => `<div class="devs">${keys.map(k => SCR[k]).join('')}</div>`;

def('t-flow', 'terminal', '画面の流れ（一覧）', T, () => `<div class="alert i">新しい決済端末アプリ（ZCS Z108）の紙芝居です。横にスクロールして順に見られます。現行アプリとの違いは <a href="#s-app">現状分析</a> を参照してください。</div>
  <h2>初期設定（初回のみ）</h2>${row(['login','act','ready'])}<h2>決済（店員側）</h2>${row(['amount','qr','recv','done','receipt'])}${cust}<h2>その他</h2>${row(['hist','set'])}`,
  [[D,'決済は2画面。1画面目で「円の金額」と「通貨」を入れると数量をその場で表示し、2画面目でQRを出します。'],[D,'お客様側ディスプレイは各場面で店員側と連動します（利用料・加盟店向けの情報は出しません）。'],[D,'受取ウォレット・決済モードは端末で変更できず、サーバーから取得します。'],[D,'ブロックチェーンの監視はサーバーで行い、端末は受付の時点で次の決済へ進めます。'],[Q,'端末の画面サイズ・縦横（Z108 の実機）に合わせて最終調整します。実機の画面写真があれば共有してください。']]);
def('t-setup', 'terminal', 'ログイン・アクティベート', [...T, ['ログイン・アクティベート','t-setup']], () => `${row(['login','act','ready'])}${card('', '<p style="margin:0">加盟店管理画面の <a href="#m-device-activate">アクティベートキー発行</a> と対になる画面です。</p>')}`, [[D,'ログインは加盟店アカウント。現行の「Admin アカウントでログイン」は廃止します。'],[D,'受取ウォレットは加盟店管理画面でのみ登録・変更します（メール確認コード付き）。端末は表示のみで、変更されると次回の設定取得で反映し、端末とメールでお知らせします。現行アプリの端末内ウォレット設定は廃止します。'],[D,'アクティベート後は端末ごとの認証トークンで通信し、パスワードは端末に保存しません。']]);
const tp = {y:'3240', c:'BTC', st:'input'};
const merch = () => tp.st === 'input' ? inputScr(tp.y, tp.c, true) : tp.st === 'qr' ? qrScr(tp.y, tp.c, true)
  : `${tb()}<div class="bd" style="text-align:center"><div style="font-size:40px;color:${tp.st === 'done' ? 'var(--ok)' : 'var(--info)'}">${tp.st === 'done' ? '✓' : '◔'}</div><b>${tp.st === 'done' ? 'お支払い完了' : '送金を受け付けました'}</b><div class="big" style="margin:0">${ico(tp.c, '')}<div><b style="font-size:20px">${fq(exact(tp.y, tp.c), tp.c)}</b> <small>${tp.c}</small></div></div><span class="hint">${ap(tot(tp.y))}</span>${tp.st === 'recv' ? `<div style="text-align:left">${MP.progress(1, MP.NEED[tp.c][1] || 1)}</div><p class="hint">承認はサーバーが引き続き確認します。</p><button class="btn w" data-h="td">（デモ）確定させる</button>` : ''}<span class="sp"></span><button class="btn p w" style="height:48px" data-h="tn">次の決済へ</button></div>`;
const tpView = () => `<div class="pair live"><div><div class="dev"><div class="scr">${merch()}</div></div><div class="cap"><b>店員側（操作できます）</b></div></div><div class="cside">${cscr(tp.st, tp.y, tp.c)}<div class="cap"><b>お客様側</b><br>${h(CCAP[tp.st])}</div></div></div>`;
const feeCtl = () => `<div class="row" style="margin-bottom:12px"><span class="hint">デモ設定：利用料の負担</span><div class="tabs" style="margin:0;border:0">${[['merchant','加盟店'],['consumer','消費者']].map(([k, l]) => `<button class="${feeBy === k ? 'on' : ''}" data-h="tfee" data-v="${k}">${l}</button>`).join('')}</div></div>`;
const tpRefresh = () => { const el = document.getElementById('tpay'); if (el) el.innerHTML = tpView(); };
MP.on('tk', b => { const k = b.dataset.v; tp.y = k === '⌫' ? tp.y.slice(0, -1) : (tp.y + k).replace(/^0+/, '').slice(0, 8); tpRefresh(); });
MP.on('tfee', b => { feeBy = b.dataset.v; b.parentElement.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); tpRefresh(); });
MP.on('tc', b => { tp.c = b.dataset.v; tpRefresh(); });
MP.on('tq', () => { if (tp.y) { tp.st = 'qr'; tpRefresh(); } });
MP.on('tb', () => { tp.st = 'input'; tpRefresh(); });
MP.on('tr', () => { tp.st = 'recv'; tpRefresh(); });
MP.on('td', () => { tp.st = 'done'; tpRefresh(); });
MP.on('tn', () => { Object.assign(tp, {y:'', c:'BTC', st:'input'}); tpRefresh(); });
def('t-pay', 'terminal', '決済（金額・通貨 → QR）', [...T, ['決済','t-pay']], () => { tp.st = 'input'; tp.y = tp.y || '3240'; return `<div class="alert i">テンキーと通貨ボタンを押すと、店員側・お客様側の両方がその場で変わります。</div>${feeCtl()}<div id="tpay">${tpView()}</div>${card('数量の決まり方', `<dl class="kv"><dt>1画面目</dt><dd>端末がサーバーから取得した平均レート（1分ごとに更新）で計算した<b>目安</b>の数量</dd><dt>2画面目</dt><dd>「QRを表示」でサーバーが決済を作成し、レートを15分固定。BTC・ETH・JPYC は識別用の端数（末尾数桁）が付くため、1画面目と末尾がわずかに変わります。XRP は宛先タグ、SOL は reference で識別するので数量は変わりません。</dd></dl>`)}`; },
  [[D,'1画面目で金額と通貨を同時に選び、数量をその場で表示。2画面目は QR のみ。'],[D,'通貨を変えても金額は消えません（お客様が迷っても入れ直し不要）。'],[D,'お客様側にも金額入力中から同じ数量を表示し、QR 画面では同じ QR を出します。'],[D,'利用料が「消費者負担」の加盟店では、店員側・お客様側の両方に「商品代金＋プラットフォーム利用料（税込）＝お支払い合計」を表示し、その合計で数量を計算します（上のデモ設定で切替）。']]);
def('t-cust', 'terminal', 'お客様側ディスプレイ', [...T, ['お客様側ディスプレイ','t-cust']], () => `<p>Z108 のお客様側ディスプレイ（縦長。現行アプリは 800×1280 で描画）に出す画面です。店員側の画面と連動して切り替わります。</p>
  <div class="devs">${pair(SCR.amount.replace(/<div class="cap">[\s\S]*$/, '</div>'), 'input')}${pair(SCR.qr.replace(/<div class="cap">[\s\S]*$/, '</div>'), 'qr')}</div>${cust}
  ${card('表示するもの／しないもの', MP.tbl(['項目','お客様側'], [['店舗名・ロゴ','表示'],['金額（円）・通貨・数量・QR','表示'],['承認の状況（受付・完了）','表示'],['プラットフォーム利用料（税込）','消費者負担の加盟店のみ表示（内訳として）'],['加盟店の受取額・料率','表示しない'],['受取ウォレットのアドレス文字列','表示しない（QRに含む）']], {nofilter:true}))}`,
  [[D,'お客様側の描画は現行アプリの SecondScreenRenderer（ビットマップ描画）を流用し、デザインだけ差し替えます。'],[Q,'待機中の画面に店舗の広告画像などを出したいか。']]);

def('t-done', 'terminal', '受付・完了・印刷', [...T, ['受付・完了・印刷','t-done']], () => row(['recv','done','receipt']), [[D,'現行の「完了にする（オンチェーン確認なしで完了）」と「デモ決済」ボタンは本番アプリから削除します。'],[Q,'受付控え・レシートに印字したい項目（店舗の電話番号、インボイス登録番号など）。']]);
def('t-history', 'terminal', '取引履歴', [...T, ['取引履歴','t-history']], () => row(['hist']), [[D,'履歴はサーバーから取得し、承認待ちの進み具合も表示します。']]);
def('t-settings', 'terminal', '設定・サポート', [...T, ['設定・サポート','t-settings']], () => row(['set']), [[D,'設定は閲覧のみ。ログアウトなどの操作は端末内の確認画面で確認してから実行します。']]);
}
