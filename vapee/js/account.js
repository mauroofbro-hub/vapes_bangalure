/* ==========================================================================
   VAPE HOUSE — Customer Account Portal (/account)
   ========================================================================== */
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const money = (n) => '₹' + Number(n || 0).toLocaleString('en-IN');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const imgUrl = (s) => (!s ? '' : /^(https?:)?\//.test(s) ? s : '/' + s);
  const isCommercial = () => !(window.VH_SHOP && window.VH_SHOP.commercialEnabled === false);

  let cachedCustomer = null;
  let cachedOrders = [];
  let cachedAddresses = [];
  let cachedNotifications = [];
  let orderStatusFilter = 'all';
  let orderQueryFilter = '';

  async function call(action, body) {
    try {
      const r = await fetch('/api/account.php?action=' + encodeURIComponent(action), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body || {})
      });
      const text = await r.text();
      try { return JSON.parse(text); } catch (parseErr) { return { ok: false, error: 'Account service is unavailable right now.' }; }
    } catch (e) {
      return { ok: false, error: 'Cannot reach the server right now. Please try again.' };
    }
  }

  function setHint(c) {
    try {
      if (c) localStorage.setItem('vh_customer_name', c.name);
      else localStorage.removeItem('vh_customer_name');
    } catch (e) {}
  }

  function formError(form, msg, field) {
    if (!form) return;
    const box = $('.co-error', form);
    if (box) { box.textContent = msg || ''; box.hidden = !msg; }
    $$('.co-f.bad, .co-age.bad', form).forEach((x) => x.classList.remove('bad'));
    if (field) {
      const el = form.querySelector('[name="' + field + '"]');
      const w = el && el.closest('.co-f, .co-age');
      if (w) { w.classList.add('bad'); el.focus(); }
    }
  }

  function busy(form, on, label) {
    const b = $('button[type=submit]', form);
    if (!b) return;
    if (on) { b.dataset.label = b.innerHTML; b.disabled = true; b.textContent = label || 'Please wait…'; }
    else { b.disabled = false; if (b.dataset.label) b.innerHTML = b.dataset.label; }
  }

  function flash(form, msg) {
    const b = $('button[type=submit]', form);
    if (!b) return;
    const t = b.innerHTML;
    b.textContent = msg;
    setTimeout(() => { if (!b.disabled) b.innerHTML = t; }, 1800);
  }

  function emptyStateHtml(title, subtitle, actionHtml = '') {
    return `
      <div class="ac-card ac-empty">
        <span class="ac-empty-icon">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
          </svg>
        </span>
        <b>${esc(title)}</b>
        <p>${esc(subtitle)}</p>
        ${actionHtml}
      </div>`;
  }

  function errorStateHtml(msg, retryAttr = '') {
    return `
      <div class="ac-card" role="alert">
        <p class="co-error" style="margin-top:0;">${esc(msg)}</p>
        ${retryAttr ? `<button type="button" class="ac-btn-ghost mt-3" ${retryAttr}>Retry</button>` : ''}
      </div>`;
  }

  function skeletonHtml(count = 2) {
    return Array.from({ length: count }, () => '<div class="ac-skeleton"></div>').join('');
  }

  /* ---------- Overview KPI cards (real authenticated counts) ---------- */
  function updateOverviewKpis() {
    const ordersEl = $('#ac-kpi-orders');
    const compEl = $('#ac-kpi-completed');
    const addrEl = $('#ac-kpi-addresses');
    const notifEl = $('#ac-kpi-notifications');
    if (ordersEl) ordersEl.textContent = String(cachedOrders.length);
    if (compEl) compEl.textContent = String(cachedOrders.filter((o) => o.status === 'delivered').length);
    if (addrEl) addrEl.textContent = String(cachedAddresses.length);
    if (notifEl) {
      const unread = cachedNotifications.filter((n) => !n.read).length;
      notifEl.textContent = unread > 0 ? `${unread} unread` : String(cachedNotifications.length);
    }
  }

  /* ---------- Pane Navigation + Collapsible Mobile Sidebar ---------- */
  function collapseMobileNav() {
    const toggle = $('#ac-mobile-nav-toggle');
    const nav = $('#ac-sidebar-nav');
    if (toggle && nav) {
      nav.classList.add('is-collapsed');
      toggle.setAttribute('aria-expanded', 'false');
    }
  }

  function openPane(paneName) {
    let activeLabel = '';
    $$('.ac-nav button[data-pane]').forEach((btn) => {
      const match = btn.dataset.pane === paneName;
      btn.classList.toggle('on', match);
      btn.setAttribute('aria-selected', match ? 'true' : 'false');
      if (match) {
        const span = btn.querySelector('span');
        activeLabel = span ? span.textContent.trim() : btn.textContent.trim();
      }
    });
    $$('.ac-pane').forEach((p) => { p.hidden = p.dataset.pane !== paneName; });
    const mobLabel = $('#ac-mobile-active-label');
    if (mobLabel && activeLabel) mobLabel.textContent = activeLabel;
    collapseMobileNav();
  }

  const mobileNavToggle = $('#ac-mobile-nav-toggle');
  if (mobileNavToggle) {
    mobileNavToggle.addEventListener('click', () => {
      const nav = $('#ac-sidebar-nav');
      if (!nav) return;
      const expanded = nav.classList.toggle('is-collapsed') === false;
      mobileNavToggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    });
  }

  $$('.ac-nav button[data-pane]').forEach((b) => b.addEventListener('click', () => openPane(b.dataset.pane)));
  document.addEventListener('click', (e) => {
    const jump = e.target.closest('[data-jump-pane]');
    if (jump) openPane(jump.getAttribute('data-jump-pane'));
  });

  /* ---------- Auth / Dashboard Views ---------- */
  function showAuth() {
    $('#ac-loading').hidden = true;
    $('#ac-dash').hidden = true;
    $('#ac-auth').hidden = false;
    $('#ac-title').textContent = 'My Account';
    $('#ac-sub').textContent = 'Sign in or register an account to manage profile details, order tracking, wishlist, and settings.';
    const meta = $('#ac-welcome-meta');
    if (meta) meta.hidden = true;
    const demoHint = $('#ac-demo-hint');
    if (demoHint) demoHint.hidden = true;
    if (location.hash === '#register') switchTab('register');
  }

  function populateProfileForm(c) {
    const p = $('#ac-profile');
    if (!p) return;
    p.name.value = c.name || '';
    p.phone.value = (c.phone || '').replace(/^\+91\s*/, '');
    p.email.value = c.email || '';
    setProfileEditMode(false);
  }

  function setProfileEditMode(editing) {
    const p = $('#ac-profile');
    const editBtn = $('#ac-profile-edit-btn');
    const actions = $('#ac-profile-actions');
    const pill = $('#ac-profile-state');
    if (!p) return;
    p.name.readOnly = !editing;
    p.phone.readOnly = !editing;
    if (editBtn) editBtn.hidden = editing;
    if (actions) actions.hidden = !editing;
    if (pill) {
      pill.classList.remove('is-dirty', 'is-saved');
      pill.textContent = editing ? 'Editing' : 'Up to date';
    }
    if (!editing) formError(p, '');
  }

  function showDash(c) {
    cachedCustomer = c;
    $('#ac-loading').hidden = true;
    $('#ac-auth').hidden = true;
    $('#ac-dash').hidden = false;

    const firstName = String(c.name || 'Customer').trim().split(/\s+/)[0];
    $('#ac-title').textContent = 'Welcome back, ' + firstName;
    $('#ac-sub').textContent = 'Review your recent activity, profile information, and security settings.';
    const meta = $('#ac-welcome-meta');
    const chip = $('#ac-member-chip');
    if (meta && chip) { chip.textContent = c.email || 'Active account'; meta.hidden = false; }

    $('#ac-name').textContent = c.name || '';
    $('#ac-email').textContent = c.email || '';
    $('#ac-avatar').textContent = (String(c.name || 'V').trim()[0] || 'V').toUpperCase();

    const pill = $('#ac-demo-pill');
    if (pill) pill.hidden = true;
    const dashNote = $('#ac-dash-demo-note');
    if (dashNote) dashNote.hidden = true;

    populateProfileForm(c);
    renderProfileDefaultAddress();

    loadOrders();
    loadCoupons();
    loadAddresses();
    loadNotifications();
    loadSettings();
    renderWishlist();
  }

  function switchTab(tab) {
    $$('.ac-tabs button').forEach((b) => {
      const on = b.dataset.tab === tab;
      b.classList.toggle('on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    $('#ac-login').hidden = tab !== 'login';
    $('#ac-register').hidden = tab !== 'register';
  }
  $$('.ac-tabs button').forEach((b) => b.addEventListener('click', () => switchTab(b.dataset.tab)));

  /* ---------- Connected Order Timeline ---------- */
  const TRACK_STEPS = [
    {
      key: 'new',
      label: 'Order Placed',
      icon: '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>',
    },
    {
      key: 'confirmed',
      label: 'Confirmed',
      icon: '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>',
    },
    {
      key: 'out_for_delivery',
      label: 'Out for Delivery',
      icon: '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1"/></svg>',
    },
    {
      key: 'delivered',
      label: 'Delivered',
      icon: '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    }
  ];

  function findProductMeta(item) {
    const src = (typeof ALL_PRODUCTS_DATA !== 'undefined' && Array.isArray(ALL_PRODUCTS_DATA))
      ? ALL_PRODUCTS_DATA
      : ((typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) ? PRODUCTS_DATA : []);
    if (!src.length) return null;
    const pid = String(item.product_id || '').trim().toLowerCase();
    const pname = String(item.name || '').trim().toLowerCase();
    return src.find((p) =>
      (pid && (String(p.id || '').toLowerCase() === pid || String(p.slug || '').toLowerCase() === pid)) ||
      (pname && String(p.name || '').toLowerCase() === pname)
    ) || null;
  }

  function renderTrackingBar(status) {
    if (status === 'cancelled') {
      return `
        <div class="ac-track-cancelled">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          <span>Order cancelled — recorded in your historical order log.</span>
        </div>`;
    }
    const idx = TRACK_STEPS.findIndex((s) => s.key === status);
    const activeIdx = idx >= 0 ? idx : 0;
    return `<div class="ac-track" aria-label="Order milestone timeline">${TRACK_STEPS.map((s, i) => {
      const cls = i < activeIdx ? 'done' : (i === activeIdx ? 'current' : '');
      return `<div class="ac-track-step ${cls}"><span class="ac-track-dot">${s.icon}</span><span class="ac-track-lbl">${esc(s.label)}</span></div>`;
    }).join('')}</div>`;
  }

  function renderOrderItem(i) {
    const meta = findProductMeta(i);
    const src = i.image || (meta && meta.image) || '';
    const href = meta ? `/products/${encodeURIComponent(meta.slug || meta.id)}` : (i.product_id ? `/products/${encodeURIComponent(i.product_id)}` : '/collections');
    return `
      <a class="ac-oi ac-oi-link" href="${esc(href)}">
        <span class="ac-oi-thumb">${src ? `<img src="${esc(imgUrl(src))}" alt="${esc(i.name)}" onerror="this.onerror=null;this.src='/assets/pods.webp';">` : ''}</span>
        <span class="ac-oi-name">${esc(i.name)}<small>${i.color ? esc(i.color) + ' · ' : ''}${money(i.unit_price)} × ${+i.qty}</small></span>
        <span class="ac-oi-right"><b>${money(i.line_total)}</b><small class="ac-oi-view">View details →</small></span>
      </a>`;
  }

  function renderOrderCard(o) {
    const dest = [o.area, o.address].filter(Boolean).join(' · ');
    return `
      <article class="ac-card ac-order">
        <div class="ac-order-top">
          <div>
            <b>#${esc(o.order_no)}</b>
            <small>${esc(o.created_at)} · ${esc(o.payment_method)}${dest ? ' · ' + esc(dest) : ''}</small>
          </div>
          <span class="ac-status st-${esc(o.status)}">${esc(o.status_label)}</span>
        </div>
        ${renderTrackingBar(o.status)}
        <div class="ac-order-items">${(o.items || []).map((it) => renderOrderItem(it)).join('')}</div>
        <div class="ac-order-foot">
          <span>${+o.discount ? `Coupon ${esc(o.coupon_code)}: −${money(o.discount)}` : (+o.delivery_fee ? `Delivery: ${money(o.delivery_fee)}` : 'Standard delivery')}</span>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <button type="button" class="ac-btn-ghost" data-track-order="${esc(o.order_no)}">Track order →</button>
            <b>Total ${money(o.total)}</b>
          </div>
        </div>
      </article>`;
  }

  function renderOrdersList() {
    const box = $('#ac-orders');
    if (!box) return;
    if (!cachedOrders.length) {
      box.innerHTML = emptyStateHtml(
        'No orders yet',
        'Recorded orders linked to your account will appear here with milestone timelines.',
        '<a href="/collections" class="ac-btn-ghost mt-2">Browse catalog →</a>'
      );
      return;
    }
    const q = orderQueryFilter.trim().toLowerCase();
    const list = cachedOrders.filter((o) => {
      if (orderStatusFilter === 'active' && !['new', 'confirmed', 'out_for_delivery'].includes(o.status)) return false;
      if (orderStatusFilter === 'delivered' && o.status !== 'delivered') return false;
      if (orderStatusFilter === 'cancelled' && o.status !== 'cancelled') return false;
      if (q) {
        const itemsText = (o.items || []).map((i) => i.name || '').join(' ');
        const hay = `${o.order_no || ''} ${o.status_label || ''} ${o.area || ''} ${itemsText}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
    if (!list.length) {
      box.innerHTML = emptyStateHtml(
        'No matching orders',
        'No records match your current search or status filter.',
        '<button type="button" id="ac-orders-reset-filter" class="ac-btn-ghost mt-2">Reset filters</button>'
      );
      const resetBtn = $('#ac-orders-reset-filter');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          orderStatusFilter = 'all';
          orderQueryFilter = '';
          const inp = $('#ac-order-filter');
          if (inp) inp.value = '';
          $$('.ac-status-pills button').forEach((x) => x.classList.toggle('on', x.dataset.status === 'all'));
          renderOrdersList();
        });
      }
      return;
    }
    box.innerHTML = list.map(renderOrderCard).join('');
  }

  function renderOrderHistory() {
    const box = $('#ac-history');
    if (!box) return;
    const delivered = cachedOrders.filter((o) => o.status === 'delivered');
    const cancelled = cachedOrders.filter((o) => o.status === 'cancelled');
    const past = cachedOrders.filter((o) => o.status === 'delivered' || o.status === 'cancelled');
    const statsHtml = `
      <div class="ac-history-stats">
        <div class="ac-stat-card"><small>Total recorded orders</small><b>${cachedOrders.length}</b></div>
        <div class="ac-stat-card"><small>Completed</small><b>${delivered.length}</b></div>
        <div class="ac-stat-card"><small>Cancelled</small><b>${cancelled.length}</b></div>
      </div>`;
    if (!past.length) {
      box.innerHTML = statsHtml + emptyStateHtml('No completed or cancelled orders yet', 'Completed and cancelled historical orders appear here automatically.');
      return;
    }
    box.innerHTML = statsHtml + '<div class="ac-orders">' + past.map(renderOrderCard).join('') + '</div>';
  }

  function renderOrderTracking(queryNo) {
    const sel = $('#ac-track-select');
    const inp = $('#ac-track-input');
    const out = $('#ac-track-result');
    if (!out) return;

    if (sel) {
      const currentVal = queryNo || sel.value || (cachedOrders[0] ? cachedOrders[0].order_no : '');
      sel.innerHTML = cachedOrders.length
        ? cachedOrders.map((o) => `<option value="${esc(o.order_no)}">#${esc(o.order_no)} — ${esc(o.status_label)}</option>`).join('')
        : '<option value="">No orders recorded</option>';
      if (currentVal && cachedOrders.some((o) => o.order_no.toLowerCase() === currentVal.toLowerCase())) {
        const matched = cachedOrders.find((o) => o.order_no.toLowerCase() === currentVal.toLowerCase());
        sel.value = matched.order_no;
      }
    }

    if (!cachedOrders.length) {
      out.innerHTML = emptyStateHtml('No orders available to track', 'Orders recorded on your account appear here with step-by-step milestone history.');
      return;
    }

    const needle = String(queryNo || (sel && sel.value) || cachedOrders[0].order_no).trim().replace(/^#/, '');
    if (inp && queryNo) inp.value = needle;
    const ord = cachedOrders.find((o) => o.order_no.toLowerCase() === needle.toLowerCase());
    if (!ord) {
      out.innerHTML = `<p class="co-error">Order #${esc(needle)} was not found in your account. Check the reference number or choose from the dropdown.</p>`;
      return;
    }

    out.innerHTML = `
      <div class="ac-track-detail">
        <div class="ac-order-top">
          <div><b>Order #${esc(ord.order_no)}</b><small>Recorded ${esc(ord.created_at)}</small></div>
          <span class="ac-status st-${esc(ord.status)}">${esc(ord.status_label)}</span>
        </div>
        ${renderTrackingBar(ord.status)}
        <div class="ac-track-meta">
          <span><b>Destination:</b> ${esc([ord.area, ord.address].filter(Boolean).join(', ') || 'Bangalore')}</span>
          <span><b>Payment:</b> ${esc(ord.payment_method)}</span>
          ${ord.eta ? `<span><b>Milestone:</b> ${esc(ord.eta)}</span>` : ''}
        </div>
        ${ord.tracking_note ? `<p class="ac-small" style="color:#0F172A;font-weight:600;">${esc(ord.tracking_note)}</p>` : ''}
        <div class="ac-order-items">${(ord.items || []).map((it) => renderOrderItem(it)).join('')}</div>
      </div>`;
  }

  function renderProfileOrdersSummary() {
    const box = $('#ac-profile-orders');
    if (!box) return;
    if (!cachedOrders.length) {
      box.innerHTML = '<h3 class="ac-h">Recent order activity</h3><p class="ac-small mt-1">You have no recorded orders on this account yet.</p>';
      return;
    }
    const recent = cachedOrders.slice(0, 2);
    box.innerHTML = `
      <div class="ac-prof-head">
        <div>
          <h3 class="ac-h">Recent order activity</h3>
          <p class="ac-small">${cachedOrders.length} recorded order${cachedOrders.length === 1 ? '' : 's'} linked to your profile.</p>
        </div>
        <button type="button" class="ac-btn-ghost" data-jump-pane="orders">View all orders →</button>
      </div>
      <div class="ac-orders mt-3">
        ${recent.map((o) => `
          <div class="p-4 rounded-xl border border-gray-200 bg-slate-50/70 space-y-3">
            <div class="ac-order-top">
              <div><b>#${esc(o.order_no)}</b><small>${esc(o.created_at)} · ${money(o.total)}</small></div>
              <span class="ac-status st-${esc(o.status)}">${esc(o.status_label)}</span>
            </div>
            ${renderTrackingBar(o.status)}
          </div>`).join('')}
      </div>`;
  }

  function renderProfileDefaultAddress() {
    const preview = $('#ac-profile-addr-preview');
    if (!preview) return;
    const def = cachedAddresses.find((a) => a.is_default) || cachedAddresses[0];
    if (def) {
      preview.innerHTML = `
        <div>
          <div class="flex items-center gap-2">
            <b>${esc(def.label || 'Default')}</b>
            <span class="ac-tag">Default</span>
          </div>
          <div class="mt-1 text-xs text-gray-600">${esc(def.name)} · ${esc(def.phone)}</div>
          <div class="mt-0.5 font-medium text-[#0F172A]">${esc(def.address)}${def.area ? ', ' + esc(def.area) : ''}${def.pincode ? ' — ' + esc(def.pincode) : ''}</div>
        </div>`;
    } else if (cachedCustomer && (cachedCustomer.address || cachedCustomer.area)) {
      preview.innerHTML = `
        <div>
          <b>Primary Address</b>
          <div class="mt-1 font-medium text-[#0F172A]">${esc([cachedCustomer.address, cachedCustomer.area].filter(Boolean).join(', '))}</div>
        </div>`;
    } else {
      preview.innerHTML = '<span class="ac-small">No default address saved yet. Add one in Saved Addresses.</span>';
    }
  }

  async function loadOrders() {
    const box = $('#ac-orders');
    if (box) box.innerHTML = skeletonHtml(2);
    const r = await call('orders');
    if (!r.ok) {
      if (box) box.innerHTML = errorStateHtml(r.error, 'data-retry-orders');
      const pBox = $('#ac-profile-orders');
      if (pBox) pBox.innerHTML = '<h3 class="ac-h">Recent order activity</h3><p class="co-error mt-2">' + esc(r.error) + '</p>';
      return;
    }
    cachedOrders = Array.isArray(r.orders) ? r.orders : [];
    updateOverviewKpis();
    renderOrdersList();
    renderOrderHistory();
    renderOrderTracking();
    renderProfileOrdersSummary();
  }

  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-retry-orders]')) { loadOrders(); return; }
    if (e.target.closest('[data-retry-addresses]')) { loadAddresses(); return; }
    if (e.target.closest('[data-retry-notifications]')) { loadNotifications(); return; }
    const btn = e.target.closest('[data-track-order]');
    if (!btn) return;
    const ordNo = btn.getAttribute('data-track-order');
    openPane('tracking');
    renderOrderTracking(ordNo);
  });

  const trackForm = $('#ac-track-form');
  if (trackForm) {
    trackForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const inp = $('#ac-track-input');
      const sel = $('#ac-track-select');
      renderOrderTracking((inp && inp.value.trim()) || (sel && sel.value) || '');
    });
  }
  const trackSel = $('#ac-track-select');
  if (trackSel) {
    trackSel.addEventListener('change', () => {
      const inp = $('#ac-track-input');
      if (inp) inp.value = trackSel.value;
      renderOrderTracking(trackSel.value);
    });
  }

  const orderFilterInput = $('#ac-order-filter');
  if (orderFilterInput) {
    orderFilterInput.addEventListener('input', (e) => {
      orderQueryFilter = e.target.value || '';
      renderOrdersList();
    });
  }
  $$('.ac-status-pills button').forEach((b) => {
    b.addEventListener('click', () => {
      $$('.ac-status-pills button').forEach((x) => x.classList.toggle('on', x === b));
      orderStatusFilter = b.dataset.status || 'all';
      renderOrdersList();
    });
  });

  /* ---------- Saved Addresses ---------- */
  function renderAddresses(requiresMigration) {
    const box = $('#ac-addresses-list');
    if (!box) return;
    if (!cachedAddresses.length) {
      box.innerHTML = `<div style="grid-column:1/-1;">${emptyStateHtml('No saved addresses yet', 'Use the form below to save your first delivery address.')}</div>`;
      return;
    }
    box.innerHTML = cachedAddresses.map((a) => `
      <div class="ac-addr-card ${a.is_default ? 'is-default' : ''}">
        <div class="ac-addr-top">
          <b>${esc(a.label || 'Address')}</b>
          ${a.is_default ? '<span class="ac-tag">Default</span>' : ''}
        </div>
        <div class="font-semibold text-[#0F172A]">${esc(a.name)} · ${esc(a.phone)}</div>
        <div>${esc(a.address)}</div>
        <div>${esc(a.area)}${a.pincode ? ' — ' + esc(a.pincode) : ''}</div>
        ${!requiresMigration ? `
          <div class="ac-addr-actions">
            ${!a.is_default ? `<button type="button" class="ac-btn-ghost" data-addr-default="${esc(a.id)}">Set default</button>` : ''}
            <button type="button" class="ac-btn-danger" data-addr-delete="${esc(a.id)}">Remove</button>
          </div>` : ''}
      </div>`).join('');
  }

  async function loadAddresses() {
    const box = $('#ac-addresses-list');
    if (!box) return;
    box.innerHTML = `<div style="grid-column:1/-1;">${skeletonHtml(1)}</div>`;
    const r = await call('addresses', { op: 'list' });
    if (!r.ok) {
      box.innerHTML = `<div style="grid-column:1/-1;">${errorStateHtml(r.error, 'data-retry-addresses')}</div>`;
      return;
    }
    cachedAddresses = Array.isArray(r.addresses) ? r.addresses : [];
    updateOverviewKpis();
    renderAddresses(!!r.requires_db_migration);
    renderProfileDefaultAddress();
    const addrForm = $('#ac-addr-form');
    if (addrForm) addrForm.hidden = !!r.requires_db_migration;
  }

  const addrForm = $('#ac-addr-form');
  if (addrForm) {
    addrForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      busy(addrForm, true, 'Adding…');
      const r = await call('addresses', {
        op: 'add',
        label: addrForm.label.value.trim(),
        name: addrForm.name.value.trim(),
        phone: addrForm.phone.value.trim(),
        pincode: addrForm.pincode.value.trim(),
        address: addrForm.address.value.trim(),
        area: addrForm.area.value.trim(),
        is_default: addrForm.is_default.checked,
      });
      busy(addrForm, false);
      if (!r.ok) return formError(addrForm, r.error, r.errors ? Object.keys(r.errors)[0] : null);
      formError(addrForm, '');
      addrForm.reset();
      cachedAddresses = r.addresses || [];
      if (r.customer) cachedCustomer = r.customer;
      updateOverviewKpis();
      renderAddresses(false);
      renderProfileDefaultAddress();
      flash(addrForm, 'Address added ✓');
    });
  }

  const addrListBox = $('#ac-addresses-list');
  if (addrListBox) {
    addrListBox.addEventListener('click', async (e) => {
      const defBtn = e.target.closest('[data-addr-default]');
      const delBtn = e.target.closest('[data-addr-delete]');
      if (defBtn) {
        const r = await call('addresses', { op: 'default', id: defBtn.dataset.addrDefault });
        if (r.ok) {
          cachedAddresses = r.addresses || [];
          if (r.customer) cachedCustomer = r.customer;
          updateOverviewKpis();
          renderAddresses(false);
          renderProfileDefaultAddress();
        }
      } else if (delBtn) {
        const r = await call('addresses', { op: 'delete', id: delBtn.dataset.addrDelete });
        if (r.ok) {
          cachedAddresses = r.addresses || [];
          if (r.customer) cachedCustomer = r.customer;
          updateOverviewKpis();
          renderAddresses(false);
          renderProfileDefaultAddress();
        }
      }
    });
  }

  /* ---------- Wishlist (Single DB Catalog Source) ---------- */
  function renderWishlist() {
    const box = $('#ac-wishlist-grid');
    const clearBtn = $('#ac-wishlist-clear');
    if (!box) return;
    let items = [];
    try {
      const ids = JSON.parse(localStorage.getItem('vapehouse_wishlist') || '[]');
      const src = (typeof ALL_PRODUCTS_DATA !== 'undefined' && Array.isArray(ALL_PRODUCTS_DATA))
        ? ALL_PRODUCTS_DATA
        : ((typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) ? PRODUCTS_DATA : []);
      if (Array.isArray(ids)) {
        items = ids.map((id) => src.find((p) => p.id === id)).filter(Boolean);
      }
    } catch (e) { items = []; }

    if (clearBtn) clearBtn.hidden = items.length === 0;
    if (!items.length) {
      box.innerHTML = `<div style="grid-column:1/-1;">${emptyStateHtml('Your wishlist is empty', 'Saved items appear here so you can compare specifications later.', '<a href="/collections" class="ac-btn-ghost mt-2">Explore catalog →</a>')}</div>`;
      return;
    }
    box.innerHTML = items.map((item) => `
      <div class="ac-wish-card">
        <a href="/products/${encodeURIComponent(item.slug || item.id)}" class="ac-wish-icon">${item.image ? `<img src="${esc(imgUrl(item.image))}" alt="${esc(item.name)}" onerror="this.onerror=null;this.src='/assets/pods.webp';">` : '★'}</a>
        <div style="flex:1;min-width:0;">
          <a href="/products/${encodeURIComponent(item.slug || item.id)}" class="block text-sm font-bold text-[#0F172A] truncate hover:text-[#7C3AED]">${esc(item.name)}</a>
          <small class="block text-xs text-gray-500 truncate">${esc([item.brand, item.categoryLabel].filter(Boolean).join(' · '))}</small>
          <span class="text-xs font-extrabold text-[#3F6212]">${money(item.price)}</span>
        </div>
        <button type="button" class="ac-btn-danger" data-wish-remove="${esc(item.id)}">Remove</button>
      </div>`).join('');
  }

  const wishBox = $('#ac-wishlist-grid');
  if (wishBox) {
    wishBox.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-wish-remove]');
      if (!btn) return;
      const id = btn.dataset.wishRemove;
      try {
        const ids = JSON.parse(localStorage.getItem('vapehouse_wishlist') || '[]').filter((x) => x !== id);
        localStorage.setItem('vapehouse_wishlist', JSON.stringify(ids));
      } catch (err) {}
      renderWishlist();
    });
  }
  const wishClear = $('#ac-wishlist-clear');
  if (wishClear) {
    wishClear.addEventListener('click', () => {
      try { localStorage.setItem('vapehouse_wishlist', '[]'); } catch (err) {}
      renderWishlist();
    });
  }

  /* ---------- Notifications ---------- */
  function renderNotifications(requiresMigration) {
    const box = $('#ac-notifications-list');
    const badge = $('#ac-notif-badge');
    const readAllBtn = $('#ac-notif-read-all');
    if (!box) return;
    const unread = cachedNotifications.filter((n) => !n.read).length;
    if (badge) { badge.textContent = String(unread); badge.hidden = unread === 0; }
    if (readAllBtn) readAllBtn.hidden = cachedNotifications.length === 0 || unread === 0;

    if (!cachedNotifications.length) {
      box.innerHTML = emptyStateHtml('No notifications', requiresMigration ? 'Notification storage requires database setup.' : 'You are all caught up.');
      return;
    }
    box.innerHTML = cachedNotifications.map((n) => `
      <div class="ac-notif-item ${n.read ? '' : 'unread'}">
        <div style="min-width:0;">
          <b class="block text-[#0F172A]">${esc(n.title)}</b>
          <p class="ac-small mt-0.5">${esc(n.message)}</p>
          <small class="text-[11px] text-gray-400">${esc(n.time)}</small>
        </div>
        ${!n.read ? `<button type="button" class="ac-btn-ghost flex-shrink-0" data-notif-read="${esc(n.id)}">Mark read</button>` : '<span class="text-xs text-gray-400 font-semibold flex-shrink-0">Read</span>'}
      </div>`).join('');
  }

  async function loadNotifications() {
    const box = $('#ac-notifications-list');
    if (!box) return;
    box.innerHTML = skeletonHtml(2);
    const r = await call('notifications', { op: 'list' });
    if (!r.ok) { box.innerHTML = errorStateHtml(r.error, 'data-retry-notifications'); return; }
    cachedNotifications = Array.isArray(r.notifications) ? r.notifications : [];
    updateOverviewKpis();
    renderNotifications(!!r.requires_db_migration);
  }

  const notifList = $('#ac-notifications-list');
  if (notifList) {
    notifList.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-notif-read]');
      if (!btn) return;
      const r = await call('notifications', { op: 'read', id: btn.dataset.notifRead });
      if (r.ok) {
        cachedNotifications = r.notifications || [];
        updateOverviewKpis();
        renderNotifications(false);
      }
    });
  }
  const readAllBtn = $('#ac-notif-read-all');
  if (readAllBtn) {
    readAllBtn.addEventListener('click', async () => {
      const r = await call('notifications', { op: 'read_all' });
      if (r.ok) {
        cachedNotifications = r.notifications || [];
        updateOverviewKpis();
        renderNotifications(false);
      }
    });
  }

  /* ---------- Account Settings ---------- */
  async function loadSettings() {
    const form = $('#ac-settings-form');
    if (!form) return;
    const r = await call('settings', { op: 'get' });
    if (!r.ok || !r.settings) return;
    form.preferred_city.value = r.settings.preferred_city || 'Bangalore';
    form.inapp_order_alerts.checked = !!r.settings.inapp_order_alerts;
    form.inapp_security_alerts.checked = !!r.settings.inapp_security_alerts;
    form.email_digest_sim.checked = !!r.settings.email_digest_sim;
    const submitBtn = $('button[type=submit]', form);
    if (submitBtn) submitBtn.disabled = !!r.requires_db_migration;
    if (r.requires_db_migration) {
      formError(form, 'Account settings persistence requires database tables.');
    }
  }
  const settingsForm = $('#ac-settings-form');
  if (settingsForm) {
    settingsForm.addEventListener('change', () => {
      const pill = $('#ac-settings-state');
      if (pill) { pill.textContent = 'Unsaved changes'; pill.classList.add('is-dirty'); pill.classList.remove('is-saved'); }
    });
    settingsForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      busy(settingsForm, true, 'Saving…');
      const r = await call('settings', {
        op: 'save',
        preferred_city: settingsForm.preferred_city.value,
        inapp_order_alerts: settingsForm.inapp_order_alerts.checked,
        inapp_security_alerts: settingsForm.inapp_security_alerts.checked,
        email_digest_sim: settingsForm.email_digest_sim.checked,
      });
      busy(settingsForm, false);
      if (!r.ok) return formError(settingsForm, r.error);
      formError(settingsForm, '');
      const pill = $('#ac-settings-state');
      if (pill) { pill.textContent = 'Saved ✓'; pill.classList.remove('is-dirty'); pill.classList.add('is-saved'); }
      flash(settingsForm, 'Saved ✓');
    });
  }

  /* ---------- Coupons ---------- */
  async function loadCoupons() {
    const box = $('#ac-coupons');
    const noticeBox = $('#ac-coupons-notice');
    if (!box) return;
    const commercialOn = isCommercial();
    if (noticeBox) {
      noticeBox.innerHTML = commercialOn
        ? ''
        : `<div class="ac-notice-bar">
             <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
             <span>Promotional coupons are currently paused.</span>
           </div>`;
    }
    const r = await call('coupons');
    if (!r.ok) { box.innerHTML = errorStateHtml(r.error); return; }
    if (!r.coupons.length) {
      box.innerHTML = emptyStateHtml('No vouchers on file', 'Account-linked vouchers will appear here when issued.');
      return;
    }
    box.innerHTML = r.coupons.map((c) => `
      <div class="ac-coupon${c.personal ? ' personal' : ''}">
        <div class="ac-coupon-main">
          ${c.personal ? '<span class="ac-tag">Account voucher</span>' : ''}
          <b>${esc(c.label)}</b>
          ${c.description ? `<small>${esc(c.description)}</small>` : ''}
          ${c.expires ? `<small>Valid until ${esc(c.expires)}</small>` : ''}
        </div>
        ${commercialOn
          ? `<button type="button" class="ac-code" data-code="${esc(c.code)}" title="Copy code">${esc(c.code)}<span>Copy</span></button>`
          : `<div class="ac-code" style="opacity:0.65;cursor:default;">${esc(c.code)}<span>Unavailable</span></div>`}
      </div>`).join('');
  }
  const couponsBox = $('#ac-coupons');
  if (couponsBox) {
    couponsBox.addEventListener('click', async (e) => {
      if (!isCommercial()) return;
      const b = e.target.closest('button.ac-code'); if (!b) return;
      try { await navigator.clipboard.writeText(b.dataset.code); } catch (err) {}
      try { sessionStorage.setItem('vh_coupon', b.dataset.code); } catch (err) {}
      b.querySelector('span').textContent = 'Copied ✓';
      setTimeout(() => { b.querySelector('span').textContent = 'Copy'; }, 1800);
    });
  }

  /* ---------- Password Visibility Toggle ---------- */
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-pw-toggle]');
    if (!toggle) return;
    const wrap = toggle.closest('.ac-pw-wrap');
    const input = wrap && wrap.querySelector('input');
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
  });

  /* ---------- Auth & Profile Forms ---------- */
  $('#ac-login').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    if (!f.email.value.trim() || !f.password.value) {
      return formError(f, 'Please enter your email and password.', !f.email.value.trim() ? 'email' : 'password');
    }
    busy(f, true, 'Signing in…');
    const r = await call('login', { email: f.email.value.trim(), password: f.password.value });
    busy(f, false);
    if (!r.ok) return formError(f, r.error);
    setHint(r.customer); f.reset(); afterLogin(r.customer);
  });

  $('#ac-register').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    busy(f, true, 'Creating account…');
    const r = await call('register', {
      name: f.name.value.trim(),
      phone: f.phone.value.trim(),
      email: f.email.value.trim(),
      password: f.password.value,
      age_confirmed: f.age_confirmed.checked,
      website: f.website.value,
    });
    busy(f, false);
    if (!r.ok) return formError(f, r.error, r.errors ? Object.keys(r.errors)[0] : null);
    setHint(r.customer); f.reset(); afterLogin(r.customer);
  });

  const profileForm = $('#ac-profile');
  if (profileForm) {
    $('#ac-profile-edit-btn')?.addEventListener('click', () => {
      setProfileEditMode(true);
      profileForm.name.focus();
    });
    $('#ac-profile-cancel-btn')?.addEventListener('click', () => {
      if (cachedCustomer) populateProfileForm(cachedCustomer);
      else setProfileEditMode(false);
    });
    profileForm.addEventListener('input', () => {
      if (profileForm.name.readOnly) return;
      const pill = $('#ac-profile-state');
      if (pill) { pill.textContent = 'Unsaved changes'; pill.classList.add('is-dirty'); pill.classList.remove('is-saved'); }
    });
    profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (profileForm.name.readOnly) { setProfileEditMode(true); return; }
      const nameVal = profileForm.name.value.trim();
      const phoneVal = profileForm.phone.value.trim();
      if (nameVal.length < 2) return formError(profileForm, 'Please enter your full name.', 'name');
      if (phoneVal.replace(/\D/g, '').length < 10) return formError(profileForm, 'Please enter a valid 10-digit mobile number.', 'phone');
      busy(profileForm, true, 'Saving…');
      const r = await call('update', { name: nameVal, phone: phoneVal });
      busy(profileForm, false);
      if (!r.ok) return formError(profileForm, r.error, r.errors ? Object.keys(r.errors)[0] : null);
      cachedCustomer = r.customer;
      setHint(r.customer);
      populateProfileForm(r.customer);
      $('#ac-name').textContent = r.customer.name || '';
      $('#ac-avatar').textContent = (String(r.customer.name || 'V').trim()[0] || 'V').toUpperCase();
      $('#ac-title').textContent = 'Welcome back, ' + String(r.customer.name || 'Customer').trim().split(/\s+/)[0];
      const pill = $('#ac-profile-state');
      if (pill) { pill.textContent = 'Saved ✓'; pill.classList.add('is-saved'); pill.classList.remove('is-dirty'); }
    });
  }

  $('#ac-password').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    if (!f.current.value) return formError(f, 'Please enter your current password.', 'current');
    if (f.password.value.length < 8) return formError(f, 'New password must be at least 8 characters.', 'password');
    if (f.password_confirm && f.password.value !== f.password_confirm.value) {
      return formError(f, 'New passwords do not match.', 'password_confirm');
    }
    busy(f, true, 'Updating…');
    const r = await call('password', { current: f.current.value, password: f.password.value });
    busy(f, false);
    if (!r.ok) return formError(f, r.error, r.errors ? Object.keys(r.errors)[0] : null);
    formError(f, '');
    f.reset();
    flash(f, 'Password updated ✓');
    loadNotifications();
  });

  /* ---------- Logout Confirmation Modal ---------- */
  const logoutModal = $('#ac-logout-modal');
  const closeLogoutModal = () => { if (logoutModal) logoutModal.hidden = true; };
  $('#ac-logout').addEventListener('click', () => {
    if (!logoutModal) return;
    logoutModal.hidden = false;
    $('#ac-logout-cancel')?.focus();
  });
  $('#ac-logout-cancel')?.addEventListener('click', closeLogoutModal);
  logoutModal?.addEventListener('click', (e) => { if (e.target === logoutModal) closeLogoutModal(); });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && logoutModal && !logoutModal.hidden) closeLogoutModal();
  });
  $('#ac-logout-confirm')?.addEventListener('click', async () => {
    const btn = $('#ac-logout-confirm');
    if (btn) { btn.disabled = true; btn.textContent = 'Signing out…'; }
    await call('logout');
    setHint(null);
    location.href = '/account';
  });

  function afterLogin(c) {
    const next = new URLSearchParams(location.search).get('next');
    if (next && /^\/[a-z0-9\-/]*$/i.test(next)) { location.href = next; return; }
    showDash(c);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  /* ---------- Init ---------- */
  (async () => {
    if (typeof window.VH_LOAD_CATALOG === 'function') {
      await window.VH_LOAD_CATALOG();
    }
    const r = await call('me');
    if (r.ok && r.customer) {
      setHint(r.customer);
      showDash(r.customer);
    } else {
      setHint(null);
      showAuth();
      if (!r.ok && r.error) formError($('#ac-login'), r.error);
    }
  })();
})();
