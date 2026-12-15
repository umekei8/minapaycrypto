/*
 * Wording used on the customer payment pages, which can be shown in English (<html lang="en">).
 * The portals stay in Japanese.
 */
const MP_EN = document.documentElement.lang === 'en';
const mpT = (ja, en) => (MP_EN ? en : ja);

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
      <h3 id="cfmT">${danger ? mpT('この操作を実行しますか？', 'Continue with this action?') : mpT('内容を確認してください', 'Please confirm')}</h3>
      <p>${MP_EN ? esc(label) : `「${esc(label)}」を実行します。`}</p>
      ${reason ? '<div class="f" style="text-align:left;margin-top:12px"><label for="cfmR">' + mpT('理由（必須・操作ログに記録）', 'Reason (required, recorded in the log)') + '</label><textarea id="cfmR" maxlength="255"></textarea></div>' : ''}
      <div class="row" style="justify-content:flex-end;margin-top:16px"><button type="button" class="btn" data-cf="no">${mpT('キャンセル', 'Cancel')}</button>
      <button type="button" class="btn ${danger ? 'o' : 'p'}" data-cf="ok" ${danger ? 'style="background:var(--red);color:#fff"' : ''}>${danger ? mpT('実行する', 'Continue') : 'OK'}</button></div></div></div>`;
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
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = mpT('コピーしました', 'Copied'); }
    catch { b.textContent = mpT('コピーできません', 'Cannot copy'); }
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
        setTimeout(tick, 3000);
      };
      setTimeout(tick, 3000);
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
 * Completed payment: back to the merchant's site automatically (success_url / return URL), or, inside the
 * merchant's page (HTMLタグ決済 modal), tell the host page, whose script takes the customer back.
 */
(() => {
  document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('[data-paid]');
    const framed = window.parent !== window;
    // In the merchant's page (modal) the host script takes the customer back; else this page does.
    if (el && framed) window.parent.postMessage({type: 'minapay.paid', payment: el.dataset.paid, return_url: el.dataset.return || null}, '*');
    const back = document.querySelector('[data-autoreturn]');
    if (back && !framed) {
      const count = document.querySelector('[data-autoreturn-count]');
      let left = Number(back.dataset.autoreturn) || 3;
      const step = () => {
        if (count) count.textContent = String(left);
        if (left <= 0) { location.href = back.href; return; }
        left--; setTimeout(step, 1000);
      };
      step();
    }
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

/*
 * Forms are sent in the background (POST/PUT/DELETE, same site), so a mistake never reloads the page:
 * entered values and chosen files stay, the page does not jump to the top, and each error is shown
 * at its own field (red frame + message) with a list at the top of the form that links to them.
 * Passwords are cleared after an error. On success the next page opens at the same scroll position
 * when it is the same page. Opt out with <form data-native> (or <body data-forms="native">).
 */
(() => {
  const KEY = 'mp:scroll';
  const STATUS = {
    419: '画面を開いてから時間が経ったため、送信できませんでした。ページを再読み込みしてから、もう一度送信してください。',
    413: 'ファイルが大きすぎます。小さいファイルにしてください。',
  };
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const here = () => location.pathname + location.search;

  // "a.b.0" -> candidate input names: a[b][0], a[b][], a[b], a[], a
  const names = key => {
    const p = key.split('.'), out = [];
    const nm = parts => parts[0] + parts.slice(1).map(x => `[${x}]`).join('');
    for (let n = p.length; n >= 1; n--) { out.push(nm(p.slice(0, n))); out.push(nm(p.slice(0, n)) + '[]'); }
    return out;
  };
  const fieldFor = (form, key) => {
    for (const n of names(key)) {
      const el = form.querySelector(`[name="${CSS.escape(n)}"]`);
      if (el) return el;
    }
    return null;
  };
  const labelOf = el => {
    const l = (el.id && document.querySelector(`label[for="${CSS.escape(el.id)}"]`)) || el.closest('.f')?.querySelector('label') || el.closest('label');
    return l ? l.textContent.replace(/\s+/g, ' ').replace(/[*＊]\s*$/, '').trim().slice(0, 40) : (el.getAttribute('aria-label') || '');
  };
  const box = el => el.closest('.f, fieldset, label, .chk') || el;

  function clear(form) {
    form.querySelectorAll('.js-err').forEach(e => e.remove());
    form.querySelectorAll('.is-err').forEach(e => { e.classList.remove('is-err'); e.removeAttribute('aria-invalid'); });
  }

  function show(form, errors, message) {
    clear(form);
    const items = [];
    let first = null;
    Object.entries(errors || {}).forEach(([key, msgs]) => {
      const msg = [].concat(msgs)[0];
      const el = fieldFor(form, key);
      if (el && el.type !== 'hidden') {
        if (!el.id) el.id = 'f-' + Math.random().toString(36).slice(2, 9);
        el.classList.add('is-err');
        el.setAttribute('aria-invalid', 'true');
        const note = document.createElement('div');
        note.className = 'err js-err'; note.textContent = msg; note.setAttribute('role', 'alert');
        const b = box(el);
        (b === el ? el : b).insertAdjacentElement(b === el || b.tagName === 'LABEL' ? 'afterend' : 'beforeend', note);
        const label = labelOf(el);
        items.push(`<li><a href="#${el.id}" data-jump>${label ? esc(label) + '：' : ''}${esc(msg)}</a></li>`);
        first = first || el;
      } else {
        items.push(`<li>${esc(msg)}</li>`);
      }
    });
    const top = document.createElement('div');
    top.className = 'alert err js-err'; top.setAttribute('role', 'alert'); top.tabIndex = -1;
    top.innerHTML = `<b>${esc(message || '送信できませんでした。')}</b>${items.length ? `<ul style="margin:6px 0 0;padding-left:20px">${items.join('')}</ul>` : ''}`;
    form.prepend(top);
    form.querySelectorAll('input[type=password]').forEach(p => { p.value = ''; });
    const target = first || top;
    target.scrollIntoView({block: 'center', behavior: 'smooth'});
    setTimeout(() => target.focus({preventScroll: true}), 300);
  }

  // form.action is shadowed by a control named "action" (e.g. <button name="action">), so read the attribute.
  function actionOf(form, submitter) {
    const raw = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href;
    return new URL(raw, location.href).href;
  }

  async function send(form, submitter) {
    let body;
    try { body = new FormData(form, submitter || undefined); } catch (e) {
      body = new FormData(form);   // older browsers: add the clicked button by hand
      if (submitter && submitter.name) body.append(submitter.name, submitter.value);
    }
    const buttons = [...form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]')];
    buttons.forEach(b => { b.disabled = true; });
    form.setAttribute('aria-busy', 'true');
    try {
      const res = await fetch(actionOf(form, submitter), {method: 'POST', body, credentials: 'same-origin', headers: {'X-MP-Form': '1'}});
      const type = res.headers.get('Content-Type') || '';
      if (type.includes('application/json')) {
        const data = await res.json();
        if (res.ok && data.redirect) {
          const to = new URL(data.redirect, location.href);
          if (to.pathname + to.search === here()) sessionStorage.setItem(KEY, JSON.stringify({url: here(), y: scrollY}));
          location.href = to.href;
          return;
        }
        show(form, data.errors, data.message || STATUS[res.status]);
      } else if (res.ok) {
        // A page rendered directly in answer to the form.
        const html = await res.text();
        history.replaceState(null, '', res.url);
        document.open(); document.write(html); document.close();
        return;
      } else {
        show(form, null, STATUS[res.status] || `エラーが発生しました（${res.status}）。時間をおいて、もう一度お試しください。`);
      }
    } catch (e) {
      show(form, null, '通信できませんでした。インターネット接続を確認して、もう一度送信してください。');
    } finally {
      buttons.forEach(b => { b.disabled = false; });
      form.removeAttribute('aria-busy');
      delete form.dataset.confirmed;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    try {
      const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
      sessionStorage.removeItem(KEY);
      if (saved && saved.url === here()) {
        scrollTo(0, saved.y);
        // The result message sits at the top of the page: repeat it where the user is looking.
        const status = document.querySelector('.alert.ok[role=status]');
        if (status && status.getBoundingClientRect().bottom < 0) {
          const t = document.createElement('div');
          t.className = 'toast on'; t.setAttribute('role', 'status'); t.textContent = status.textContent.trim();
          document.body.appendChild(t);
          setTimeout(() => t.classList.remove('on'), 4000);
        }
      }
    } catch (e) { /* storage unavailable */ }

    if (document.body.dataset.forms === 'native') return;
    document.addEventListener('submit', e => {
      const form = e.target;
      if (e.defaultPrevented || form.hasAttribute('data-native') || form.target) return;
      if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
      if (new URL(actionOf(form, e.submitter)).origin !== location.origin) return;
      e.preventDefault();
      send(form, e.submitter);
    });
    // Editing a field takes its error away.
    document.addEventListener('input', e => {
      const el = e.target;
      if (!el.classList || !el.classList.contains('is-err')) return;
      el.classList.remove('is-err'); el.removeAttribute('aria-invalid');
      const b = box(el);
      (b === el || b.tagName === 'LABEL' ? [el.nextElementSibling] : b.querySelectorAll('.js-err')).forEach(n => n && n.classList.contains('js-err') && n.remove());
    });
    document.addEventListener('click', e => {
      const a = e.target.closest('a[data-jump]');
      if (!a) return;
      e.preventDefault();
      const el = document.getElementById(a.getAttribute('href').slice(1));
      if (el) { el.scrollIntoView({block: 'center', behavior: 'smooth'}); setTimeout(() => el.focus({preventScroll: true}), 300); }
    });
  });
})();

/* Tabs on detail pages: <div data-tabs><nav class="tabs"><a href="#id">…</a></nav><section class="pane" id="id">…</section></div>.
 * The server marks the first tab and pane "on"; the URL hash opens another one (also after reload). */
(function () {
  document.querySelectorAll('[data-tabs]').forEach(set => {
    const links = [...set.querySelectorAll(':scope > .tabs a[href^="#"]')];
    const panes = [...set.querySelectorAll(':scope > .pane')];
    const show = id => {
      if (!panes.some(p => p.id === id)) return false;
      links.forEach(a => { const on = a.hash === '#' + id; a.classList.toggle('on', on); a.setAttribute('aria-selected', on); });
      panes.forEach(p => p.classList.toggle('on', p.id === id));
      return true;
    };
    links.forEach(a => a.addEventListener('click', e => { e.preventDefault(); if (show(a.hash.slice(1))) history.replaceState(null, '', a.hash); }));
    // A pane holding a form error opens first; otherwise the one in the URL.
    const err = panes.find(p => p.querySelector('.err, .alert.err, .alert.r'));
    show(err ? err.id : decodeURIComponent(location.hash.slice(1)));
  });
})();

/**
 * Terms to read before agreeing (partials/terms-box): the consent checkbox opens once the terms box was
 * scrolled to its end or the full text was opened in another tab.
 */
(() => {
  document.querySelectorAll('[data-terms]').forEach(t => {
    const box = t.querySelector('[data-terms-box]');
    const cb = t.querySelector('[data-terms-consent]');
    const flag = t.querySelector('[data-terms-flag]');
    const note = t.querySelector('[data-terms-note]');
    const unlock = () => {
      if (!cb.disabled) return;
      cb.disabled = false;
      flag.value = '1';
      if (note) note.textContent = '最後までお読みいただきました。内容に同意される場合はチェックしてください。';
    };
    const atEnd = () => box.scrollTop + box.clientHeight >= box.scrollHeight - 8;
    box.addEventListener('scroll', () => { if (atEnd()) unlock(); }, { passive: true });
    t.querySelector('[data-terms-open]')?.addEventListener('click', unlock);
    if (atEnd()) unlock();   // short enough to be read without scrolling
  });
})();
