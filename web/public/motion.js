// Scroll reveals, hero entrance, screen viewer (cross-dissolve) and count-up numbers.
(() => {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const root = document.documentElement;

  // Stagger: children of [data-stagger] that reveal get an increasing delay.
  document.querySelectorAll('[data-stagger]').forEach(group => {
    [...group.children].forEach((el, i) => {
      if (!el.hasAttribute('data-reveal')) el.setAttribute('data-reveal', 'up');
      el.style.setProperty('--d', `${Math.min(i, 8) * 0.09}s`);
    });
  });
  document.querySelectorAll('[data-hero]').forEach((el, i) => el.style.setProperty('--d', `${0.12 + i * 0.12}s`));

  const counters = el => el.querySelectorAll('[data-count]').forEach(countUp);
  const show = el => { el.classList.add('is-in'); counters(el); };

  if (reduce || !('IntersectionObserver' in window)) {
    document.querySelectorAll('[data-reveal]').forEach(el => el.classList.add('is-in'));
  } else {
    const io = new IntersectionObserver(entries => {
      entries.forEach(e => { if (e.isIntersecting) { show(e.target); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
    document.querySelectorAll('[data-reveal]').forEach(el => io.observe(el));
  }
  requestAnimationFrame(() => root.classList.add('hero-ready'));

  function countUp(el) {
    if (el.dataset.counted) return;
    el.dataset.counted = '1';
    const target = Number(el.dataset.count);
    const fmt = n => '¥' + Math.round(n).toLocaleString('ja-JP');
    if (reduce) { el.textContent = fmt(target); return; }
    const start = performance.now(), dur = 1400;
    const step = t => {
      const p = Math.min(1, (t - start) / dur);
      el.textContent = fmt(target * (1 - Math.pow(1 - p, 3)));
      if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }

  // Header gets a shadow once the page scrolls.
  const header = document.querySelector('.header');
  const onScroll = () => header && header.classList.toggle('scrolled', window.scrollY > 8);
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Screen viewer: tabs switch screenshots with a cross-dissolve; autoplay while visible.
  document.querySelectorAll('[data-viewer]').forEach(viewer => {
    const tabs = [...viewer.querySelectorAll('[role=tab]')];
    const shots = [...viewer.querySelectorAll('.viewer-stage figure')];
    const bar = viewer.querySelector('.viewer-progress span');
    const INTERVAL = 6000;
    let index = 0, timer = null, visible = false, paused = false;

    const go = i => {
      index = (i + shots.length) % shots.length;
      shots.forEach((f, n) => f.classList.toggle('is-active', n === index));
      tabs.forEach((t, n) => { t.setAttribute('aria-selected', String(n === index)); t.tabIndex = n === index ? 0 : -1; });
      const img = shots[index].querySelector('img');
      if (img && img.loading === 'lazy') img.loading = 'eager';
      restart();
    };
    const restart = () => {
      clearTimeout(timer);
      if (bar) { bar.style.animation = 'none'; void bar.offsetWidth; bar.style.animation = ''; }
      viewer.classList.toggle('is-playing', visible && !paused && !reduce);
      if (visible && !paused && !reduce) timer = setTimeout(() => go(index + 1), INTERVAL);
    };
    tabs.forEach((t, n) => {
      t.addEventListener('click', () => go(n));
      t.addEventListener('keydown', e => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); go(index + (e.key === 'ArrowRight' ? 1 : -1)); tabs[index].focus(); }
      });
    });
    viewer.addEventListener('mouseenter', () => { paused = true; restart(); });
    viewer.addEventListener('mouseleave', () => { paused = false; restart(); });
    viewer.addEventListener('focusin', () => { paused = true; restart(); });
    viewer.addEventListener('focusout', () => { paused = false; restart(); });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([e]) => { visible = e.isIntersecting; restart(); }, { threshold: 0.35 }).observe(viewer);
    }
    go(0);
  });
})();
