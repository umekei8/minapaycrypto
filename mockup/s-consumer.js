{
const {h, yen, ap, COINS, COIN_NAME, CHAIN, RATE, DEC, fq, ico, card, fld, qrSvg, paper, progress, def, on, render} = MP;
const C = [['消費者決済・申込','c-checkout']], D = '決定', Q = '要確認';
const st = {yen:3240, coin:'BTC', step:0, feeBy:'merchant'};
const qty = (y, c) => { const base = y / RATE[c]; const tail = c === 'JPYC' ? 0.17 : c === 'XRP' ? 0 : 17 * 10 ** -DEC[c]; return +(base + tail).toFixed(DEC[c]); };
const total = () => st.feeBy === 'consumer' ? Math.round(st.yen * (1 + MP.FEEI)) : st.yen;
const ADDR = {BTC:'bc1qxyz…7k2m', ETH:'0x9a3f…41c', SOL:'9xQe…Kd2', XRP:'rN7x…Qe1', JPYC:'0x9a3f…41c'};

function checkout(modal) {
  const c = st.coin, y = total(), q = qty(y, c);
  const head = `<div class="shop"><b>喫茶みなと</b><span class="sp"></span>${modal ? '<button class="btn s" data-h="close" aria-label="閉じる">閉じる</button>' : ''}</div><p class="hint" style="margin:2px 0 10px">コーヒー豆 定期便（12月分）</p>`;
  const feeLine = st.feeBy === 'consumer' ? `<dl class="kv" style="grid-template-columns:1fr auto;font-size:13px;margin:8px 0"><dt>商品代金</dt><dd style="text-align:right">${yen(st.yen)}</dd><dt>プラットフォーム利用料（税込）</dt><dd style="text-align:right">${yen(Math.round(st.yen * MP.FEEI))}</dd><dt><b>お支払い合計</b></dt><dd style="text-align:right"><b>${yen(y)}</b></dd></dl>` : '';
  const big = `<div class="big">${ico(c, '')}<div><b>${fq(q, c)}</b> <small>${c}</small></div></div><p class="yen" style="text-align:center;margin:0">${ap(y)}　<span class="hint">1 ${c} ${ap(RATE[c])}（15分間固定）</span></p>`;
  const body = [
    `<div class="f"><label>お支払い金額（円）</label><input type="number" inputmode="numeric" value="${st.yen}" data-h="yen" aria-label="お支払い金額（円）" style="font-size:22px;height:48px;font-weight:700"></div>${feeLine}
     <h3>支払う暗号資産を選択</h3><div class="coins">${COINS.map(k => `<button class="coin ${k === c ? 'on' : ''}" data-h="coin" data-c="${k}">${ico(k, '')}<b>${k}</b></button>`).join('')}</div>
     ${big}<button class="btn p w" style="margin-top:14px;height:46px" data-h="step" data-s="1">${c} で支払う</button>`,
    `${big}<div class="qrbox">${qrSvg()}${ico(c, '')}</div><dl class="kv" style="grid-template-columns:96px 1fr;font-size:13px"><dt>ネットワーク</dt><dd>${CHAIN[c]}</dd><dt>送金先</dt><dd><code>${ADDR[c]}</code> <button class="btn s" data-copy>コピー</button></dd><dt>送金数量</dt><dd><b>${fq(q, c)} ${c}</b> <button class="btn s" data-copy>コピー</button></dd>${c === 'XRP' ? '<dt>宛先タグ</dt><dd><b>104233</b>（必ず入力）</dd>' : ''}<dt>残り時間</dt><dd>14:32</dd></dl>
     <p class="hint">数量は1桁でも違うと自動で確認できません。表示どおりの数量を送ってください。取引所から送る場合は、手数料が差し引かれない設定かご確認ください。</p><div class="row"><button class="btn" data-h="step" data-s="0">通貨を変える</button><button class="btn g" style="flex:1" data-h="step" data-s="2">（デモ）送金を検知させる</button></div>`,
    `${big}<h3 style="text-align:center">送金を受け付けました</h3><p style="text-align:center">ブロックチェーンでの承認を待っています。このページを閉じても大丈夫です。確定したらメールでお知らせします。</p>${progress(2, 6)}<button class="btn g w" style="margin-top:12px" data-h="step" data-s="3">（デモ）承認を完了させる</button>`,
    `${big}<h3 style="color:var(--ok);text-align:center">お支払いが完了しました</h3><dl class="kv" style="grid-template-columns:96px 1fr"><dt>決済ID</dt><dd>P240140</dd><dt>TxID</dt><dd><code>9f3c…a81e</code></dd></dl><div class="form" style="margin-top:12px">${fld('領収書の送付先メール（任意）','email')}</div><div class="row" style="margin-top:8px"><a class="btn" href="#c-receipt">領収書を表示</a><button class="btn p" style="flex:1" data-h="step" data-s="0">ショップに戻る</button></div>`][st.step];
  return `<div class="co" ${modal ? 'role="dialog" aria-modal="true" aria-label="暗号資産で支払う"' : ''}>${head}${body}<p class="hint" style="text-align:center;margin:10px 0 0;font-size:11px">お支払いを進めると<a href="#c-terms-user" target="_blank">決済サービス利用規約</a>に同意したものとみなします。</p><div class="pb">powered by <img src="img/logo.png" alt="みなペイ Crypto"></div></div>`;
}
const demoCtl = () => `<div class="row" style="justify-content:center;margin-bottom:12px"><span class="hint">デモ設定：プラットフォーム利用料の負担</span><div class="tabs" style="margin:0;border:0"><button class="${st.feeBy === 'merchant' ? 'on' : ''}" data-h="fee" data-v="merchant">加盟店</button><button class="${st.feeBy === 'consumer' ? 'on' : ''}" data-h="fee" data-v="consumer">消費者</button></div></div>`;
const refresh = () => { const m = document.getElementById('mdl'); if (m && m.innerHTML) m.innerHTML = `<div class="modal-bg">${checkout(true)}</div>`; else { const k = document.getElementById('co'); if (k) k.innerHTML = demoCtl() + checkout(false); } };
on('coin', b => { st.coin = b.dataset.c; refresh(); });
on('step', b => { st.step = +b.dataset.s; refresh(); });
on('fee', b => { st.feeBy = b.dataset.v; refresh(); });
on('close', () => { document.getElementById('mdl').innerHTML = ''; st.step = 0; });
on('open', () => { st.step = 0; document.getElementById('mdl').innerHTML = `<div class="modal-bg">${checkout(true)}</div>`; });
document.addEventListener('input', e => { if (e.target.matches('[data-h="yen"]')) { st.yen = Math.max(0, +e.target.value || 0); const c = st.coin, y = total(), q = qty(y, c); const box = e.target.closest('.co'); const b = box.querySelector('.big b'); if (b) b.textContent = fq(q, c); const yy = box.querySelector('.yen'); if (yy) yy.firstChild.textContent = ap(y) + '　'; } });
window.addEventListener('hashchange', () => { st.step = 0; });

def('c-checkout', 'consumer', '決済ページ', C, () => `<div id="co" style="padding:8px 0">${demoCtl()}${checkout(false)}</div>`,
  [[D,'金額（円）→ 暗号資産を選ぶ → 数量を大きく表示。通貨にはロゴを付け、QR の中央と上にも選んだ通貨のロゴを出します。'],[D,'白・グレーを基本に、MinaPay の赤はボタンと選択中の通貨に使います。'],[D,'利用料が「消費者負担」の加盟店では、商品代金と利用料の内訳を表示します（上のデモ設定で切替）。'],[D,'QR の中身は各通貨の標準形式（BIP21 / EIP-681 / Solana Pay / XRP URI）で、スマホのウォレットで読めます。'],[Q,'メールリンク・請求書など金額が決まっている決済では金額欄を固定表示にし、店頭QR・寄付など金額をお客様が入れる場合だけ入力可能にする案でよいか。']]);
def('c-modal', 'consumer', 'モーダル決済（EC埋め込み）', C, () => `<div class="ec"><p class="hint">ここから下は加盟店の EC サイト（例）です</p><div class="row" style="align-items:flex-start"><div style="width:140px;height:140px;background:var(--bg3);border-radius:8px"></div><div><b>オリジナルTシャツ</b><p>${yen(5500)}（税込）</p><button class="btn p" data-h="open">暗号資産で支払う</button></div></div></div><div id="mdl"></div>`,
  [[D,'加盟店サイトには script タグを1行貼るだけで、ボタンを押すとページ上に決済画面が重なって開きます（HTMLタグ決済）。']], () => { st.yen = 5500; });
def('c-invoice', 'consumer', '請求書ページ', C, () => `<div class="row" style="justify-content:center;margin-bottom:12px"><a class="btn p" href="#c-checkout">暗号資産で支払う</a><button class="btn" data-toast="PDFをダウンロード（モック）">PDFをダウンロード</button></div>${MP.custInvoice()}`, [[D,'請求書は日本の一般的な請求書の書式（宛名・発行者・登録番号・税率別の消費税・支払期限）に合わせ、支払い用のQRとURLを載せます。']]);
def('c-receipt', 'consumer', '領収書', C, () => paper('領収書', `<div class="two"><div><div class="to">　　　　　　　　 様</div><div class="amt"><span>金額</span><b>${yen(3240)}</b></div><p>但し　コーヒー豆 定期便（12月分）として<br>上記正に領収いたしました。</p></div><div style="text-align:right"><p>No. P240140<br>2026-12-06</p><p><b>喫茶みなと</b><br>東京都（サンプル）<br>登録番号：T0000000000000（サンプル）</p></div></div>
  <table><tbody><tr><td>お支払い方法</td><td>暗号資産（みなペイ Crypto）</td></tr><tr><td>お支払い数量</td><td>${ico('BTC')}0.00022271 BTC</td></tr><tr><td>適用レート</td><td>1 BTC ${ap(14552300)}</td></tr><tr><td>TxID</td><td><code>9f3c…a81e</code></td></tr><tr><td>内消費税（10%）</td><td>${yen(294)}</td></tr></tbody></table>`, 'receipt-P240140.pdf'), [[Q,'領収書の発行者は加盟店とし、宛名はお客様が入力できる形でよいか。']]);

const applyForm = (agent) => `<div class="card" style="max-width:760px"><div style="text-align:center"><img src="img/logo.png" alt="みなペイ Crypto" style="height:40px"><h2 style="border:0;padding:0;text-align:center">${agent ? '代理店お申込み' : '加盟店お申込み'}</h2></div><div class="form" style="margin:0 auto">
  ${fld('紹介者コード','text',{v:'A-001',hint:'紹介URLからお越しの場合は自動で入ります。紹介を受けた方はコードを入力してください（任意）'})}
  ${agent ? fld('希望ランク','select',{opts:['L1 ベーシック（加盟金0円）','L2 スタンダード（39.8万円）','L3 プレミアム（98万円）','L4 エグゼクティブ（500万円）','L5 マスター（1,000万円）'],req:1}) : `<div class="f"><label>ご利用方法 <span class="req">*</span></label><div class="grid g2"><label class="card" style="margin:0;cursor:pointer"><input type="radio" name="t" checked> <b>端末あり</b><br><span class="hint">店頭で決済端末＋オンライン決済</span></label><label class="card" style="margin:0;cursor:pointer"><input type="radio" name="t"> <b>オンラインのみ</b><br><span class="hint">メールリンク・請求書・HTMLタグ・API</span></label></div></div>`}
  ${fld('法人／個人','select',{opts:['法人','個人事業主'],req:1})}${fld('会社名・屋号','text',{req:1})}${agent ? '' : fld('店舗名','text',{req:1}) + fld('業種','select',{opts:['飲食','小売','宿泊','美容','EC','サービス','その他'],req:1})}${fld('代表者名','text',{req:1})}${fld('メールアドレス','email',{req:1})}${fld('電話番号','tel',{req:1})}${fld(agent ? '住所' : '店舗住所','text',{req:1})}${agent ? '' : fld('ウェブサイト','url') + fld('月間の想定決済額','select',{opts:['〜10万円','10〜50万円','50〜100万円','100万円以上']}) + fld('端末の台数','number',{v:'1'})}${fld('本人確認書類','file',{req:1})}${fld(agent ? '登記事項証明書（法人）' : '開業届・登記事項証明書','file',{req:!agent})}
  ${MP.agree([agent ? 'agent' : 'merchant'])}<p class="hint" style="margin:0">同意した規約の版と日時を記録します。</p><button class="btn p w" style="height:46px" data-needs-agree disabled data-toast="申込を受け付けました。確認メールを送信しました（モック）">申し込む</button></div></div>`;
def('c-apply', 'consumer', '加盟店申込フォーム', C, () => applyForm(false), [[D,'紹介URL経由なら紹介者コードを自動入力、そうでなければ手入力できます。'],[D,'現行の加盟店申込フォーム（admin/public/register/merchant.php）の項目をベースに「端末あり／オンラインのみ」を追加。'],[Q,'加盟店規約の文面をご用意ください。']]);
def('c-apply-agent', 'consumer', '代理店申込フォーム', C, () => applyForm(true), [[D,'申込・注文の確定ボタンは、規約に同意のチェックを入れるまで押せません。'],[Q,'代理店規約は仮の文面です。正式な文面をご用意ください（弁護士確認）。']]);
}
