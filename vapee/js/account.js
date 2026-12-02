/* ==========================================================================
   VAPE HOUSE — customer account page (/account)
   ========================================================================== */
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const money = (n) => '₹' + Number(n || 0).toLocaleString('en-IN');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const imgUrl = (s) => (!s ? '' : /^(https?:)?\//.test(s) ? s : '/' + s);

  async function call(action, body) {
    try {
      const r = await fetch('/api/account.php?action=' + action, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body || {})
      });
      const text = await r.text();
      try { return JSON.parse(text); } catch (parseErr) { return { ok: false, error: 'Account service is unavailable right now.' }; }
    } catch (e) { return { ok: false, error: 'Can’t reach the server right now. Please try again.' }; }
  }
  function setHint(c) { try { if (c) localStorage.setItem('vh_customer_name', c.name); else localStorage.removeItem('vh_customer_name'); } catch (e) {} }

  function formError(form, msg, field) {
    const box = $('.co-error', form);
    box.textContent = msg || ''; box.hidden = !msg;
    $$('.co-f.bad, .co-age.bad', form).forEach((x) => x.classList.remove('bad'));
    if (field) { const el = form.querySelector('[name="' + field + '"]'); const w = el && el.closest('.co-f, .co-age'); if (w) { w.classList.add('bad'); el.focus(); } }
  }
  function busy(form, on, label) {
    const b = $('button[type=submit]', form);
    if (!b) return;
    if (on) { b.dataset.label = b.innerHTML; b.disabled = true; b.textContent = label || 'Please wait…'; }
    else { b.disabled = false; if (b.dataset.label) b.innerHTML = b.dataset.label; }
  }

  /* ---------- views ---------- */
  function showAuth() {
    $('#ac-loading').hidden = true; $('#ac-dash').hidden = true; $('#ac-auth').hidden = false;
    $('#ac-title').innerHTML = 'My <span class="text-[#A3FF12]">Account</span>';
    $('#ac-sub').textContent = 'Log in to track orders, save your address and use your personal coupons.';
    if (location.hash === '#register') switchTab('register');
  }
  function showDash(c) {
    $('#ac-loading').hidden = true; $('#ac-auth').hidden = true; $('#ac-dash').hidden = false;
    $('#ac-title').innerHTML = 'Hi, <span class="text-[#A3FF12]">' + esc(c.name.split(' ')[0]) + '</span>';
    $('#ac-sub').textContent = 'Your orders, coupons and saved details.';
    $('#ac-name').textContent = c.name; $('#ac-email').textContent = c.email;
    $('#ac-avatar').textContent = (c.name.trim()[0] || 'V').toUpperCase();
    const p = $('#ac-profile');
    p.name.value = c.name; p.phone.value = (c.phone || '').replace(/^\+91\s*/, ''); p.address.value = c.address || ''; p.area.value = c.area || '';
    loadOrders(); loadCoupons();
  }

  function switchTab(tab) {
    $$('.ac-tabs button').forEach((b) => { const on = b.dataset.tab === tab; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
    $('#ac-login').hidden = tab !== 'login'; $('#ac-register').hidden = tab !== 'register';
  }
  $$('.ac-tabs button').forEach((b) => b.addEventListener('click', () => switchTab(b.dataset.tab)));

  $$('.ac-nav button[data-pane]').forEach((b) => b.addEventListener('click', () => {
    $$('.ac-nav button[data-pane]').forEach((x) => x.classList.toggle('on', x === b));
    $$('.ac-pane').forEach((p) => { p.hidden = p.dataset.pane !== b.dataset.pane; });
  }));

  /* ---------- orders & tracking ---------- */
  const TRACK_STEPS = [
    { key: 'new', label: 'Order Placed' },
    { key: 'confirmed', label: 'Confirmed' },
    { key: 'out_for_delivery', label: 'Out for Delivery' },
    { key: 'delivered', label: 'Delivered' }
  ];
  let cachedOrders = [];
  let orderStatusFilter = 'all';
  let orderQueryFilter = '';

  function findProductMeta(item) {
    if (typeof PRODUCTS_DATA === 'undefined' || !Array.isArray(PRODUCTS_DATA)) return null;
    const pid = String(item.product_id || '').trim().toLowerCase();
    const pname = String(item.name || '').trim().toLowerCase();
    return PRODUCTS_DATA.find((p) =>
      (pid && (String(p.id || '').toLowerCase() === pid || String(p.slug || '').toLowerCase() === pid)) ||
      (pname && String(p.name || '').toLowerCase() === pname)
    ) || null;
  }

  function renderTrackingBar(status) {
    if (status === 'cancelled') {
      return '<div class="ac-track-cancelled">Order cancelled — contact support if you need help reordering.</div>';
    }
    const idx = TRACK_STEPS.findIndex((s) => s.key === status);
    const activeIdx = idx >= 0 ? idx : 0;
    return `<div class="ac-track" aria-label="Order tracking">${TRACK_STEPS.map((s, i) => {
      const cls = i < activeIdx ? 'done' : (i === activeIdx ? 'current' : '');
      return `<div class="ac-track-step ${cls}"><span class="ac-track-dot">${i <= activeIdx ? '✓' : (i + 1)}</span><span class="ac-track-lbl">${esc(s.label)}</span></div>`;
    }).join('')}</div>`;
  }

  function renderOrderItem(i) {
    const meta = findProductMeta(i);
    const src = i.image || (meta && meta.image) || '';
    const href = meta ? `/products/${encodeURIComponent(meta.slug)}` : (i.product_id ? `/products/${encodeURIComponent(i.product_id)}` : '/collections');
    return `
      <a class="ac-oi ac-oi-link" href="${esc(href)}">
        <span class="co-item-img">${src ? `<img src="${esc(imgUrl(src))}" alt="${esc(i.name)}">` : ''}</span>
        <span class="ac-oi-name">${esc(i.name)}<small>${i.color ? esc(i.color) + ' · ' : ''}${money(i.unit_price)} × ${+i.qty}</small></span>
        <span class="ac-oi-right"><b>${money(i.line_total)}</b><small class="ac-oi-view">View product →</small></span>
      </a>`;
  }

  function renderOrdersList() {
    const box = $('#ac-orders');
    if (!box) return;
    if (!cachedOrders.length) {
      box.innerHTML = '<div class="co-card ac-empty"><b>No orders yet</b><p>Orders you place with your account email or phone appear here.</p><a class="co-btn-lime" href="/collections">Start shopping →</a></div>';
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
      box.innerHTML = '<div class="co-card ac-empty"><b>No matching orders</b><p>Try clearing your search or status filter.</p></div>';
      return;
    }
    box.innerHTML = list.map((o) => {
      const dest = [o.area, o.address].filter(Boolean).join(' · ');
      return `
      <article class="co-card ac-order">
        <div class="ac-order-top">
          <div><b>#${esc(o.order_no)}</b><small>${esc(o.created_at)} · ${esc(o.payment_method)}${dest ? ' · ' + esc(dest) : ''}</small></div>
          <span class="ac-status st-${esc(o.status)}">${esc(o.status_label)}</span>
        </div>
        ${renderTrackingBar(o.status)}
        <div class="ac-order-items">${(o.items || []).map(renderOrderItem).join('')}</div>
        <div class="ac-order-foot">
          <span>${+o.discount ? `Coupon ${esc(o.coupon_code)}: −${money(o.discount)}` : (+o.delivery_fee ? `Delivery: ${money(o.delivery_fee)}` : 'Free delivery')}</span>
          <b>Total ${money(o.total)}</b>
        </div>
      </article>`;
    }).join('');
  }

  function renderProfileOrdersSummary() {
    const box = $('#ac-profile-orders');
    if (!box) return;
    if (!cachedOrders.length) {
      box.innerHTML = '<h2 class="ac-h">Order history &amp; products</h2><p class="ac-small">You haven’t placed any orders yet. Once you order, your live tracking and purchased products will appear here.</p><a class="co-btn-lime mt-3" href="/collections">Browse products →</a>';
      return;
    }
    const recent = cachedOrders.slice(0, 3);
    box.innerHTML = `
      <div class="ac-prof-head">
        <div>
          <h2 class="ac-h">Recent orders &amp; purchased products</h2>
          <p class="ac-small">${cachedOrders.length} order${cachedOrders.length === 1 ? '' : 's'} linked to your profile.</p>
        </div>
        <button type="button" class="co-btn-lime" id="ac-view-all-orders">View all &amp; track →</button>
      </div>
      <div class="ac-prof-list">
        ${recent.map((o) => `
          <div class="ac-prof-order">
            <div class="ac-order-top">
              <div><b>#${esc(o.order_no)}</b><small>${esc(o.created_at)}</small></div>
              <span class="ac-status st-${esc(o.status)}">${esc(o.status_label)}</span>
            </div>
            ${renderTrackingBar(o.status)}
            <div class="ac-order-items">${(o.items || []).map(renderOrderItem).join('')}</div>
          </div>
        `).join('')}
      </div>`;
    const btn = $('#ac-view-all-orders');
    if (btn) {
      btn.addEventListener('click', () => {
        const ordersTab = $('.ac-nav button[data-pane="orders"]');
        if (ordersTab) ordersTab.click();
      });
    }
  }

  async function loadOrders() {
    const box = $('#ac-orders');
    box.innerHTML = '<p class="ac-small">Loading your orders…</p>';
    const r = await call('orders');
    if (!r.ok) {
      box.innerHTML = '<p class="co-error">' + esc(r.error) + '</p>';
      const pBox = $('#ac-profile-orders');
      if (pBox) pBox.innerHTML = '<h2 class="ac-h">Order history &amp; products</h2><p class="ac-small">' + esc(r.error) + '</p>';
      return;
    }
    cachedOrders = Array.isArray(r.orders) ? r.orders : [];
    renderOrdersList();
    renderProfileOrdersSummary();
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

  /* ---------- coupons ---------- */
  async function loadCoupons() {
    const box = $('#ac-coupons');
    const r = await call('coupons');
    if (!r.ok) { box.innerHTML = '<p class="co-error">' + esc(r.error) + '</p>'; return; }
    if (!r.coupons.length) { box.innerHTML = '<div class="co-card ac-empty"><b>No coupons right now</b><p>Personal offers we create for you will show up here.</p></div>'; return; }
    box.innerHTML = r.coupons.map((c) => `
      <div class="ac-coupon${c.personal ? ' personal' : ''}">
        <div class="ac-coupon-main">
          ${c.personal ? '<span class="ac-tag">Just for you</span>' : ''}
          <b>${esc(c.label)}</b>
          ${c.description ? `<small>${esc(c.description)}</small>` : ''}
          ${c.expires ? `<small>Valid until ${esc(c.expires)}</small>` : ''}
        </div>
        <button type="button" class="ac-code" data-code="${esc(c.code)}" title="Copy code">${esc(c.code)}<span>Copy</span></button>
      </div>`).join('');
  }
  $('#ac-coupons').addEventListener('click', async (e) => {
    const b = e.target.closest('.ac-code'); if (!b) return;
    try { await navigator.clipboard.writeText(b.dataset.code); } catch (err) {}
    try { sessionStorage.setItem('vh_coupon', b.dataset.code); } catch (err) {}
    b.querySelector('span').textContent = 'Copied ✓';
    setTimeout(() => { b.querySelector('span').textContent = 'Copy'; }, 1800);
  });

  /* ---------- forms ---------- */
  $('#ac-login').addEventListener('submit', async (e) => {
    e.preventDefault(); const f = e.currentTarget;
    if (!f.email.value.trim() || !f.password.value) return formError(f, 'Please enter your email and password.', !f.email.value.trim() ? 'email' : 'password');
    busy(f, true, 'Logging in…');
    const r = await call('login', { email: f.email.value.trim(), password: f.password.value });
    busy(f, false);
    if (!r.ok) return formError(f, r.error);
    setHint(r.customer); f.reset(); afterLogin(r.customer);
  });
  $('#ac-register').addEventListener('submit', async (e) => {
    e.preventDefault(); const f = e.currentTarget;
    busy(f, true, 'Creating account…');
    const r = await call('register', { name: f.name.value.trim(), phone: f.phone.value.trim(), email: f.email.value.trim(), password: f.password.value, age_confirmed: f.age_confirmed.checked, website: f.website.value });
    busy(f, false);
    if (!r.ok) return formError(f, r.error, r.errors ? Object.keys(r.errors)[0] : null);
    setHint(r.customer); f.reset(); afterLogin(r.customer);
  });
  $('#ac-profile').addEventListener('submit', async (e) => {
    e.preventDefault(); const f = e.currentTarget;
    busy(f, true, 'Saving…');
    const r = await call('update', { name: f.name.value.trim(), phone: f.phone.value.trim(), address: f.address.value.trim(), area: f.area.value.trim() });
    busy(f, false);
    if (!r.ok) return formError(f, r.error, r.errors ? Object.keys(r.errors)[0] : null);
    formError(f, ''); setHint(r.customer);
    $('#ac-name').textContent = r.customer.name;
    flash(f, 'Saved ✓');
  });
  $('#ac-password').addEventListener('submit', async (e) => {
    e.preventDefault(); const f = e.currentTarget;
    busy(f, true, 'Saving…');
    const r = await call('password', { current: f.current.value, password: f.password.value });
    busy(f, false);
    if (!r.ok) return formError(f, r.error, r.errors ? Object.keys(r.errors)[0] : null);
    formError(f, ''); f.reset(); flash(f, 'Password changed ✓');
  });
  $('#ac-logout').addEventListener('click', async () => {
    await call('logout'); setHint(null); location.href = '/account';
  });

  function flash(form, msg) {
    const b = $('button[type=submit]', form); const t = b.innerHTML;
    b.textContent = msg; setTimeout(() => { b.innerHTML = t; }, 1800);
  }
  function afterLogin(c) {
    const next = new URLSearchParams(location.search).get('next');
    if (next && /^\/[a-z0-9\-/]*$/i.test(next)) { location.href = next; return; }
    showDash(c);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  /* ---------- start ---------- */
  (async () => {
    const r = await call('me');
    if (r.ok && r.customer) { setHint(r.customer); showDash(r.customer); }
    else { setHint(null); showAuth(); if (!r.ok && r.error) formError($('#ac-login'), r.error); }
  })();
})();
