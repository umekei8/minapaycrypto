// Business card order form: updates the card preview and the amounts while the agent types.
(function () {
  const form = document.querySelector('form[data-bc-form]');
  if (!form) return;
  const yen = (n) => '¥' + n.toLocaleString('ja-JP');
  form.querySelectorAll('[data-bc-input]').forEach((input) => {
    const key = input.dataset.bcInput;
    // An empty field shows its sample wording, faded (as rendered by business-cards/_card.blade.php).
    const update = () => document.querySelectorAll('[data-bc="' + key + '"]').forEach((el) => {
      const v = input.value.trim();
      if (v) { el.textContent = v; return; }
      const ph = document.createElement('span');
      ph.className = 'bc-ph'; ph.textContent = el.dataset.ph || '';
      el.replaceChildren(ph);
    });
    input.addEventListener('input', update);
    update();
  });
  // Amounts: tax-inclusive; shipping per started group of boxes (same rule as BusinessCardOrders::quote).
  const qty = form.querySelector('input[name=quantity]');
  const unit = Number(form.dataset.unit), ship = Number(form.dataset.shipping), per = Number(form.dataset.per), max = Number(qty.max);
  const out = (k, v) => document.querySelectorAll('[data-bc-amount="' + k + '"]').forEach((el) => { el.textContent = v; });
  const quote = () => {
    const q = Math.floor(Number(qty.value.replace(/[０-９]/g, (d) => String.fromCharCode(d.charCodeAt(0) - 0xFEE0)).replace(/[\s,，]/g, '')));   // full-width digits as typed on a phone
    if (!(q >= 1 && q <= max)) { ['subtotal', 'shipping', 'total', 'tax'].forEach((k) => out(k, '—')); return; }
    const subtotal = unit * q, shipping = ship * Math.ceil(q / per), total = subtotal + shipping;
    out('subtotal', yen(subtotal)); out('shipping', yen(shipping)); out('total', yen(total)); out('tax', yen(Math.floor(total * 10 / 110)));
  };
  qty.addEventListener('input', quote);
  quote();
  // 「名刺に記載の住所に送る」: shows the card's address as typed, and warns while it lacks a prefecture.
  const shipTo = form.querySelector('[data-bc-shipto]');
  if (shipTo) {
    const prefs = (form.dataset.prefectures || '').split(',');
    const val = (n) => (form.querySelector('[name="card_' + n + '"]') || {}).value || '';
    const warn = form.querySelector('[data-bc-shipto-warn]');
    const showShip = () => {
      const addr = val('address_ja').trim();
      shipTo.textContent = [val('company_ja').trim(), val('name_ja').trim() && val('name_ja').trim() + ' 様', val('postal').trim() && '〒' + val('postal').trim(), addr].filter(Boolean).join('　');
      const ok = prefs.some((p) => p && addr.replace(/^[\s　]*(〒?[\s　]*[0-9０-９]{3}[-－ー‐]?[0-9０-９]{4}[\s　]*)?/, '').startsWith(p));
      const card = form.querySelector('input[name=ship][value=card]');
      if (warn) warn.hidden = ok || !(card && card.checked);
    };
    ['company_ja', 'name_ja', 'postal', 'address_ja'].forEach((n) => { const el = form.querySelector('[name="card_' + n + '"]'); if (el) el.addEventListener('input', showShip); });
    form.querySelectorAll('input[name=ship]').forEach((r) => r.addEventListener('change', showShip));
    showShip();
  }
})();
