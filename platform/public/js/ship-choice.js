// Delivery address choice: the fields for another address appear only once 「別の住所を指定」 is chosen,
// and the card's address (business cards) only once 「名刺に記載の住所に送る」 is chosen.
(function () {
  document.querySelectorAll('form').forEach((form) => {
    const radios = form.querySelectorAll('input[name=ship]');
    if (!radios.length) return;
    const sync = () => {
      const v = (form.querySelector('input[name=ship]:checked') || {}).value;
      form.querySelectorAll('[data-ship-when]').forEach((el) => { el.hidden = el.dataset.shipWhen !== v; });
    };
    radios.forEach((r) => r.addEventListener('change', sync));
    sync();
  });
})();
