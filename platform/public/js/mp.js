/*
 * In-app confirmation dialog (no browser confirm()). A form with
 *   data-confirm="label"   asks before submitting
 *   data-danger            uses the red "danger" style
 *   data-reason            also asks for a reason, sent as the "reason" field
 * A submit button with data-confirm asks only when that button is used.
 */
(() => {
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const icon = d => `<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
  const ALERT = 'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z';
  const CHECK = 'M9 12l2 2 4-4M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z';
  let host;

  function close() { host.innerHTML = ''; }

  function open(form, btn) {
    const label = btn && btn.dataset.confirm ? btn.dataset.confirm : form.dataset.confirm;
    const danger = form.hasAttribute('data-danger'), reason = form.hasAttribute('data-reason');
    host.innerHTML = `<div class="modal-bg"><div class="dlg" role="alertdialog" aria-modal="true" aria-labelledby="cfmT">
      <div class="dlg-ic ${danger ? 'r' : ''}">${icon(danger ? ALERT : CHECK)}</div>
      <h3 id="cfmT">${danger ? 'この操作を実行しますか？' : '内容を確認してください'}</h3>
      <p>「${esc(label)}」を実行します。</p>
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
      form.requestSubmit(btn || undefined);
    };
  }

  document.addEventListener('DOMContentLoaded', () => {
    host = document.createElement('div'); host.id = 'cfm'; document.body.appendChild(host);
    document.addEventListener('submit', e => {
      const form = e.target, btn = e.submitter && e.submitter.matches('[data-confirm]') ? e.submitter : null;
      if (!(btn || form.matches('form[data-confirm]')) || form.dataset.confirmed) return;
      e.preventDefault();
      open(form, btn);
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && host.innerHTML) close(); });
  });
})();

/*
 * Show a block only for some values of a select (or a checked checkbox, value "1"):
 *   <div data-show-when="method:crypto_same,crypto_other"> … </div>
 * Hidden blocks keep their inputs (the server ignores them for other values).
 */
(() => {
  const sync = () => document.querySelectorAll('[data-show-when]').forEach(el => {
    const [name, values] = el.dataset.showWhen.split(':');
    const field = document.querySelector(`[name="${name}"]`);
    const value = field && field.type === 'checkbox' ? (field.checked ? field.value : '') : field?.value;
    if (field) el.hidden = !values.split(',').includes(value);
  });
  document.addEventListener('DOMContentLoaded', sync);
  document.addEventListener('change', e => { if (e.target.matches('select, input[type=checkbox]')) sync(); });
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

/*
 * Invoice form: add / remove line rows and show the totals as the server computes them
 * (tax once per rate, yen fractions cut off).
 */
(() => {
  const yen = n => '¥' + n.toLocaleString('ja-JP');
  const int = v => { const n = parseInt(String(v).replace(/[^0-9]/g, ''), 10); return Number.isFinite(n) ? n : 0; };
  function recalc(form) {
    const incl = form.querySelector('[name=price_mode]').value === 'incl';
    const groups = {};
    form.querySelectorAll('[data-line]').forEach(tr => {
      const q = int(tr.querySelector('[name$="[quantity]"]').value), p = int(tr.querySelector('[name$="[unit_price]"]').value);
      const r = tr.querySelector('[name$="[tax_rate]"]').value, a = q * p;
      tr.querySelector('[data-amount]').textContent = p || q > 1 ? yen(a) : '—';
      groups[r] = (groups[r] || 0) + a;
    });
    let sum = 0, tax = 0;
    for (const [r, a] of Object.entries(groups)) {
      const rate = int(r);
      tax += incl ? Math.floor(a * rate / (100 + rate)) : Math.floor(a * rate / 100);
      sum += a;
    }
    form.querySelector('[data-subtotal]').textContent = yen(incl ? sum - tax : sum);
    form.querySelector('[data-tax]').textContent = yen(tax);
    form.querySelector('[data-total]').textContent = yen(incl ? sum : sum + tax);
  }
  document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-inv-form]');
    if (!form) return;
    const body = form.querySelector('[data-lines]');
    let next = body.querySelectorAll('[data-line]').length;
    form.addEventListener('input', () => recalc(form));
    form.addEventListener('change', () => recalc(form));
    form.addEventListener('click', e => {
      if (e.target.closest('[data-add-line]')) {
        if (body.querySelectorAll('[data-line]').length >= 20) return;
        const tr = body.querySelector('[data-line]').cloneNode(true);
        tr.querySelectorAll('input, select').forEach(f => {
          f.name = f.name.replace(/lines\[\d+\]/, `lines[${next}]`);
          if (f.tagName === 'INPUT') f.value = f.name.endsWith('[quantity]') ? '1' : '';
        });
        next++;
        body.appendChild(tr);
        tr.querySelector('input').focus();
        recalc(form);
      }
      const rm = e.target.closest('[data-remove-line]');
      if (rm) {
        const rows = body.querySelectorAll('[data-line]');
        if (rows.length > 1) rm.closest('tr').remove();
        else rows[0].querySelectorAll('input').forEach(f => { f.value = f.name.endsWith('[quantity]') ? '1' : ''; });
        recalc(form);
      }
    });
    recalc(form);
  });
})();

/*
 * Payment page inside the merchant's site (HTMLタグ決済 modal): tell the host page when the payment completed.
 */
(() => {
  document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('[data-paid]');
    if (el && window.parent !== window) window.parent.postMessage({type: 'minapay.paid', payment: el.dataset.paid}, '*');
  });
})();

/*
 * Manual search: <input data-msearch> hides the .msec sections that do not contain the text.
 */
document.addEventListener('input', e => {
  if (!e.target.matches('[data-msearch]')) return;
  const q = e.target.value.trim();
  document.querySelectorAll('.msec').forEach(s => { s.hidden = !!q && !s.textContent.includes(q); });
});

/* <div data-reload-every="60">: reload the page every N seconds while it is visible (Live MAP). */
(() => {
  document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('[data-reload-every]');
    if (!el) return;
    const ms = Math.max(15, Number(el.dataset.reloadEvery) || 60) * 1000;
    const tick = () => { if (document.visibilityState === 'visible') location.reload(); else setTimeout(tick, ms); };
    setTimeout(tick, ms);
  });
})();
