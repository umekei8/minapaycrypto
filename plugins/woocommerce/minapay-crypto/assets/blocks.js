/* Registers みなペイ Crypto in the WooCommerce checkout block. No build step: uses the globals WooCommerce provides. */
(function () {
  var registry = window.wc && window.wc.wcBlocksRegistry;
  var settings = window.wc && window.wc.wcSettings;
  var el = window.wp && window.wp.element && window.wp.element.createElement;
  if (!registry || !settings || !el) return;
  var data = settings.getSetting('minapay_data', {});
  var decode = (window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities) || function (s) { return s; };
  var title = decode(data.title || 'みなペイ Crypto');
  var Content = function () { return el('div', null, decode(data.description || '')); };
  var Label = function () {
    return el('span', { style: { display: 'inline-flex', alignItems: 'center', gap: '8px' } },
      data.icon ? el('img', { src: data.icon, alt: '', style: { height: '20px' } }) : null, title);
  };
  registry.registerPaymentMethod({
    name: 'minapay',
    label: el(Label),
    ariaLabel: title,
    content: el(Content),
    edit: el(Content),
    canMakePayment: function () { return true; },
    supports: { features: data.supports || ['products'] },
  });
})();
