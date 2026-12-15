// Wallet address QR scan (ウォレット管理). Reads the receiving address from the wallet app's QR code with the
// camera and fills the form. Uses the browser's BarcodeDetector where available, otherwise jsQR.
// The address is only typed into the field: the server still runs every check before anything is saved.
(function () {
  'use strict';
  var box = document.querySelector('[data-wallet-scan]');
  if (!box) return;
  var btn = box.querySelector('[data-scan-start]');
  var stopBtn = box.querySelector('[data-scan-stop]');
  var video = box.querySelector('video');
  var msg = box.querySelector('[data-scan-msg]');
  var file = box.querySelector('[data-scan-file]');
  var currency = box.getAttribute('data-wallet-scan');
  var address = document.getElementById('f-address');
  var tagField = document.getElementById('f-destination_tag');
  var stream = null, timer = null, detector = null;
  var canvas = document.createElement('canvas');
  var ctx = canvas.getContext('2d', { willReadFrequently: true });

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    btn.hidden = true;
  }
  if ('BarcodeDetector' in window) {
    try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
  }

  function say(text, bad) { msg.textContent = text; msg.className = bad ? 'err' : 'hint'; }

  // bitcoin:bc1...?amount=1, ethereum:0x...@1/transfer?address=0x..., solana:..., ripple:r...?dt=123, plain address
  function parse(raw) {
    var s = String(raw || '').trim();
    var tag = null;
    var m = s.match(/^[a-z][a-z0-9+.-]*:(?:\/\/)?(.*)$/i);
    if (m && !/^0x/i.test(s)) s = m[1];
    var q = s.indexOf('?');
    var query = q >= 0 ? s.slice(q + 1) : '';
    if (q >= 0) s = s.slice(0, q);
    if (/^0x[0-9a-f]{40}@/i.test(s)) {
      // ERC-681: for a token transfer the receiving address is the "address" parameter
      var to = query.match(/(?:^|&)address=(0x[0-9a-fA-F]{40})/);
      s = to ? to[1] : s.split('@')[0];
    }
    s = s.split('/')[0];
    var t = query.match(/(?:^|&)(?:dt|tag|destination_tag)=(\d{1,10})/i);
    if (t) tag = t[1];
    return { address: s, tag: tag };
  }

  function looksRight(a) {
    switch (currency) {
      case 'BTC': return /^(bc1|tb1|[13mn2])[a-zA-HJ-NP-Z0-9]{20,90}$/.test(a);
      case 'ETH': case 'JPYC': return /^0x[0-9a-fA-F]{40}$/.test(a);
      case 'SOL': return /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(a);
      case 'XRP': return /^r[1-9A-HJ-NP-Za-km-z]{24,34}$/.test(a);
      default: return a.length > 0;
    }
  }

  function found(raw) {
    var r = parse(raw);
    if (!looksRight(r.address)) {
      say('読み取ったQRコードは ' + currency + ' の受取アドレスではないようです。ウォレットアプリの「受け取る」画面のQRコードを読み取ってください。', true);
      return false;
    }
    address.value = r.address;
    address.dispatchEvent(new Event('input', { bubbles: true }));
    if (tagField && r.tag !== null) tagField.value = r.tag;
    say('読み取りました。アドレスがウォレットアプリの表示と同じか、先頭と末尾の文字を確かめてから「チェックして確認コードを送る」を押してください。', false);
    return true;
  }

  function stop() {
    if (timer) { cancelAnimationFrame(timer); timer = null; }
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    video.hidden = true; stopBtn.hidden = true; btn.hidden = false;
  }

  function decode(source, w, h) {
    canvas.width = w; canvas.height = h;
    ctx.drawImage(source, 0, 0, w, h);
    var img = ctx.getImageData(0, 0, w, h);
    var code = window.jsQR ? window.jsQR(img.data, w, h, { inversionAttempts: 'attemptBoth' }) : null;
    return code ? code.data : null;
  }

  function tick() {
    if (!stream) return;
    if (video.readyState >= 2 && video.videoWidth) {
      if (detector) {
        detector.detect(video).then(function (codes) {
          if (codes.length && found(codes[0].rawValue)) { stop(); return; }
          timer = requestAnimationFrame(tick);
        }).catch(function () { detector = null; timer = requestAnimationFrame(tick); });
        return;
      }
      var scale = Math.min(1, 640 / video.videoWidth);
      var data = decode(video, Math.round(video.videoWidth * scale), Math.round(video.videoHeight * scale));
      if (data && found(data)) { stop(); return; }
    }
    timer = requestAnimationFrame(tick);
  }

  btn.addEventListener('click', function () {
    say('カメラを起動しています…', false);
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; video.setAttribute('playsinline', ''); video.muted = true;
      video.hidden = false; stopBtn.hidden = false; btn.hidden = true;
      return video.play();
    }).then(function () {
      say('ウォレットアプリの受取用QRコードを枠の中に映してください。', false);
      tick();
    }).catch(function () {
      stop();
      say('カメラを使えませんでした。ブラウザのカメラの許可を確認するか、QRコードの画像（スクリーンショット）を選んでください。', true);
    });
  });
  stopBtn.addEventListener('click', function () { stop(); say('', false); });

  // A screenshot of the wallet app's QR (e.g. on a PC without a camera).
  file.addEventListener('change', function () {
    var f = file.files && file.files[0];
    if (!f) return;
    var img = new Image();
    img.onload = function () {
      var scale = Math.min(1, 1200 / Math.max(img.width, img.height));
      var w = Math.round(img.width * scale), h = Math.round(img.height * scale);
      var done = function (data) {
        if (!data) say('画像からQRコードを読み取れませんでした。QRコードが大きく写った画像を選んでください。', true);
        else found(data);
        URL.revokeObjectURL(img.src);
      };
      if (detector) {
        detector.detect(img).then(function (c) { done(c.length ? c[0].rawValue : decode(img, w, h)); }).catch(function () { done(decode(img, w, h)); });
      } else {
        done(decode(img, w, h));
      }
      file.value = '';
    };
    img.src = URL.createObjectURL(f);
  });

  window.addEventListener('pagehide', stop);
})();
