/*
 * In-app confirmation dialog (no browser confirm()). A form with
 *   data-confirm="label"   asks before submitting
 *   data-danger            uses the red "danger" style
 *   data-reason            also asks for a reason, sent as the "reason" field
 */
(() => {
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const icon = d => `<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
  const ALERT = 'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z';
  const CHECK = 'M9 12l2 2 4-4M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z';
  let host;

  function close() { host.innerHTML = ''; }

  function open(form) {
    const danger = form.hasAttribute('data-danger'), reason = form.hasAttribute('data-reason');
    host.innerHTML = `<div class="modal-bg"><div class="dlg" role="alertdialog" aria-modal="true" aria-labelledby="cfmT">
      <div class="dlg-ic ${danger ? 'r' : ''}">${icon(danger ? ALERT : CHECK)}</div>
      <h3 id="cfmT">${danger ? 'この操作を実行しますか？' : '内容を確認してください'}</h3>
      <p>「${esc(form.dataset.confirm)}」を実行します。</p>
      ${reason ? '<div class="f" style="text-align:left;margin-top:12px"><label for="cfmR">理由（必須・操作ログに記録）</label><textarea id="cfmR" maxlength="255"></textarea></div>' : ''}
      <div class="row" style="justify-content:flex-end;margin-top:16px"><button type="button" class="btn" data-cf="no">キャンセル</button>
      <button type="button" class="btn ${danger ? 'o' : 'p'}" data-cf="ok" ${danger ? 'style="background:var(--red);color:#fff"' : ''}>${danger ? '実行する' : 'OK'}</button></div></div></div>`;
    const ok = host.querySelector('[data-cf=ok]'), ta = host.querySelector('textarea');
    if (ta) { ok.disabled = true; ta.addEventListener('input', () => { ok.disabled = !ta.value.trim(); }); ta.focus(); } else ok.focus();
    host.querySelector('[data-cf=no]').onclick = close;
    ok.onclick = () => {
      if (ta) {
        let f = form.querySelector('input[name=reason]');
        if (!f) { f = document.createElement('input'); f.type = 'hidden'; f.name = 'reason'; form.appendChild(f); }
        f.value = ta.value.trim();
      }
      form.dataset.confirmed = '1';
      close();
      form.requestSubmit();
    };
  }

  document.addEventListener('DOMContentLoaded', () => {
    host = document.createElement('div'); host.id = 'cfm'; document.body.appendChild(host);
    document.addEventListener('submit', e => {
      const form = e.target;
      if (!form.matches('form[data-confirm]') || form.dataset.confirmed) return;
      e.preventDefault();
      open(form);
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && host.innerHTML) close(); });
  });
})();

/*
 * Show a block only for some values of a select:
 *   <div data-show-when="method:crypto_same,crypto_other"> … </div>
 * Hidden blocks keep their inputs (the server ignores them for other values).
 */
(() => {
  const sync = () => document.querySelectorAll('[data-show-when]').forEach(el => {
    const [name, values] = el.dataset.showWhen.split(':');
    const field = document.querySelector(`[name="${name}"]`);
    if (field) el.hidden = !values.split(',').includes(field.value);
  });
  document.addEventListener('DOMContentLoaded', sync);
  document.addEventListener('change', e => { if (e.target.matches('select')) sync(); });
})();

/*
 * Copy button: <button type="button" data-copy="text to copy">コピー</button>
 */
(() => {
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    e.preventDefault();
    const label = b.dataset.label || b.textContent;
    b.dataset.label = label;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'コピーしました'; }
    catch { b.textContent = 'コピーできません'; }
    setTimeout(() => { b.textContent = label; }, 1500);
  });
})();

/*
 * Payment page: <div data-poll="/pay/…/status" data-status="awaiting_payment">
 * reloads the page when the payment's status changes; a countdown for [data-until].
 */
(() => {
  document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('[data-poll]');
    if (el) {
      const tick = async () => {
        try {
          const r = await fetch(el.dataset.poll, {headers: {Accept: 'application/json'}});
          if (r.ok) { const j = await r.json(); if (j.status !== el.dataset.status) { location.reload(); return; } }
        } catch { /* network hiccup: try again */ }
        setTimeout(tick, 5000);
      };
      setTimeout(tick, 5000);
    }
    document.querySelectorAll('[data-until]').forEach(t => {
      const end = Date.parse(t.dataset.until);
      const draw = () => {
        const s = Math.max(0, Math.round((end - Date.now()) / 1000));
        t.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
        if (s > 0) setTimeout(draw, 1000);
      };
      draw();
    });
  });
})();
