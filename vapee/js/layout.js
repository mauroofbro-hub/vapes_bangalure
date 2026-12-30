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
  }, { threshold: 0.01, rootMargin: '60px 0px 60px 0px' });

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

// ---- Shared single-DB catalog loader (syncs window.PRODUCTS_DATA & window.ALL_PRODUCTS_DATA) ----
(function () {
  let pending = null;
  window.VH_LOAD_CATALOG = function () {
    if (pending) return pending;
    pending = fetch('/api/products.php', { credentials: 'same-origin', cache: 'no-store' })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        if (d && d.ok && Array.isArray(d.products) && Array.isArray(d.allProducts)) {
          if (typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) {
            PRODUCTS_DATA.splice(0, PRODUCTS_DATA.length, ...d.products);
            window.PRODUCTS_DATA = PRODUCTS_DATA;
          } else {
            window.PRODUCTS_DATA = d.products;
          }
          if (typeof ALL_PRODUCTS_DATA !== 'undefined' && Array.isArray(ALL_PRODUCTS_DATA)) {
            ALL_PRODUCTS_DATA.splice(0, ALL_PRODUCTS_DATA.length, ...d.allProducts);
            window.ALL_PRODUCTS_DATA = ALL_PRODUCTS_DATA;
          } else {
            window.ALL_PRODUCTS_DATA = d.allProducts;
          }
          window.VH_CATALOG_META = {
            categories: d.categories || {},
            bundles: Array.isArray(d.bundles) ? d.bundles : [],
            deals: Array.isArray(d.deals) ? d.deals : [],
          };
          return d;
        }
        return null;
      })
      .catch(() => null);
    return pending;
  };
})();

