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
    const q = Math.floor(Number(qty.value));
    if (!(q >= 1 && q <= max)) { ['subtotal', 'shipping', 'total', 'tax'].forEach((k) => out(k, '—')); return; }
    const subtotal = unit * q, shipping = ship * Math.ceil(q / per), total = subtotal + shipping;
    out('subtotal', yen(subtotal)); out('shipping', yen(shipping)); out('total', yen(total)); out('tax', yen(Math.floor(total * 10 / 110)));
  };
  qty.addEventListener('input', quote);
  quote();
})();
