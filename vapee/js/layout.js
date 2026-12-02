// Shared behaviour for every page: section entrance animations, mobile menu, city selector.

// ---- Section entrance animations ----
(function () {
  const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce || !('IntersectionObserver' in window)) return;

  const targets = new Set();
  const skip = (el) =>
    !el || el.matches('script, style, canvas, br') ||
    /^(absolute|fixed)$/.test(getComputedStyle(el).position) ||
    el.offsetHeight === 0;

  // Every content section on the page, plus the footer. The header stays put.
  document.querySelectorAll('body section, body main, body footer').forEach((section) => {
    // Parts of the home page already animate themselves (app.js) - leave those alone.
    if (section.querySelector('[class*="anim-reveal"], [class*="anim-entry"]')) return;
    if (section.matches('main') && section.querySelector('section')) return; // handled per inner section

    // 1) Blocks inside the section's main container (headings, text, banners...)
    const container =
      [...section.children].find((c) => /max-w-/.test(c.className) && !skip(c)) || section;
    [...container.children].forEach((block, i) => {
      if (skip(block)) return;
      block.style.setProperty('--vh-delay', Math.min(i, 4) * 90 + 'ms');
      targets.add(block);
    });

    // 2) Cards inside grids get a staggered cascade
    section.querySelectorAll('.grid').forEach((grid) => {
      if (grid.parentElement.closest('.grid')) return; // only outermost grids
      [...grid.children].forEach((card, i) => {
        if (skip(card)) return;
        card.style.setProperty('--vh-delay', (i % 6) * 80 + 'ms');
        targets.add(card);
      });
    });
  });

  const pending = new Set(targets);
  const reveal = (el) => {
    if (!pending.delete(el)) return;
    io.unobserve(el);
    el.classList.add('vh-in');
    // Hand the element back to its own styles (hover lifts etc.) once it has arrived.
    setTimeout(() => {
      el.classList.remove('vh-reveal', 'vh-in');
      el.style.removeProperty('--vh-delay');
    }, 1300);
  };

  const io = new IntersectionObserver((entries) => {
    entries.forEach((entry) => { if (entry.isIntersecting) reveal(entry.target); });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

  // Safety net: anything already scrolled past (fast scroll, anchor jumps) shows immediately.
  let ticking = false;
  const sweep = () => {
    ticking = false;
    pending.forEach((el) => { if (el.getBoundingClientRect().top < window.innerHeight) reveal(el); });
    if (!pending.size) window.removeEventListener('scroll', onScroll);
  };
  const onScroll = () => { if (!ticking) { ticking = true; requestAnimationFrame(sweep); } };
  window.addEventListener('scroll', onScroll, { passive: true });

  targets.forEach((el) => {
    el.classList.add('vh-reveal');
    io.observe(el);
  });
})();

// ---- Floating WhatsApp + back-to-top (every page) ----
(function () {
  const S = window.VH_SHOP || {};
  const num = String(S.whatsapp || '').replace(/\D/g, '');
  let dock = document.getElementById('floating-actions');
  const injected = !dock;
  if (injected) {
    dock = document.createElement('aside');
    dock.id = 'floating-actions';
    dock.className = 'floating-actions-dock';
    dock.setAttribute('aria-label', 'Quick Actions');
    dock.innerHTML =
      '<div class="floating-btn-item">' +
        '<button id="btn-back-to-top" class="btn-back-to-top" title="Back to Top" aria-label="Back to top of page">' +
          '<svg class="w-5 h-5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>' +
        '</button><span class="floating-btn-tooltip">Back to Top</span>' +
      '</div>' +
      '<div class="floating-btn-item">' +
        '<a id="btn-whatsapp" href="#" target="_blank" rel="noopener noreferrer" class="btn-whatsapp-float" title="Chat on WhatsApp" aria-label="Chat with us on WhatsApp">' +
          '<span class="whatsapp-radar-ring"></span>' +
          '<svg class="w-7 h-7 fill-current relative z-10" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86.173.086.275.072.376-.044.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.043.073.043.419-.101.824zm-3.423-14.416c-6.627 0-12 5.373-12 12 0 2.215.602 4.29 1.65 6.079l-1.758 6.425 6.577-1.725c1.714.936 3.682 1.471 5.77 1.471 6.627 0 12-5.373 12-12 0-6.627-5.373-12-12-12zm0 21.84c-1.921 0-3.702-.547-5.215-1.492l-.374-.234-3.873 1.016 1.034-3.774-.256-.407c-1.032-1.642-1.579-3.551-1.579-5.549 0-5.424 4.411-9.835 9.835-9.835 5.423 0 9.834 4.411 9.834 9.835 0 5.424-4.411 9.844-9.834 9.844z"/></svg>' +
        '</a><span class="floating-btn-tooltip">Chat with Us</span>' +
      '</div>';
    document.body.appendChild(dock);

    const top = document.getElementById('btn-back-to-top');
    const toggle = () => top.classList.toggle('is-visible', window.scrollY > 400);
    window.addEventListener('scroll', toggle, { passive: true });
    toggle();
    top.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }
  const wa = document.getElementById('btn-whatsapp');
  if (wa) {
    if (num) wa.href = 'https://wa.me/' + num + '?text=' + encodeURIComponent(S.whatsappMessage || 'Hi Vape House!');
    else wa.closest('.floating-btn-item').hidden = true;
  }
})();

// ---- Header: account icon → /account (lime dot when logged in) ----
(function () {
  const btns = document.querySelectorAll('header [title="My Account"], header [title="Account"]');
  let name = null;
  try { name = localStorage.getItem('vh_customer_name'); } catch (e) {}
  btns.forEach((b) => {
    b.addEventListener('click', (e) => { e.preventDefault(); location.href = '/account'; });
    if (name) { b.classList.add('is-logged-in'); b.title = 'My account (' + name + ')'; b.setAttribute('aria-label', 'My account, logged in as ' + name); }
    else b.setAttribute('aria-label', 'Log in or create an account');
  });
})();

// ---- Header: mobile menu + city selector ----
(function () {
  const toggle = document.getElementById('vh-menu-toggle');
  const drawer = document.getElementById('vh-mobile-nav');
  if (toggle && drawer) {
    toggle.addEventListener('click', () => {
      const open = drawer.classList.toggle('hidden') === false;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // The home page wires the city selector in app.js; do it here everywhere else.
  if (document.querySelector('script[src$="app.js"]')) return;
  const trigger = document.getElementById('city-selector-trigger');
  const menu = document.getElementById('city-selector-menu');
  const current = document.getElementById('city-current-name');
  if (!trigger || !menu) return;
  trigger.addEventListener('click', (e) => {
    e.stopPropagation();
    menu.classList.toggle('hidden');
  });
  menu.querySelectorAll('[data-city]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (current) current.textContent = btn.dataset.city;
      menu.classList.add('hidden');
    });
  });
  document.addEventListener('click', () => menu.classList.add('hidden'));
})();