// ---- Sticky bottom-right WhatsApp + Back-to-Top dock (every page) ----
(function () {
  const S = window.VH_SHOP || {};
  const commercialOn = S.commercialEnabled !== false;
  const num = String(S.whatsapp || '919876543210').replace(/\D/g, '');
  const showWa = commercialOn && !!num;
  let dock = document.getElementById('floating-actions');
  const injected = !dock;
  if (injected) {
    dock = document.createElement('aside');
    dock.id = 'floating-actions';
    dock.className = 'floating-actions-dock';
    dock.setAttribute('aria-label', 'Quick Actions');
    dock.innerHTML =
      '<div class="floating-btn-item floating-top-item">' +
        '<button id="btn-back-to-top" class="btn-back-to-top" title="Back to Top" aria-label="Back to top of page">' +
          '<svg class="w-5 h-5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>' +
        '</button><span class="floating-btn-tooltip">Back to Top</span>' +
      '</div>' +
      (showWa
        ? '<div class="floating-btn-item">' +
            '<a id="btn-whatsapp" href="#" target="_blank" rel="noopener noreferrer" class="btn-whatsapp-float" title="Chat on WhatsApp" aria-label="Chat with us on WhatsApp">' +
              '<span class="whatsapp-radar-ring"></span>' +
              '<svg class="w-7 h-7 fill-current relative z-10" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86.173.086.275.072.376-.044.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.043.073.043.419-.101.824zm-3.423-14.416c-6.627 0-12 5.373-12 12 0 2.215.602 4.29 1.65 6.079l-1.758 6.425 6.577-1.725c1.714.936 3.682 1.471 5.77 1.471 6.627 0 12-5.373 12-12 0-6.627-5.373-12-12-12zm0 21.84c-1.921 0-3.702-.547-5.215-1.492l-.374-.234-3.873 1.016 1.034-3.774-.256-.407c-1.032-1.642-1.579-3.551-1.579-5.549 0-5.424 4.411-9.835 9.835-9.835 5.423 0 9.834 4.411 9.834 9.835 0 5.424-4.411 9.844-9.834 9.844z"/></svg>' +
            '</a><span class="floating-btn-tooltip">Chat on WhatsApp</span>' +
          '</div>'
        : '');
    document.body.appendChild(dock);

    const top = document.getElementById('btn-back-to-top');
    const toggle = () => {
      const vis = window.scrollY > 200;
      top.classList.toggle('is-visible', vis);
      top.closest('.floating-btn-item')?.classList.toggle('is-visible', vis);
    };
    window.addEventListener('scroll', toggle, { passive: true });
    toggle();
    top.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }
  const wa = document.getElementById('btn-whatsapp');
  if (wa) {
    if (showWa) {
      wa.href = 'https://wa.me/' + num + '?text=' + encodeURIComponent(S.whatsappMessage || 'Hi Vape House!');
      const item = wa.closest('.floating-btn-item');
      if (item) item.hidden = false;
      wa.style.display = '';
    } else {
      const item = wa.closest('.floating-btn-item');
      if (item) item.hidden = true;
      else wa.style.display = 'none';
    }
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

  // Sync top-right Header Email across all pages from VH_SHOP.headerEmail
  const emailAddr = window.VH_SHOP && typeof window.VH_SHOP.headerEmail === 'string' ? window.VH_SHOP.headerEmail.trim() : '';
  if (emailAddr) {
    const emailLink = document.getElementById('header-email-link');
    const emailText = document.getElementById('header-email-text');
    if (emailLink) emailLink.setAttribute('href', 'mailto:' + emailAddr);
    if (emailText) emailText.textContent = emailAddr;
  }

  // The home page wires remaining nav in app.js; do it here everywhere else.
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

  // Active link highlighting in mobile drawer based on current route
  if (drawer) {
    const p = location.pathname.replace(/\/+$/, '') || '/';
    drawer.querySelectorAll('a[href]').forEach((a) => {
      const href = (a.getAttribute('href') || '').split('?')[0].replace(/\/+$/, '') || '/';
      const active = href === '/' ? p === '/' : (p === href || p.startsWith(href + '/'));
      a.classList.toggle('text-[#A3FF12]', active);
      a.classList.toggle('font-bold', active);
      if (!active && !a.classList.contains('text-white/80')) {
        a.classList.add('text-white/80');
      }
    });
  }
})();

// ---- Universal Header Search Modal (subpages lacking #search-modal) + reveal fallback ----
(function () {
  const esc = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

  const btnSearch = document.getElementById('btn-search-trigger');
  if (btnSearch && !document.getElementById('search-modal')) {
    const modal = document.createElement('div');
    modal.id = 'search-modal';
    modal.className = 'hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-md flex items-start justify-center pt-20 px-4';
    modal.innerHTML =
      '<div class="w-full max-w-2xl bg-[#121620] border border-white/15 rounded-3xl p-5 sm:p-6 shadow-2xl space-y-4">' +
        '<div class="flex items-center justify-between gap-3">' +
          '<div class="relative flex-1">' +
            '<input id="search-input" type="search" placeholder="Search disposables, pod kits, brands, flavours..." autocomplete="off" class="w-full bg-white/5 border border-white/15 rounded-2xl px-4 py-3 text-sm text-white placeholder-white/40 focus:outline-none focus:border-[#A3FF12]" />' +
          '</div>' +
          '<button id="btn-close-search" type="button" class="p-2.5 rounded-xl bg-white/5 hover:bg-white/10 text-white/80 hover:text-white transition-colors" aria-label="Close search">' +
            '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>' +
          '</button>' +
        '</div>' +
        '<div id="search-results" class="hidden space-y-2 max-h-80 overflow-y-auto"></div>' +
      '</div>';
    document.body.appendChild(modal);

    const input = document.getElementById('search-input');
    const results = document.getElementById('search-results');
    const closeBtn = document.getElementById('btn-close-search');
    let loadingCatalog = false;

    const ensureCatalog = (cb) => {
      if (typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) { cb(); return; }
      if (loadingCatalog) return;
      loadingCatalog = true;
      const s = document.createElement('script');
      s.src = '/js/products-data.js';
      s.onload = () => { loadingCatalog = false; cb(); };
      s.onerror = () => { loadingCatalog = false; cb(); };
      document.head.appendChild(s);
    };

    const run = (qRaw) => {
      const q = (qRaw || '').trim().toLowerCase();
      if (!q) { results.classList.add('hidden'); results.innerHTML = ''; return; }
      const list = (typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) ? PRODUCTS_DATA : [];
      const matches = list.filter((p) => {
        const hay = `${p.name || ''} ${p.brand || ''} ${p.categoryLabel || ''} ${p.shortDescription || ''}`.toLowerCase();
        return hay.includes(q);
      }).slice(0, 8);
      results.classList.remove('hidden');
      if (!matches.length) {
        results.innerHTML = `<div class="text-xs text-gray-400 py-3 text-center">No products found for "${esc(qRaw.trim())}".</div>`;
        return;
      }
      results.innerHTML = matches.map((p) => `
        <a href="/products/${encodeURIComponent(p.slug)}" class="flex items-center gap-3 p-2.5 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 transition-colors">
          <img src="${esc(p.image || '')}" alt="${esc(p.name)}" class="w-10 h-10 object-contain rounded-lg bg-[#0B0D12] p-1 flex-shrink-0" />
          <div class="flex-grow min-w-0">
            <div class="text-sm font-bold text-white truncate">${esc(p.name)}</div>
            <div class="text-[11px] text-gray-400 truncate">${esc(p.brand || '')} • ${esc(p.categoryLabel || '')}</div>
          </div>
          <div class="text-xs font-extrabold text-[#A3FF12] flex-shrink-0">₹${Number(p.price || 0).toLocaleString('en-IN')}</div>
        </a>`).join('') + `<a href="/collections?q=${encodeURIComponent(qRaw.trim())}" class="block text-center text-xs font-bold text-[#A3FF12] hover:underline pt-1">View all in Collections →</a>`;
    };

    const closeModal = () => {
      modal.classList.add('hidden');
      document.body.style.overflow = '';
    };
    btnSearch.addEventListener('click', () => {
      modal.classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      ensureCatalog(() => { if (input && input.value.trim()) run(input.value); });
      setTimeout(() => input && input.focus(), 50);
    });
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
    if (input) {
      input.addEventListener('input', (e) => ensureCatalog(() => run(e.target.value)));
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && input.value.trim()) location.href = `/collections?q=${encodeURIComponent(input.value.trim())}`;
      });
    }
  }

  // Ensure scrolled/visible .vh-reveal elements never get stuck hidden
  const revealAll = () => {
    const vh = window.innerHeight || 900;
    document.querySelectorAll('.vh-reveal:not(.vh-in)').forEach((el) => {
      if (el.getBoundingClientRect().top < vh + 80) el.classList.add('vh-in');
    });
  };
  window.addEventListener('scroll', revealAll, { passive: true });
  setTimeout(revealAll, 120);

  // Maintenance mode banner/overlay (configured via Admin -> Settings; never blocks /admin)
  if (window.VH_SHOP && window.VH_SHOP.maintenanceMode === true && !location.pathname.startsWith('/admin')) {
    const ov = document.createElement('div');
    ov.id = 'vh-maintenance-overlay';
    ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:#0B0D12;color:#fff;display:flex;align-items:center;justify-content:center;padding:24px;text-align:center;font-family:inherit';
    ov.innerHTML = '<div style="max-width:480px;border:1px solid rgba(163,255,18,.3);border-radius:20px;padding:32px;background:#121620">'
      + '<div style="display:inline-block;padding:4px 12px;border-radius:999px;background:rgba(163,255,18,.15);color:#A3FF12;font-size:12px;font-weight:700;margin-bottom:14px">MAINTENANCE</div>'
      + '<h1 style="font-size:24px;font-weight:800;margin:0 0 10px">We’ll be right back</h1>'
      + '<p style="color:#CBD5E1;font-size:14px;line-height:1.6;margin:0"></p></div>';
    ov.querySelector('p').textContent = window.VH_SHOP.maintenanceMessage || 'Scheduled maintenance is in progress.';
    document.body.appendChild(ov);
    document.body.style.overflow = 'hidden';
  }
})();
