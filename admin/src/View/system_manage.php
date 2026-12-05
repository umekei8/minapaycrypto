<?php
/**
 * System Management View
 * - ZIP deploy with real-time file list progress
 * - DB migration: shows only pending migrations as buttons; hides button when none pending
 */
$csrf = Auth::csrfToken();
?>
<style>
/* ── Layout ───────────────────────────────────────────────────── */
.sm-grid{display:grid;grid-template-columns:1fr 1fr;gap:24px;align-items:start}
@media(max-width:900px){.sm-grid{grid-template-columns:1fr}}
.sm-card{background:#fff;border:1px solid #e3e8ef;border-radius:12px;overflow:hidden}
.sm-card-header{padding:16px 20px;border-bottom:1px solid #e3e8ef;display:flex;align-items:center;gap:10px}
.sm-card-header h3{margin:0;font-size:15px;font-weight:600;color:#1a1a2e}
.sm-card-body{padding:20px}

/* ── Status bar ───────────────────────────────────────────────── */
.status-bar{display:flex;gap:16px;flex-wrap:wrap;margin-bottom:24px}
.status-pill{display:flex;align-items:center;gap:6px;background:#fff;border:1px solid #e3e8ef;border-radius:8px;padding:8px 14px;font-size:13px;color:#374151}
.status-pill .dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
.dot-green{background:#10b981}
.dot-red{background:#ef4444}
.dot-gray{background:#9ca3af}

/* ── Upload zone ──────────────────────────────────────────────── */
.drop-zone{border:2px dashed #c7d2fe;border-radius:10px;padding:36px 20px;text-align:center;cursor:pointer;transition:all .2s;background:#f8f9ff;position:relative}
.drop-zone:hover,.drop-zone.drag-over{border-color:#6366f1;background:#eef2ff}
.drop-zone input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.drop-zone-icon{font-size:36px;margin-bottom:8px}
.drop-zone-label{font-size:14px;color:#6b7280;margin:0}
.drop-zone-label strong{color:#4f46e5}
.selected-file{margin-top:12px;padding:10px 14px;background:#eef2ff;border-radius:8px;font-size:13px;color:#3730a3;display:none;align-items:center;gap:8px}
.selected-file.show{display:flex}

/* ── Progress panel ───────────────────────────────────────────── */
.progress-panel{margin-top:16px;display:none}
.progress-panel.show{display:block}
.progress-steps{list-style:none;margin:0;padding:0;font-size:13px}
.progress-steps li{padding:5px 0 5px 24px;position:relative;color:#374151;border-left:2px solid #e3e8ef;margin-left:7px}
.progress-steps li::before{content:'';position:absolute;left:-5px;top:9px;width:8px;height:8px;border-radius:50%;background:#9ca3af}
.progress-steps li.step-done::before{background:#10b981}
.progress-steps li.step-active::before{background:#6366f1;animation:smPulse 1s infinite}
.progress-steps li.step-error::before{background:#ef4444}
@keyframes smPulse{0%,100%{opacity:1}50%{opacity:.4}}
.progress-bar-wrap{height:6px;background:#e5e7eb;border-radius:3px;margin:12px 0;overflow:hidden}
.progress-bar-fill{height:100%;background:linear-gradient(90deg,#6366f1,#8b5cf6);border-radius:3px;transition:width .4s ease}
.file-list-scroll{max-height:200px;overflow-y:auto;margin-top:10px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:8px 10px;display:none}
.file-list-scroll p{margin:2px 0;font-size:12px;color:#6b7280;font-family:monospace}

/* ── Buttons ──────────────────────────────────────────────────── */
.btn-deploy{width:100%;padding:12px;background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;transition:.2s;margin-top:14px}
.btn-deploy:hover{opacity:.9}
.btn-deploy:disabled{opacity:.5;cursor:not-allowed}

/* ── Result box ───────────────────────────────────────────────── */
.result-box{margin-top:14px;padding:12px 14px;border-radius:8px;font-size:13px;display:none}
.result-box.show{display:block}
.result-box.success{background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46}
.result-box.error{background:#fef2f2;border:1px solid #fca5a5;color:#991b1b}

/* ── Migration section ────────────────────────────────────────── */
.mig-loading{color:#9ca3af;font-size:13px;padding:20px 0;text-align:center}
.mig-none{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px 16px;font-size:13px;color:#166534;display:flex;align-items:center;gap:8px}
.mig-item{background:#fefce8;border:1px solid #fde68a;border-radius:8px;padding:14px 16px;margin-bottom:10px}
.mig-item-header{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.mig-item-name{font-size:13px;font-weight:600;color:#78350f}
.mig-item-file{font-size:11px;color:#92400e;font-family:monospace;margin-top:2px}
.btn-mig-run{padding:7px 16px;background:#f59e0b;color:#fff;border:none;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;transition:.2s;white-space:nowrap;flex-shrink:0}
.btn-mig-run:hover{background:#d97706}
.btn-mig-run:disabled{opacity:.5;cursor:not-allowed}
.mig-log{margin-top:10px;background:#1e1b4b;border-radius:6px;padding:10px;max-height:160px;overflow-y:auto;display:none}
.mig-log.show{display:block}
.mig-log p{margin:1px 0;font-size:11px;color:#a5b4fc;font-family:monospace}

/* ── History ──────────────────────────────────────────────────── */
.history-list{list-style:none;margin:0;padding:0}
.history-list li{padding:8px 0;border-bottom:1px solid #f3f4f6;font-size:12px;color:#6b7280;font-family:monospace;word-break:break-all}
.history-list li:last-child{border-bottom:none}
.history-empty{font-size:12px;color:#9ca3af;text-align:center;padding:12px}

/* ── System info ──────────────────────────────────────────────── */
.info-row{display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #f3f4f6;font-size:13px}
.info-row:last-child{border-bottom:none}
.info-label{color:#6b7280}
.info-value{font-weight:500;color:#1f2937}
.badge-ok{background:#dcfce7;color:#166534;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600}
.badge-err{background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600}
</style>

<!-- Page Header -->
<div style="margin-bottom:24px">
  <h2 style="margin:0 0 4px;font-size:20px;font-weight:700;color:#1a1a2e">システム管理</h2>
  <p style="margin:0;font-size:13px;color:#6b7280">ZIPデプロイとDBマイグレーションを管理します</p>
</div>

<!-- Status Bar -->
<div class="status-bar">
  <div class="status-pill"><span class="dot dot-gray" id="dotDb"></span><span id="lblDb">DB確認中…</span></div>
  <div class="status-pill"><span class="dot dot-gray" id="dotTbl"></span><span id="lblTbl">テーブル確認中…</span></div>
  <div class="status-pill">🕐 <span id="lblTime">—</span></div>
  <div class="status-pill">📦 <span id="lblVer">v—</span></div>
</div>

<!-- Main Grid -->
<div class="sm-grid">

  <!-- LEFT: ZIP Deploy -->
  <div class="sm-card">
    <div class="sm-card-header">
      <span style="font-size:20px">📦</span>
      <div>
        <h3>ZIPデプロイ</h3>
        <p style="margin:0;font-size:11px;color:#6b7280">ZIPファイルをアップロードしてサーバーに展開</p>
      </div>
    </div>
    <div class="sm-card-body">

      <div class="drop-zone" id="dropZone">
        <input type="file" id="zipInput" accept=".zip">
        <div class="drop-zone-icon">🗂️</div>
        <p class="drop-zone-label">ここにZIPをドロップ、または<br><strong>クリックしてファイルを選択</strong></p>
      </div>

      <div class="selected-file" id="selectedFile">
        <span>📄</span>
        <span id="selectedFileName"></span>
        <span id="selectedFileSize" style="color:#6b7280;margin-left:auto"></span>
      </div>

      <div class="progress-panel" id="progressPanel">
        <div class="progress-bar-wrap"><div class="progress-bar-fill" id="progressBar" style="width:0%"></div></div>
        <ul class="progress-steps">
          <li id="step1">ファイル検証中</li>
          <li id="step2">サーバーへアップロード中</li>
          <li id="step3">ZIP展開中</li>
          <li id="step4">展開ファイル確認</li>
        </ul>
        <div class="file-list-scroll" id="fileListScroll"></div>
      </div>

      <button class="btn-deploy" id="btnDeploy" disabled>📤 デプロイ実行</button>
      <div class="result-box" id="deployResult"></div>

      <div style="margin-top:18px">
        <p style="font-size:12px;color:#9ca3af;margin:0 0 6px;font-weight:600;text-transform:uppercase;letter-spacing:.05em">デプロイ履歴</p>
        <ul class="history-list" id="deployHistory"><li class="history-empty">読み込み中…</li></ul>
      </div>
    </div>
  </div>

  <!-- RIGHT col -->
  <div>

    <!-- DB Migration -->
    <div class="sm-card" style="margin-bottom:20px">
      <div class="sm-card-header">
        <span style="font-size:20px">🗄️</span>
        <div>
          <h3>DBマイグレーション</h3>
          <p style="margin:0;font-size:11px;color:#6b7280">未適用のマイグレーションのみ表示します</p>
        </div>
      </div>
      <div class="sm-card-body">
        <div id="migrationArea"><div class="mig-loading">⟳ 読み込み中…</div></div>
        <div style="margin-top:16px">
          <p style="font-size:12px;color:#9ca3af;margin:0 0 6px;font-weight:600;text-transform:uppercase;letter-spacing:.05em">適用済み履歴</p>
          <ul class="history-list" id="migHistory"><li class="history-empty">読み込み中…</li></ul>
        </div>
      </div>
    </div>

    <!-- System Info -->
    <div class="sm-card">
      <div class="sm-card-header">
        <span style="font-size:20px">⚙️</span>
        <h3>システム情報</h3>
      </div>
      <div class="sm-card-body">
        <div class="info-row"><span class="info-label">PHPバージョン</span><span class="info-value" id="infoPhp">—</span></div>
        <div class="info-row"><span class="info-label">アプリバージョン</span><span class="info-value" id="infoVer">—</span></div>
        <div class="info-row"><span class="info-label">サーバー時刻</span><span class="info-value" id="infoTime">—</span></div>
        <div class="info-row"><span class="info-label">DB接続</span><span id="infoDb">—</span></div>
        <div class="info-row"><span class="info-label">テーブル数</span><span class="info-value" id="infoTbl">—</span></div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
'use strict';
const CSRF = <?= json_encode($csrf) ?>;

function q(id){ return document.getElementById(id); }
function fmt(b){ return b<1024?b+'B':b<1048576?(b/1024).toFixed(1)+'KB':(b/1048576).toFixed(1)+'MB'; }
function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

/* ── Load system status ─────────────────────────── */
function loadStatus(){
  fetch('index.php?page=system-status')
    .then(r=>r.json()).then(d=>{
      q('dotDb').className='dot '+(d.db?.ok?'dot-green':'dot-red');
      q('lblDb').textContent=d.db?.ok?'DB接続OK':'DB接続エラー';
      const ok=d.tables_ok===d.tables_total;
      q('dotTbl').className='dot '+(ok?'dot-green':'dot-red');
      q('lblTbl').textContent='テーブル '+d.tables_ok+'/'+d.tables_total;
      q('lblTime').textContent=d.server_time||'—';
      q('lblVer').textContent='v'+(d.app_version||'—');
      q('infoPhp').textContent=d.php_version||'—';
      q('infoVer').textContent='v'+(d.app_version||'—');
      q('infoTime').textContent=d.server_time||'—';
      q('infoDb').innerHTML=d.db?.ok?'<span class="badge-ok">OK</span>':'<span class="badge-err">ERROR</span>';
      q('infoTbl').textContent=d.tables_ok+' / '+d.tables_total;

      const dh=q('deployHistory');
      dh.innerHTML=d.deploy_history&&d.deploy_history.length
        ?d.deploy_history.map(l=>'<li>'+esc(l)+'</li>').join('')
        :'<li class="history-empty">履歴なし</li>';

      const mh=q('migHistory');
      mh.innerHTML=d.migration_history&&d.migration_history.length
        ?d.migration_history.map(l=>'<li>'+esc(l)+'</li>').join('')
        :'<li class="history-empty">履歴なし</li>';
    }).catch(()=>{
      q('dotDb').className='dot dot-red';
      q('lblDb').textContent='ステータス取得失敗';
    });
}

/* ── Load pending migrations ────────────────────── */
function loadMigrations(){
  q('migrationArea').innerHTML='<div class="mig-loading">⟳ 読み込み中…</div>';
  fetch('index.php?page=migration-status')
    .then(r=>r.json()).then(d=>{
      const area=q('migrationArea');
      if(!d.pending||!d.pending.length){
        area.innerHTML='<div class="mig-none">✅ 全てのマイグレーションが適用済みです。更新はありません。</div>';
        return;
      }
      area.innerHTML=d.pending.map(m=>
        '<div class="mig-item" id="mig-'+esc(m.key)+'">'
         +'<div class="mig-item-header">'
           +'<div>'
             +'<div class="mig-item-name">📋 '+esc(m.key)+'</div>'
             +'<div class="mig-item-file">'+esc(m.filename)+'</div>'
           +'</div>'
           +'<button class="btn-mig-run" onclick="runMig(\''+esc(m.key)+'\',this)">▶ 適用する</button>'
         +'</div>'
         +'<div class="mig-log" id="log-'+esc(m.key)+'"></div>'
        +'</div>'
      ).join('');
    }).catch(()=>{
      q('migrationArea').innerHTML='<div class="result-box error show">マイグレーション情報の取得に失敗しました。</div>';
    });
}

/* ── Run migration ──────────────────────────────── */
window.runMig=function(key,btn){
  btn.disabled=true;btn.textContent='⟳ 実行中…';
  const logEl=q('log-'+key);
  logEl.innerHTML='<p>実行中…</p>';logEl.classList.add('show');
  const fd=new FormData();fd.append('_csrf',CSRF);fd.append('key',key);
  fetch('index.php?page=migration-run-file',{method:'POST',body:fd})
    .then(r=>r.json()).then(d=>{
      if(d.success){
        btn.textContent='✅ 適用済み';btn.style.background='#10b981';
        logEl.innerHTML=(d.log||[]).map(l=>'<p>'+esc(l)+'</p>').join('');
        setTimeout(()=>{loadMigrations();loadStatus();},1200);
      } else {
        btn.disabled=false;btn.textContent='▶ 再試行';
        logEl.innerHTML='<p style="color:#f87171">❌ '+esc(d.message)+'</p>'+(d.log||[]).map(l=>'<p>'+esc(l)+'</p>').join('');
      }
    }).catch(()=>{
      btn.disabled=false;btn.textContent='▶ 再試行';
      logEl.innerHTML='<p style="color:#f87171">❌ 通信エラー</p>';
    });
};

/* ── ZIP Deploy ─────────────────────────────────── */
const dropZone=q('dropZone');
const zipInput=q('zipInput');
const btnDeploy=q('btnDeploy');
let _file=null;

function setStep(id,state){ const e=q(id);if(e)e.className='step-'+state; }
function setProg(p){ q('progressBar').style.width=p+'%'; }

function pickFile(f){
  if(!f)return;
  if(!f.name.toLowerCase().endsWith('.zip')){showResult(false,'ZIPファイルを選択してください。');return;}
  _file=f;
  q('selectedFileName').textContent=f.name;
  q('selectedFileSize').textContent=fmt(f.size);
  q('selectedFile').classList.add('show');
  btnDeploy.disabled=false;
  q('progressPanel').classList.remove('show');
  q('deployResult').classList.remove('show','success','error');
  ['step1','step2','step3','step4'].forEach(s=>{const e=q(s);if(e)e.className='';});
  setProg(0);
  q('fileListScroll').style.display='none';q('fileListScroll').innerHTML='';
}

zipInput.addEventListener('change',e=>pickFile(e.target.files[0]));
dropZone.addEventListener('dragover',e=>{e.preventDefault();dropZone.classList.add('drag-over');});
dropZone.addEventListener('dragleave',()=>dropZone.classList.remove('drag-over'));
dropZone.addEventListener('drop',e=>{e.preventDefault();dropZone.classList.remove('drag-over');pickFile(e.dataTransfer.files[0]);});

function showResult(ok,msg){
  const el=q('deployResult');
  el.className='result-box show '+(ok?'success':'error');
  el.textContent=msg;
}

btnDeploy.addEventListener('click',()=>{
  if(!_file)return;
  btnDeploy.disabled=true;btnDeploy.textContent='⟳ 処理中…';
  q('progressPanel').classList.add('show');
  q('deployResult').classList.remove('show','success','error');

  setStep('step1','active');setProg(10);

  setTimeout(()=>{
    setStep('step1','done');setStep('step2','active');setProg(30);

    const fd=new FormData();fd.append('_csrf',CSRF);fd.append('zipfile',_file,_file.name);
    const xhr=new XMLHttpRequest();

    xhr.upload.onprogress=e=>{
      if(e.lengthComputable)setProg(30+Math.round((e.loaded/e.total)*30));
    };

    xhr.onload=()=>{
      let d;
      try{d=JSON.parse(xhr.responseText);}catch(e){
        setStep('step2','error');showResult(false,'サーバーからの応答が不正です。');
        btnDeploy.disabled=false;btnDeploy.textContent='📤 デプロイ実行';return;
      }
      setStep('step2','done');setStep('step3','active');setProg(70);

      setTimeout(()=>{
        if(d.success){
          setStep('step3','done');setStep('step4','active');setProg(90);
          const sc=q('fileListScroll');sc.style.display='block';
          sc.innerHTML=(d.files||[]).map(f=>'<p>📄 '+esc(f)+'</p>').join('');
          if(d.files_total>(d.files||[]).length)
            sc.innerHTML+='<p style="color:#9ca3af">… 他 '+(d.files_total-(d.files||[]).length)+' ファイル</p>';
          setTimeout(()=>{
            setStep('step4','done');setProg(100);
            showResult(true,'✅ '+d.message);
            btnDeploy.textContent='📤 デプロイ実行';btnDeploy.disabled=false;
            _file=null;q('selectedFile').classList.remove('show');
            loadStatus();
          },500);
        } else {
          setStep('step3','error');setProg(0);
          showResult(false,'❌ '+d.message);
          btnDeploy.disabled=false;btnDeploy.textContent='📤 デプロイ実行';
        }
      },400);
    };

    xhr.onerror=()=>{setStep('step2','error');showResult(false,'通信エラーが発生しました。');btnDeploy.disabled=false;btnDeploy.textContent='📤 デプロイ実行';};
    xhr.open('POST','index.php?page=deploy-zip');
    xhr.send(fd);
  },300);
});

/* ── Init ───────────────────────────────────────── */
loadStatus();
loadMigrations();
})();
</script>
