/* Core: helpers, sample data, building blocks, routing. Screens register themselves with MP.def(). */
window.MP = (() => {
  const h = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const yen = n => '¥' + Math.round(n).toLocaleString('ja-JP');
  const ap = n => '<span style="white-space:nowrap">≒ ' + yen(n) + '</span>';
  const COINS = ['BTC','ETH','SOL','XRP','JPYC'];
  const COIN_NAME = {BTC:'Bitcoin',ETH:'Ethereum',SOL:'Solana',XRP:'XRP',JPYC:'JPYC'};
  const CHAIN = {BTC:'Bitcoin',ETH:'Ethereum',SOL:'Solana',XRP:'XRP Ledger',JPYC:'Ethereum（ERC-20）'};
  const RATE = {BTC:14552300,ETH:512367,SOL:21470,XRP:342.1,JPYC:1};
  const DEC = {BTC:8,ETH:6,SOL:4,XRP:4,JPYC:2};
  const NEED = {BTC:[0,1,6],ETH:[0,1,12],SOL:[0,1,32],XRP:[1,1,1],JPYC:[0,1,12]};
  const MODES = ['スピード','ノーマル','セキュリティ'];
  const FEE = 0.01; // sample platform fee rate (not decided)
  const fq = (q, c) => Number(q).toLocaleString('en-US', {minimumFractionDigits: Math.min(DEC[c], 2), maximumFractionDigits: DEC[c]});
  const ico = (c, cls = 'coin-ico') => `<img class="${cls}" src="img/${c.toLowerCase()}.png" alt="${c}">`;
  const cq = (c, q, y, note = '決済時') => `<span class="cq">${ico(c)}<b>${fq(q, c)} ${c}</b><span class="y">${ap(y)}${note ? `（${h(note)}）` : ''}</span></span>`;
  let seed = 7; const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
  const pick = a => a[Math.floor(rnd() * a.length)];

  /* ---- sample data (fictional) ---- */
  const MERCHANTS = [
    ['M-0001','喫茶みなと','飲食','端末+オンライン','稼働中','A-001','ノーマル','加盟店'],
    ['M-0002','ラーメン北斗','飲食','端末','稼働中','A-001','スピード','加盟店'],
    ['M-0003','セレクトショップ灯','小売','端末+オンライン','稼働中','A-002','ノーマル','消費者'],
    ['M-0004','民泊しらかわ','宿泊','オンライン','稼働中','A-003','セキュリティ','加盟店'],
    ['M-0005','ネイルサロン凪','美容','端末','審査中','A-002','ノーマル','加盟店'],
    ['M-0006','オンライン古書いろは','EC','オンライン','稼働中','—','セキュリティ','消費者'],
    ['M-0007','焼肉くろべえ','飲食','端末','停止中','A-001','ノーマル','加盟店'],
    ['M-0008','ゲストハウス港','宿泊','端末+オンライン','審査中','A-004','ノーマル','加盟店'],
    ['M-0009','整体院ひだまり','サービス','端末','稼働中','A-003','スピード','加盟店'],
    ['M-0010','雑貨店そよかぜ','小売','端末','書類不備','A-004','ノーマル','加盟店'],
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
    const q = +(amt / RATE[coin] * (1 + (rnd() - .5) * .002)).toFixed(DEC[coin]);
    TX.push({id:'P' + (240100 + i), d:`2026-12-${String(6 - Math.floor(i / 8)).padStart(2,'0')} ${String(9 + (i * 7) % 12).padStart(2,'0')}:${String((i * 13) % 60).padStart(2,'0')}`,
      m:m[1], mc:m[0], ag:m[5], ch: m[3] === 'オンライン' ? pick(['メールリンク','HTMLタグ','API','請求書']) : pick(['端末','端末','端末','メールリンク']),
      coin, q, amt, mode:m[6], need, conf, st});
  }
  // monthly volumes per coin (sample)
  const VOL = {BTC:0.5213, ETH:7.9241, SOL:104.32, XRP:9811.4, JPYC:1289400};
  const CNT = {BTC:418, ETH:233, SOL:196, XRP:301, JPYC:136};

  const BADGE = {'稼働中':'ok','完了':'ok','承認済':'ok','入金済':'ok','発送済':'ok','有効':'ok','確定':'ok','支払済':'ok','到着確認済':'ok','返金済':'ok','対応中':'w','取消済':'',
    '審査中':'i','承認待ち':'i','書類確認':'i','契約・発行':'i','新規申込':'i','新規受注':'i','入金確認済':'i','出荷準備中':'i','申請中':'i','送信済':'i','在庫':'i',
    '未入金':'w','入金待ち':'w','出荷待ち':'w','出荷指示あり':'w','書類不備':'w','未処理':'w','未確定':'w','下書き':'w','繰越':'w',
    '督促中':'r','要確認':'r','不足入金':'r','停止中':'r','却下':'r','キャンセル':'r','期限切れ':''};
  const badge = s => `<span class="b ${BADGE[s] || ''}">${h(s)}</span>`;

  /* ---- building blocks ---- */
  let tblN = 0;
  function tbl(cols, rows, o = {}) {
    const id = 't' + (++tblN);
    const sel = (o.sel || []).map(([label, opts]) => `<select data-col aria-label="${h(label)}"><option value="">${h(label)}：すべて</option>${opts.map(v => `<option>${h(v)}</option>`).join('')}</select>`).join('');
    const f = o.nofilter ? '' : `<div class="filters" data-t="${id}"><input type="search" placeholder="${h(o.ph || 'キーワード検索（全項目）')}" aria-label="検索">${sel}${o.date ? '<input type="date" aria-label="開始日"><span>〜</span><input type="date" aria-label="終了日">' : ''}<span class="sp"></span><span class="hint" data-count></span><button class="btn s" data-csv>CSVダウンロード</button></div>`;
    const act = o.act ? (Array.isArray(o.act) ? () => o.act : o.act) : null;
    const allCols = act ? [...cols, '操作'] : cols;
    const head = allCols.map((c, i) => `<th class="${c.endsWith('#') ? 'n' : ''}${act && i === allCols.length - 1 ? ' n' : ''}">${h(c.replace(/#$/, ''))}</th>`).join('');
    const body = rows.map((r, ri) => `<tr${o.link ? ` class="click" data-go="${typeof o.link === 'function' ? o.link(ri) : o.link}"` : ''}>${r.map((v, i) => `<td class="${cols[i] && cols[i].endsWith('#') ? 'n' : ''}">${v}</td>`).join('')}${act ? `<td class="act">${act(ri).map(([l, r2, c]) => r2 ? `<button class="btn s ${c || ''}" data-go="${r2}">${h(l)}</button>` : `<button class="btn s ${c || ''}" data-toast="${h(l)}（モック）">${h(l)}</button>`).join(' ')}</td>` : ''}</tr>`).join('');
    return `${f}<div class="tw"><table id="${id}"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></div>`;
  }
  const nextT = () => 't' + (tblN + 1);
  const stat = (items, on = 0) => `<div class="stat" data-st="${nextT()}">${items.map(([l, n, q], i) => `<button class="${i === on ? 'on' : ''}" data-q="${h(q ?? l)}"><b>${n}</b><span>${h(l)}</span></button>`).join('')}</div>`;
  const kpis = a => `<div class="grid g4">${a.map(([l, v, d]) => `<div class="card kpi" style="margin:0"><div class="l">${h(l)}</div><div class="v">${v}</div><div class="d">${d || ''}</div></div>`).join('')}</div><div style="height:16px"></div>`;
  const card = (t, b, extra = '') => `<div class="card" ${extra}>${t ? `<h3>${t}</h3>` : ''}${b}</div>`;
  const fld = (l, type = 'text', o = {}) => `<div class="f"><label>${h(l)}${o.req ? ' <span class="req">*</span>' : ''}</label>${type === 'select' ? `<select ${o.ro ? 'disabled' : ''}>${(o.opts || []).map(v => `<option>${h(v)}</option>`).join('')}</select>` : type === 'textarea' ? `<textarea ${o.ro ? 'readonly' : ''}>${h(o.v || '')}</textarea>` : `<input type="${type}" value="${h(o.v || '')}" placeholder="${h(o.ph || '')}" ${o.ro ? 'readonly' : ''}>`}${o.hint ? `<div class="hint">${h(o.hint)}</div>` : ''}</div>`;
  const tabsP = list => `<div class="tabset"><div class="tabs" role="tablist">${list.map(([n, , c], i) => `<button role="tab" class="${i === 0 ? 'on' : ''}" data-pane="${i}">${h(n)}${c != null ? `<span class="cnt">${c}</span>` : ''}</button>`).join('')}</div>${list.map(([, b], i) => `<div class="pane ${i === 0 ? 'on' : ''}">${b}</div>`).join('')}</div>`;
  const steps = (names, cur) => `<div class="steps">${names.map((n, i) => `<div class="${i < cur ? 'done' : i === cur ? 'cur' : ''}">${i + 1}. ${h(n)}</div>`).join('')}</div>`;
  const bars = (vals, labels, hl = -1) => { const mx = Math.max(...vals); return `<div class="chart" role="img" aria-label="棒グラフ">${vals.map((v, i) => `<div class="${i === hl ? 'hl' : ''}" style="height:${(v / mx * 100).toFixed(1)}%" title="${h(labels[i])}"></div>`).join('')}</div><div class="axis">${labels.map(l => `<span>${h(l)}</span>`).join('')}</div>`; };
  const hbars = rows => { const mx = Math.max(...rows.map(r => r[1])); return rows.map(([l, v, t]) => `<div class="hbar"><span>${l}</span><div class="bar"><i style="width:${(v / mx * 100).toFixed(1)}%"></i></div><span style="text-align:right">${t}</span></div>`).join(''); };
  const tl = items => `<ul class="tl">${items.map(([t, s, todo]) => `<li class="${todo ? 'todo' : ''}"><time>${h(t)}</time>${s}</li>`).join('')}</ul>`;
  const sample = '<p class="hint">※ 店舗名・金額・数量はすべて画面確認用のサンプルです。円の金額は暗号資産からの換算額（概算）です。</p>';
  const progress = (c, n) => n === 0 ? '<span class="hint">検知で完了</span>' : `<div style="min-width:110px"><div class="bar"><i style="width:${Math.min(100, c / n * 100)}%"></i></div><span class="hint">${c} / ${n} 承認</span></div>`;
  const coinCards = (vol, cnt, title = '今月の受取数量（通貨別）') => {
    const total = COINS.reduce((s, c) => s + vol[c] * RATE[c], 0);
    return `<h2>${h(title)}</h2><div class="grid g5">${COINS.map(c => `<div class="ccard"><div class="hd">${ico(c, '')}<span><b>${c}</b>${COIN_NAME[c] !== c ? ` <small>${COIN_NAME[c]}</small>` : ''}</span></div><div class="q">${fq(vol[c], c)}</div><div class="c">${cnt[c].toLocaleString()} 件</div><div class="y">${ap(vol[c] * RATE[c])}<span class="hint rt">現在レート<br>1 ${c} ${ap(RATE[c])}</span></div></div>`).join('')}</div>
    <div class="total"><span>合計（現在レートでの円換算）</span><b>${ap(total)}</b><span class="hint">2026-12-06 12:00 時点の3ソース平均レート。暗号資産の価格変動により変わります。</span></div>`;
  };
  const txRow = (t, withM = true) => [t.d, h(t.id), ...(withM ? [h(t.m)] : []), h(t.ch), cq(t.coin, t.q, t.amt), t.mode, progress(t.conf, t.need), badge(t.st)];
  const TXCOLS = (withM = true) => ['日時','決済ID', ...(withM ? ['加盟店'] : []), 'チャネル','受取数量（円換算）','モード','承認状況','状態'];
  const TXSEL = [['通貨', COINS], ['状態', ['完了','承認待ち','要確認','不足入金','期限切れ']], ['チャネル', ['端末','メールリンク','HTMLタグ','API','請求書']]];
  const qrSvg = (cls = '') => { let s = '', sd = 99; const r = () => (sd = (sd * 16807) % 2147483647) / 2147483647; for (let y = 0; y < 29; y++) for (let x = 0; x < 29; x++) { const inF = (a, b) => x >= a && x < a + 7 && y >= b && y < b + 7; const f = inF(0, 0) || inF(22, 0) || inF(0, 22); let on; if (f) { const fx = x % 22 > 6 ? x - 22 : x % 22, fy = y % 22 > 6 ? y - 22 : y % 22; const ax = Math.max(Math.abs(fx - 3), Math.abs(fy - 3)); on = ax === 3 || ax <= 1; } else on = r() > .52 && !(x > 10 && x < 18 && y > 10 && y < 18); if (on) s += `<rect x="${x}" y="${y}" width="1.02" height="1.02"/>`; } return `<svg class="${cls}" viewBox="-2 -2 33 33" role="img" aria-label="支払い用QRコード（ダミー）"><rect x="-2" y="-2" width="33" height="33" fill="#fff"/><g fill="#2a2e35">${s}</g></svg>`; };
  const paper = (title, body, file) => `<div class="pdfwrap"><div class="pdfbar"><span>${h(file)}</span><span class="row"><button class="btn s" data-toast="PDFをダウンロード（モック）">ダウンロード</button><button class="btn s" data-toast="印刷（モック）">印刷</button></span></div><div class="paper">${title ? `<h2 class="ttl">${h(title)}</h2>` : ''}${body}</div></div>`;
  const loginBox = (sub, fields, go, extra = '') => `<div class="login"><img class="lg" src="img/logo.png" alt="みなペイ Crypto"><p class="sub">${h(sub)}</p><div class="form">${fields}<button class="btn p w" data-go="${go}">ログイン</button>${extra}<a class="hint" href="#${location.hash.slice(1)}" style="text-align:center">パスワードを忘れた方</a></div></div>`;


  const IP = {chart:'M3 20h18M6 20v-6M11 20V8M16 20v-9M21 20V4',dash:'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',map:'M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14',check:'M9 12l2 2 4-4M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',store:'M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6',userplus:'M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M16 11h6',list:'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',alert:'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',file:'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M8 13h8M8 17h5',bank:'M3 10h18M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18M12 3 3 8h18z',gift:'M20 12v9H4v-9M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z',users:'M17 20a5 5 0 0 0-10 0M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM21 20a4 4 0 0 0-3-3.9M3 20a4 4 0 0 1 3-3.9',badge:'M12 2l3 3h4v4l3 3-3 3v4h-4l-3 3-3-3H5v-4l-3-3 3-3V5h4zM9 12l2 2 4-4',yen:'M4 4h16v16H4zM8 8l4 5 4-5M12 13v5M9 14h6M9 17h6',cart:'M3 3h2l2.4 12h11l2-8H6M9 20h.01M18 20h.01',truck:'M3 6h11v10H3zM14 9h4l3 3v4h-7M7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',device:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',rate:'M3 17l6-6 4 4 8-8M15 7h6v6',sliders:'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',shield:'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM12 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM8 16a4 4 0 0 1 8 0',gear:'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',upload:'M12 15V3M7 8l5-5 5 5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4',link:'M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1',mail:'M3 5h18v14H3zM3 6l9 7 9-7',code:'M8 6l-6 6 6 6M16 6l6 6-6 6',key:'M15 7a4 4 0 1 0-3.9 4.9L3 20v1h3v-2h2v-2h2l1.1-1.1A4 4 0 0 0 15 7zM16 7h.01',wallet:'M3 7a2 2 0 0 1 2-2h13v4M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2zM16 14h.01',info:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v6M12 7h.01',login:'M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3',share:'M18 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM18 22a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM8.6 13.5l6.8 4M15.4 6.5l-6.8 4',box:'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',receipt:'M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2zM9 7h6M9 11h6M9 15h4',flow:'M4 6h6v6H4zM14 12h6v6h-6zM10 9h4v6',help:'M9 9a3 3 0 1 1 4 2.8c-.6.3-1 .9-1 1.6V14M12 18h.01M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',logout:'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',search:'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3',bell:'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0'};
  const svg = (k, cls = 'ic') => `<svg class="${cls}" viewBox="0 0 24 24" aria-hidden="true"><path d="${IP[k] || IP.info}"/></svg>`;
  const RI = {home:'flow','s-confirm':'check','s-fee':'yen','s-reward':'gift','s-app':'device','s-open':'help','a-login':'login','a-dash':'dash','a-map':'map','a-review':'check','a-merchants':'store','a-merchant-new':'userplus','a-tx':'list','a-alerts':'alert','a-settle':'yen','a-zengin':'bank','a-cashback':'gift','a-agents':'users','a-agent-review':'badge','a-agent-new':'userplus','a-agent-settle':'receipt','a-orders':'cart','a-ship':'truck','a-devices':'device','a-rates':'rate','a-master':'sliders','a-staff':'shield','a-system':'gear','a-update':'upload','m-login':'login','m-dash':'dash','m-tx':'list','m-link':'link','m-invoice':'file','m-tag':'code','m-api':'key','m-devices':'device','m-settle':'yen','m-cashback':'gift','m-wallets':'wallet','m-profile':'store','m-settings':'gear','g-login':'login','g-dash':'dash','g-urls':'share','g-merchants':'store','g-tx':'list','g-refer':'users','g-shop':'cart','g-orders':'receipt','g-stock':'box','g-rewards':'yen','g-profile':'info','c-apply':'store','c-apply-agent':'users','c-checkout':'wallet','c-modal':'code','c-invoice':'file','c-receipt':'receipt','t-flow':'flow','t-setup':'key','t-pay':'wallet','a-manual':'help','m-manual':'help','g-manual':'help','c-terms-merchant':'file','c-terms-agent':'file','c-terms-user':'file','a-refunds':'receipt','m-refunds':'receipt','a-revenue':'chart','a-security':'shield','m-security':'shield','g-security':'shield','t-cust':'device','t-done':'check','t-history':'list','t-settings':'gear','e-mail':'mail','x-overview':'info','x-auth':'key','x-errors':'alert','x-refunds':'receipt','x-links':'link','x-rates':'rate','x-payments':'code','x-webhooks':'share','x-sandbox':'sliders','x-terminal':'device'};
  const CNTS = {'a-review':9,'a-alerts':3,'a-settle':7,'a-orders':2,'a-ship':1,'a-agent-review':2,'m-tx':1,'m-settle':1,'g-stock':1,'g-orders':1};
  const WHO = {admin:['佐藤（サンプル）','スーパー管理者'],merchant:['喫茶みなと','M-0001 ／ 加盟店'],agent:['株式会社サンプルリンク','A-001 ／ L3 プレミアム']};

  /* ---- registry & menus ---- */
  const S = {};
  const def = (id, p, t, crumbs, r, n = [], after) => S[id] = {p, t, crumbs, r, n, after};
  const MENU = {
    spec: [['はじめに', [['画面一覧','home'],['決済判定と待ち時間','s-confirm'],['利用料と月次請求','s-fee'],['報酬・CBの計算','s-reward'],['端末アプリ現状分析','s-app'],['要確認事項','s-open']]]],
    admin: [['', [['ログイン','a-login'],['ダッシュボード','a-dash'],['Live MAP','a-map']]],
      ['加盟店', [['審査・変更申請','a-review'],['加盟店管理','a-merchants'],['加盟店の代理登録','a-merchant-new']]],
      ['取引', [['取引管理','a-tx'],['返金記録','a-refunds'],['承認アラート','a-alerts']]],
      ['精算', [['収益管理','a-revenue'],['利用料の月次請求','a-settle'],['入金消込','a-zengin'],['キャッシュバック','a-cashback']]],
      ['代理店', [['代理店管理','a-agents'],['代理店審査','a-agent-review'],['代理店の代理登録','a-agent-new'],['代理店精算','a-agent-settle']]],
      ['端末', [['端末の受注管理','a-orders'],['出荷指示','a-ship'],['端末管理','a-devices']]],
      ['システム', [['為替レート管理','a-rates'],['料率・ランクマスタ','a-master'],['担当者管理','a-staff'],['セキュリティ','a-security'],['システム管理','a-system'],['アップデート','a-update']]],
      ['サポート', [['マニュアル','a-manual'],['規約（公開ページ）','c-terms-merchant']]]],
    merchant: [['', [['ログイン','m-login'],['ダッシュボード','m-dash']]],
      ['決済', [['取引管理','m-tx'],['返金管理','m-refunds'],['メールリンク決済','m-link'],['請求書決済','m-invoice'],['HTMLタグ決済','m-tag'],['API・開発者','m-api']]],
      ['管理', [['端末管理','m-devices'],['利用料・請求書','m-settle'],['キャッシュバック','m-cashback'],['ウォレット管理','m-wallets'],['加盟店情報','m-profile'],['設定','m-settings'],['セキュリティ','m-security']]],
      ['サポート', [['マニュアル','m-manual'],['加盟店規約','c-terms-merchant']]]],
    agent: [['', [['ログイン','g-login'],['ダッシュボード','g-dash']]],
      ['営業', [['紹介URL','g-urls'],['紹介加盟店','g-merchants'],['取引・継続報酬','g-tx'],['代理店紹介','g-refer']]],
      ['端末', [['端末購入（仕入れ）','g-shop'],['注文・請求管理','g-orders'],['保有・出荷管理','g-stock']]],
      ['精算', [['報酬管理','g-rewards'],['代理店情報','g-profile'],['セキュリティ','g-security']]],
      ['サポート', [['マニュアル','g-manual'],['代理店規約','c-terms-agent']]]],
    consumer: [['公開ページ（申込）', [['加盟店申込フォーム','c-apply'],['代理店申込フォーム','c-apply-agent']]],
      ['消費者決済', [['決済ページ','c-checkout'],['モーダル決済','c-modal'],['請求書ページ','c-invoice'],['領収書','c-receipt']]],
      ['規約', [['加盟店規約','c-terms-merchant'],['代理店規約','c-terms-agent'],['お客様向け規約','c-terms-user']]]],
    terminal: [['決済端末アプリ', [['画面の流れ（一覧）','t-flow'],['ログイン・初期設定','t-setup'],['決済（金額→QR）','t-pay'],['お客様側画面','t-cust'],['受付・完了・印刷','t-done'],['取引履歴','t-history'],['設定・サポート','t-settings']]]],
    mail: [['システムメール', [['メール一覧','e-mail']]]],
    api: [['はじめに', [['API 概要','x-overview'],['認証・共通仕様','x-auth'],['エラー','x-errors']]],['リソース', [['決済 Payment','x-payments'],['返金記録 Refund','x-refunds'],['決済リンク・請求書','x-links'],['レート・イベント','x-rates']]],['通知・テスト', [['Webhook','x-webhooks'],['テストモード','x-sandbox']]],['内部', [['端末API','x-terminal']]]],
  };
  const PORTALS = [['spec','仕様メモ','home'],['admin','Admin管理画面','a-dash'],['merchant','加盟店管理画面','m-dash'],['agent','代理店管理画面','g-dash'],['consumer','消費者決済・申込','c-checkout'],['terminal','決済端末アプリ','t-flow'],['mail','システムメール','e-mail'],['api','API','x-overview']];
  const handlers = {};
  const on = (name, fn) => handlers[name] = fn;


  const VERB = /(承認|却下|停止|削除|確定|取消|取り消|キャンセル|送信|発行|登録|保存|反映|戻す|適用|再送|無効|ログアウト|紐付け|割当|計算|作成|延長|発送|出荷登録|申請する|申し込む|対応済|実行|消込)/;
  const SKIP = /(^＋|コピー|表示|PDF|ダウンロード|印刷|QR|へ$|見る|詳細|明細|戻って|確認へ|CSV|テスト)/;
  const DANGER = /(却下|停止|削除|取消|取り消|キャンセル|無効|ログアウト|戻す)/;
  const needConfirm = el => { const txt = el.textContent.trim(); return VERB.test(txt) && !SKIP.test(txt); };
  function confirmBox(label, fn) {
    const danger = DANGER.test(label), reason = /(却下|停止|手動)/.test(label);
    confirmBox.fn = fn;
    document.getElementById('cfm').innerHTML = `<div class="modal-bg"><div class="dlg" role="alertdialog" aria-modal="true" aria-labelledby="cfmT"><div class="dlg-ic ${danger ? 'r' : ''}">${svg(danger ? 'alert' : 'check')}</div><h3 id="cfmT">${danger ? 'この操作を実行しますか？' : '内容を確認してください'}</h3><p>「${h(label)}」を実行します。${danger ? '取り消せない場合があります。' : ''}</p>${reason ? '<div class="f" style="text-align:left"><label>理由（必須・操作ログと通知メールに記録）</label><textarea></textarea></div>' : ''}<div class="row" style="justify-content:flex-end;margin-top:16px"><button class="btn" data-cf="no">キャンセル</button><button class="btn ${danger ? 'o' : 'p'}" data-cf="ok" style="${danger ? 'background:var(--red);color:#fff' : ''}">${danger ? '実行する' : 'OK'}</button></div></div></div>`;
    setTimeout(() => document.querySelector('[data-cf="ok"]')?.focus(), 0);
  }

  /* ---- render ---- */
  const toast = t => { const el = document.getElementById('toast'); el.textContent = t; el.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => el.classList.remove('on'), 2400); };
  function render() {
    const app = document.getElementById('app');
    const id = S[location.hash.slice(1)] ? location.hash.slice(1) : 'home';
    const s = S[id]; tblN = 0; seed = 7;
    document.title = s.t + '｜みなペイ Crypto 画面モック';
    document.querySelectorAll('.portals a').forEach(a => a.classList.toggle('on', a.dataset.p === s.p));
    const crumbs = [...s.crumbs]; if (!crumbs.length || crumbs[crumbs.length - 1][1] !== id) crumbs.push([s.t, id]);
    const inMenu = r => r === id || crumbs.some(c => c[1] === r && c[1] !== crumbs[0][1]);
    const pl = PORTALS.find(p => p[0] === s.p)[1];
    const who = WHO[s.p] ? `<div class="who"><span class="av">${h(WHO[s.p][0].slice(0, 1))}</span><div><b>${h(WHO[s.p][0])}</b><span>${h(WHO[s.p][1])}</span></div></div>` : '';
    const menu = `<div class="sidehead"><span class="hint">${h(pl)}</span>${who}</div>` + MENU[s.p].map(([sec, items]) => `<div class="grp">${sec ? `<h4>${h(sec)}</h4>` : ''}${items.map(([l, r]) => `<a href="#${r}" title="${h(l)}" class="${inMenu(r) ? 'on' : ''}">${svg(RI[r])}<span>${h(l)}</span>${CNTS[r] ? `<em>${CNTS[r]}</em>` : ''}</a>`).join('')}</div>`).join('') + (WHO[s.p] ? `<div class="sidefoot"><button class="btn w" data-toast="ログアウト（モック）">${svg('logout')}ログアウト</button></div>` : '');
    const parent = crumbs.length > 1 ? crumbs[crumbs.length - 2][1] : 'home';
    const crumbHtml = crumbs.map(([l, r], i) => i === crumbs.length - 1 ? `<span aria-current="page">${h(l)}</span>` : `<a href="#${r}">${h(l)}</a>`).join(' › ');
    const notes = s.n.length ? `<ol>${s.n.map(([k, t]) => `<li><span class="tag ${k === '決定' ? 'd' : ''}">${k}</span>${h(t)}</li>`).join('')}</ol>` : '<p class="hint">この画面の論点はありません。</p>';
    app.innerHTML = `<nav class="side" aria-label="メニュー">${menu}</nav><main><div class="crumb"><button class="back" data-go="${parent}" aria-label="一つ上の画面に戻る">‹ 戻る</button>${crumbHtml}</div><h1>${h(s.t)}</h1>${s.r()}</main><aside class="notes" aria-label="この画面の論点"><h3>この画面の論点</h3>${notes}<p class="hint" style="margin-top:16px"><a href="#s-open">要確認の一覧へ</a></p></aside>`;
    bindFilters(app);
    fitNums(app);
    if (s.after) s.after();
    window.scrollTo(0, 0);
  }
  // Shrink big numbers just enough to fit their card (keeps one line, never clips).
  function fitNums(root = document) {
    root.querySelectorAll('.kpi .v,.ccard .q,.total b').forEach(el => {
      el.style.fontSize = '';
      let fs = parseFloat(getComputedStyle(el).fontSize);
      while (el.scrollWidth > el.clientWidth + 1 && fs > 12) { fs -= 1; el.style.fontSize = fs + 'px'; }
    });
  }
  function bindFilters(root) {
    root.querySelectorAll('.filters[data-t]').forEach(f => {
      const t = document.getElementById(f.dataset.t), cnt = f.querySelector('[data-count]');
      const run = () => { const q = f.querySelector('input[type=search]').value.trim().toLowerCase(); const sels = [...f.querySelectorAll('select[data-col]')].map(x => x.value);
        let n = 0; t.querySelectorAll('tbody tr').forEach(tr => { const txt = tr.textContent.toLowerCase(); const ok = (!q || txt.includes(q)) && sels.every(v => !v || tr.textContent.includes(v)); tr.style.display = ok ? '' : 'none'; if (ok) n++; }); cnt.textContent = n + '件'; };
      f.addEventListener('input', run); run();
    });
  }
  function start() {
    document.getElementById('portals').innerHTML = PORTALS.map(([k, l, r]) => `<a href="#${r}" data-p="${k}">${h(l)}</a>`).join('');
    document.addEventListener('click', e => {
      const t = e.target;
      const cb0 = t.closest('[data-cf]'); if (cb0) { const fn = confirmBox.fn; document.getElementById('cfm').innerHTML = ''; if (cb0.dataset.cf === 'ok' && fn) fn(); return; }
      const pane = t.closest('[data-pane]'); if (pane) { const set = pane.closest('.tabset'); set.querySelectorAll(':scope>.tabs button').forEach(b => b.classList.toggle('on', b === pane)); set.querySelectorAll(':scope>.pane').forEach((p, i) => p.classList.toggle('on', i === +pane.dataset.pane)); return; }
      const st = t.closest('.stat button'); if (st) { const box = st.parentElement; box.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === st)); const f = document.querySelector(`.filters[data-t="${box.dataset.st}"] input[type=search]`); if (f) { f.value = st.dataset.q === 'すべて' ? '' : st.dataset.q; f.dispatchEvent(new Event('input', {bubbles: true})); } return; }
      const hd = t.closest('[data-h]'); if (hd && handlers[hd.dataset.h]) { handlers[hd.dataset.h](hd, e); return; }
      const go = t.closest('[data-go]');
      if (go) { const inner = t.closest('button,a,input,select,label'); if (!inner || inner === go || go.tagName === 'BUTTON') { if (go.tagName === 'BUTTON' && needConfirm(go)) confirmBox(go.textContent.trim(), () => { location.hash = go.dataset.go; toast('完了しました（モック）'); }); else location.hash = go.dataset.go; return; } }
      const lk = t.closest('a.btn.p[href^="#"]'); if (lk && needConfirm(lk)) { e.preventDefault(); confirmBox(lk.textContent.trim(), () => { location.hash = lk.getAttribute('href').slice(1); toast('完了しました（モック）'); }); return; }

      if (t.closest('[data-csv]')) toast('CSVダウンロード（モック）：実装時は絞り込み結果を Excel で開ける形式（UTF-8 BOM付き）で出力します');
      if (t.closest('[data-copy]')) toast('コピーしました（モック）');
      const ts = t.closest('[data-toast]'); if (ts) { if (needConfirm(ts)) confirmBox(ts.textContent.trim(), () => toast(ts.dataset.toast.replace('（モック）', '') + '（モック）')); else toast(ts.dataset.toast); }
    });
    document.addEventListener('submit', e => e.preventDefault());
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.getElementById('cfm').innerHTML) document.getElementById('cfm').innerHTML = ''; });
    window.addEventListener('hashchange', render);
    let rt; window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => fitNums(), 120); });
    render();
  }
  const TAX = 0.1, FEEI = FEE * (1 + TAX); // fee rate is tax-exclusive; screens show tax-inclusive amounts
  return {TAX, FEEI, svg, confirmBox, h, yen, ap, COINS, COIN_NAME, CHAIN, RATE, DEC, NEED, MODES, FEE, fq, ico, cq, rnd, pick, MERCHANTS, AGENTS, TX, VOL, CNT, badge, tbl, stat, kpis, card, fld, tabsP, steps, bars, hbars, tl, sample, progress, coinCards, txRow, TXCOLS, TXSEL, qrSvg, paper, loginBox, S, def, on, toast, render, start, bindFilters};
})();
