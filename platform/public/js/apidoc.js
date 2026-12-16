// API reference: shared language tabs, copy buttons, table-of-contents filter, current-section highlight, mobile menu.
(() => {
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const KEY = 'minapay.docs.lang';

  // Language tabs: choosing a language switches every block that has it, and is remembered.
  const setLang = (lang) => {
    $$('.cb').forEach((cb) => {
      const langs = (cb.dataset.langs || '').split(' ');
      const pick = langs.includes(lang) ? lang : langs[0];
      $$('pre.code', cb).forEach((p) => { p.hidden = p.dataset.l !== pick; });
      $$('.langs button', cb).forEach((b) => {
        const on = b.dataset.l === pick;
        b.classList.toggle('on', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    });
  };
  document.addEventListener('click', (e) => {
    const tab = e.target.closest('.langs button');
    if (tab) {
      const y = tab.getBoundingClientRect().top;
      setLang(tab.dataset.l);
      try { localStorage.setItem(KEY, tab.dataset.l); } catch { /* private mode */ }
      // Keep the clicked tab where it was: blocks above may change height.
      window.scrollBy(0, tab.getBoundingClientRect().top - y);
      return;
    }
    const cp = e.target.closest('.cp');
    if (cp) {
      const cb = cp.closest('.cb');
      const text = cp.dataset.copy ?? (cb ? $$('pre.code', cb).find((p) => !p.hidden)?.innerText : '') ?? '';
      const done = () => { const t = cp.textContent; cp.textContent = 'コピーしました'; cp.classList.add('done'); setTimeout(() => { cp.textContent = t; cp.classList.remove('done'); }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => {});
      return;
    }
    if (e.target.closest('.menu')) { toggleNav(); return; }
    if (e.target.closest('.toc a') && document.body.classList.contains('nav')) toggleNav(false);
  });
  try { const saved = localStorage.getItem(KEY); if (saved) setLang(saved); } catch { /* ignore */ }

  // Mobile menu
  const menu = document.querySelector('.menu');
  const toggleNav = (open = !document.body.classList.contains('nav')) => {
    document.body.classList.toggle('nav', open);
    menu?.setAttribute('aria-expanded', open ? 'true' : 'false');
  };

  // Filter the table of contents
  const q = document.getElementById('q');
  const links = $$('.toc a[data-k]');
  const filter = () => {
    const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    let any = false;
    links.forEach((a) => { const hit = words.every((w) => a.dataset.k.includes(w)); a.hidden = !hit; any ||= hit; });
    $$('.toc [data-grp]').forEach((g) => { g.hidden = $$('a[data-k]', g).every((a) => a.hidden); });
    document.querySelector('.toc .none').hidden = any;
  };
  q?.addEventListener('input', filter);
  q?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { const first = links.find((a) => !a.hidden); if (first) { location.hash = first.getAttribute('href'); q.blur(); } }
    if (e.key === 'Escape') { q.value = ''; filter(); q.blur(); }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === '/' && document.activeElement?.tagName !== 'INPUT') { e.preventDefault(); if (window.innerWidth <= 900) toggleNav(true); q?.focus(); }
  });

  // Highlight the section in view
  const byId = new Map(links.map((a) => [decodeURIComponent(a.getAttribute('href').slice(1)), a]));
  let current = null;
  const mark = (id) => {
    const a = byId.get(id);
    if (!a || a === current) return;
    current?.classList.remove('on');
    a.classList.add('on');
    current = a;
    const toc = document.querySelector('.toc');
    const r = a.getBoundingClientRect(), t = toc.getBoundingClientRect();
    if (r.top < t.top + 40 || r.bottom > t.bottom - 40) toc.scrollTop += r.top - t.top - t.height / 3;
  };
  const secs = $$('main .sec');
  const onScroll = () => {
    const y = 120;
    let id = secs[0]?.id;
    for (const s of secs) { if (s.getBoundingClientRect().top - y <= 0) id = s.id; else break; }
    if (id) mark(id);
  };
  let tick = false;
  window.addEventListener('scroll', () => { if (!tick) { tick = true; requestAnimationFrame(() => { onScroll(); tick = false; }); } }, { passive: true });
  onScroll();
})();
