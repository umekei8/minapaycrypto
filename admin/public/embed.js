/**
 * MinaPay Embed Script
 * Drop this on any merchant website with:
 *   <script src="https://your-domain.com/embed.js"></script>
 *   <button data-minapay-key="<embed_key>">Pay with Crypto</button>
 *
 * The script reads data-minapay-key (required) plus optional overrides:
 *   data-amount      — override the config's fixed amount (JPY integer)
 *   data-currency    — override the config's currency (BTC/ETH/XRP)
 *   data-success-url — redirect here on confirmation
 *   data-cancel-url  — go here when the user dismisses the modal
 */
(function () {
  'use strict';

  // ── Determine script's own base URL ─────────────────────────────────────
  var scriptEl = document.currentScript ||
    (function () {
      var scripts = document.getElementsByTagName('script');
      return scripts[scripts.length - 1];
    })();
  var BASE_URL = scriptEl.src.replace(/\/embed\.js.*$/, '');

  // ── Inject modal CSS once ────────────────────────────────────────────────
  if (!document.getElementById('minapay-embed-style')) {
    var style = document.createElement('style');
    style.id = 'minapay-embed-style';
    style.textContent = [
      '#minapay-modal-overlay{',
        'display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);',
        'z-index:999999;align-items:center;justify-content:center;',
        'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif;',
      '}',
      '#minapay-modal-overlay.mp-open{display:flex;}',
      '#minapay-modal-frame{',
        'background:#fff;border-radius:16px;',
        'box-shadow:0 20px 60px rgba(0,0,0,.25);',
        'width:100%;max-width:480px;max-height:92vh;',
        'overflow:hidden;position:relative;',
        'display:flex;flex-direction:column;',
      '}',
      '#minapay-modal-close{',
        'position:absolute;top:14px;right:16px;',
        'background:rgba(0,0,0,.08);border:none;border-radius:50%;',
        'width:28px;height:28px;cursor:pointer;',
        'font-size:16px;line-height:28px;text-align:center;',
        'color:#666;z-index:1;transition:background .15s;',
      '}',
      '#minapay-modal-close:hover{background:rgba(0,0,0,.15);}',
      '#minapay-modal-iframe{',
        'border:none;width:100%;flex:1;',
        'min-height:540px;',
      '}',
      '@media(max-width:520px){',
        '#minapay-modal-frame{',
          'max-width:100%;border-radius:16px 16px 0 0;',
          'position:fixed;bottom:0;left:0;right:0;max-height:95vh;',
        '}',
        '#minapay-modal-overlay{align-items:flex-end;}',
      '}',
    ].join('');
    document.head.appendChild(style);
  }

  // ── Build modal DOM once ─────────────────────────────────────────────────
  var overlay, iframe;
  function ensureModal() {
    if (document.getElementById('minapay-modal-overlay')) return;

    overlay = document.createElement('div');
    overlay.id = 'minapay-modal-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', 'MinaPay Checkout');

    var frame = document.createElement('div');
    frame.id = 'minapay-modal-frame';

    var closeBtn = document.createElement('button');
    closeBtn.id = 'minapay-modal-close';
    closeBtn.textContent = '✕';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.addEventListener('click', closeModal);

    iframe = document.createElement('iframe');
    iframe.id = 'minapay-modal-iframe';
    iframe.setAttribute('allow', 'clipboard-write');
    iframe.setAttribute('title', 'MinaPay Checkout');

    frame.appendChild(closeBtn);
    frame.appendChild(iframe);
    overlay.appendChild(frame);
    document.body.appendChild(overlay);

    // Close on overlay click
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) closeModal();
    });

    // Close on Escape
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeModal();
    });

    // Listen for messages from iframe (payment confirmed)
    window.addEventListener('message', function (e) {
      if (!e.data || e.data.source !== 'minapay') return;
      if (e.data.event === 'payment_confirmed') {
        closeModal();
        var successUrl = e.data.success_url;
        if (successUrl) {
          window.location.href = successUrl;
        }
      }
      if (e.data.event === 'payment_cancelled') {
        closeModal();
        var cancelUrl = e.data.cancel_url;
        if (cancelUrl) {
          window.location.href = cancelUrl;
        }
      }
    });
  }

  function openModal(src) {
    ensureModal();
    overlay = document.getElementById('minapay-modal-overlay');
    iframe  = document.getElementById('minapay-modal-iframe');
    iframe.src = src;
    overlay.classList.add('mp-open');
    document.body.style.overflow = 'hidden';
    iframe.focus();
  }

  function closeModal() {
    var ov = document.getElementById('minapay-modal-overlay');
    if (!ov) return;
    ov.classList.remove('mp-open');
    document.body.style.overflow = '';
    var ifr = document.getElementById('minapay-modal-iframe');
    if (ifr) ifr.src = 'about:blank';
  }

  // ── Fetch embed config from API ─────────────────────────────────────────
  function fetchConfig(embedKey, callback) {
    var url = BASE_URL + '/index.php?action=embed-config&key=' + encodeURIComponent(embedKey);
    var xhr = new XMLHttpRequest();
    xhr.open('GET', url, true);
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) return;
      if (xhr.status === 200) {
        try {
          var data = JSON.parse(xhr.responseText);
          callback(null, data);
        } catch (e) {
          callback(new Error('Invalid response'), null);
        }
      } else {
        callback(new Error('HTTP ' + xhr.status), null);
      }
    };
    xhr.send();
  }

  // ── Build the payment URL ───────────────────────────────────────────────
  function buildPayUrl(config, btnEl) {
    // Attribute overrides from the <button> element
    var amount   = btnEl.getAttribute('data-amount')      || config.amount_jpy  || '';
    var currency = btnEl.getAttribute('data-currency')    || config.currency    || '';
    var success  = btnEl.getAttribute('data-success-url') || config.success_url || '';
    var cancel   = btnEl.getAttribute('data-cancel-url')  || config.cancel_url  || '';

    // payment_links row identified by token stored in config
    var url = BASE_URL + '/pay.php?token=' + encodeURIComponent(config.payment_token);
    if (amount)   url += '&amount='      + encodeURIComponent(amount);
    if (currency) url += '&currency='    + encodeURIComponent(currency);
    if (success)  url += '&success_url=' + encodeURIComponent(success);
    if (cancel)   url += '&cancel_url='  + encodeURIComponent(cancel);
    // Signal we're in embed context so the page sends postMessage events
    url += '&embed=1';
    return { url: url, mode: config.mode, success_url: success, cancel_url: cancel };
  }

  // ── Handle button click ─────────────────────────────────────────────────
  function handleClick(btn) {
    var embedKey = btn.getAttribute('data-minapay-key');
    if (!embedKey) return;

    // Disable button during load
    btn.disabled = true;
    var origText = btn.textContent;
    btn.textContent = '読み込み中…';

    fetchConfig(embedKey, function (err, config) {
      btn.disabled = false;
      btn.textContent = origText;

      if (err || !config || !config.ok) {
        console.error('[MinaPay] Failed to load embed config:', err || config);
        return;
      }

      var payload = buildPayUrl(config, btn);

      if (payload.mode === 'redirect') {
        window.location.href = payload.url;
      } else {
        // Default: modal
        openModal(payload.url);
      }
    });
  }

  // ── Attach listeners ────────────────────────────────────────────────────
  function attachButtons() {
    var buttons = document.querySelectorAll('[data-minapay-key]');
    for (var i = 0; i < buttons.length; i++) {
      (function (btn) {
        // Avoid double-binding
        if (btn.dataset.minapayBound) return;
        btn.dataset.minapayBound = '1';
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          handleClick(btn);
        });
      })(buttons[i]);
    }
  }

  // Run after DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', attachButtons);
  } else {
    attachButtons();
  }

  // Also expose globally so SPAs can call after dynamic button injection
  window.MinaPay = window.MinaPay || {};
  window.MinaPay.init = attachButtons;
  window.MinaPay.close = closeModal;

})();
