/* みなペイ Crypto HTMLタグ決済. Opens the payment page for <button class="minapay-button" data-button="btn_…">. */
(function () {
  if (window.__minapayButton) return;
  window.__minapayButton = true;
  var CONFIG = {!! json_encode(route('pay.button.config', ['button' => '__ID__'])) !!};
  var overlay = null;
  function close() {
    if (!overlay) return;
    overlay.remove(); overlay = null;
    document.documentElement.style.overflow = '';
  }
  function modal(url) {
    close();
    overlay = document.createElement('div');
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483647;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center';
    var box = document.createElement('div');
    var small = window.innerWidth < 560;
    box.style.cssText = 'position:relative;background:#f4f5f7;border-radius:' + (small ? '0' : '14px') + ';overflow:hidden;width:' + (small ? '100%' : '480px') + ';height:' + (small ? '100%' : 'min(760px,94vh)') + ';box-shadow:0 10px 40px rgba(0,0,0,.3)';
    var x = document.createElement('button');
    x.type = 'button';
    x.setAttribute('aria-label', '閉じる');
    x.textContent = '×';
    x.style.cssText = 'position:absolute;top:8px;right:10px;z-index:1;width:36px;height:36px;border:0;border-radius:50%;background:#fff;color:#333;font:20px/36px sans-serif;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.2)';
    x.onclick = close;
    var f = document.createElement('iframe');
    f.src = url;
    f.title = '暗号資産でのお支払い';
    f.allow = 'clipboard-write';
    f.style.cssText = 'border:0;width:100%;height:100%;display:block';
    box.appendChild(x); box.appendChild(f); overlay.appendChild(box);
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
    document.body.appendChild(overlay);
    document.documentElement.style.overflow = 'hidden';
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.minapay-button[data-button]');
    if (!b) return;
    e.preventDefault();
    var id = b.getAttribute('data-button');
    if (!/^btn_[A-Za-z0-9]{10}$/.test(id)) return;
    fetch(CONFIG.replace('__ID__', id), { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (c) {
      if (c.display === 'page') window.location.href = c.url; else modal(c.url);
    }).catch(function () { window.alert('決済画面を開けませんでした。時間をおいてお試しください。'); });
  });
  window.addEventListener('message', function (e) {
    // Only our own payment frame may say a payment completed.
    var frame = overlay && overlay.querySelector('iframe');
    if (!frame || e.source !== frame.contentWindow || !e.data || e.data.type !== 'minapay.paid') return;
    var ev = new CustomEvent('minapay:paid', { cancelable: true, detail: { payment: e.data.payment, returnUrl: e.data.return_url || null } });
    document.dispatchEvent(ev);
    // The button's return URL (set by the merchant) opens after a moment, unless the page handled the event itself.
    var to = e.data.return_url;
    if (to && !ev.defaultPrevented && /^https?:\/\//.test(to)) setTimeout(function () { window.location.href = to; }, 2500);
  });
})();
