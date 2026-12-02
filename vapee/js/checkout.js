/* ==========================================================================
   VAPE HOUSE — Checkout page (/checkout)
   ========================================================================== */
(function () {
  const $ = (id) => document.getElementById(id);
  const money = (n) => '₹' + Number(n || 0).toLocaleString('en-IN');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const imgUrl = (s) => (!s ? '' : /^(https?:)?\//.test(s) ? s : '/' + s);
  const SHOP = window.VH_SHOP || {};
  const feeFor = (amount) => (+SHOP.freeDeliveryOver > 0 && amount >= +SHOP.freeDeliveryOver) ? 0 : Math.max(0, +SHOP.deliveryFee || 0);
  let coupon = null; // {code, discount, label} from the server
  const form = $('co-form');
  const Cart = window.VHCart;
  if (!Cart) return;

  /* keep cart lines in sync with the latest product data (name, price, image, stock) */
  function syncCart() {
    const items = Cart.items();
    let changed = false;
    items.forEach((it) => {
      const p = Cart.find(it.id);
      if (!p) return;
      ['name', 'price', 'image'].forEach((k) => { if (p[k] !== undefined && it[k] !== p[k]) { it[k] = p[k]; changed = true; } });
      if (p.inStock === false && !it.soldOut) { it.soldOut = true; changed = true; }
      if (p.inStock !== false && it.soldOut) { delete it.soldOut; changed = true; }
    });
    if (changed) { try { localStorage.setItem('vapehouse_cart', JSON.stringify(items)); } catch (e) {} }
    return items;
  }

  function render() {
    const items = syncCart();
    const done = !$('co-done').hidden;
    if (done) return;
    $('co-empty').hidden = items.length > 0;
    $('co-main').hidden = items.length === 0;
    if (!items.length) return;

    $('co-items').innerHTML = items.map((it, i) => `
      <div class="co-item${it.soldOut ? ' sold-out' : ''}">
        <a class="co-item-img" href="/products/${encodeURIComponent(it.id)}">${it.image ? `<img src="${esc(imgUrl(it.image))}" alt="">` : ''}</a>
        <div class="co-item-main">
          <a class="co-item-name" href="/products/${encodeURIComponent(it.id)}">${esc(it.name)}</a>
          <span class="co-item-meta">${it.color ? esc(it.color) + ' · ' : ''}${money(it.price)} each</span>
          ${it.soldOut ? '<span class="co-item-warn">Out of stock — please remove</span>' : ''}
        </div>
        <div class="co-qty" role="group" aria-label="Quantity">
          <button type="button" data-a="dec" data-i="${i}" aria-label="Decrease">−</button>
          <span>${it.quantity}</span>
          <button type="button" data-a="inc" data-i="${i}" aria-label="Increase">+</button>
        </div>
        <div class="co-item-total">${money(it.price * it.quantity)}</div>
        <button type="button" class="co-remove" data-a="rm" data-i="${i}" aria-label="Remove ${esc(it.name)}">✕</button>
      </div>`).join('');

    const count = items.reduce((n, it) => n + (+it.quantity || 1), 0);
    const sub = items.reduce((n, it) => n + it.price * it.quantity, 0);
    const disc = coupon ? Math.min(coupon.discount, sub) : 0;
    const fee = feeFor(sub - disc);
    $('co-count').textContent = count;
    $('co-subtotal').textContent = money(sub);
    $('co-discount-row').hidden = !coupon;
    if (coupon) { $('co-coupon-code').textContent = coupon.code; $('co-discount').textContent = '−' + money(disc); }
    $('co-delivery').textContent = fee ? money(fee) : 'Free';
    $('co-total').textContent = money(sub - disc + fee);
    const hint = $('co-free-hint');
    const gap = +SHOP.freeDeliveryOver > 0 ? +SHOP.freeDeliveryOver - (sub - disc) : 0;
    hint.hidden = !(fee > 0 && gap > 0);
    if (!hint.hidden) hint.textContent = 'Add ' + money(gap) + ' more for free delivery';
    $('co-coupon').hidden = !!coupon;
  }

  /* ---------- coupon ---------- */
  const couponMsg = $('co-coupon-msg');
  async function applyCoupon(code, quiet) {
    code = String(code || '').trim().toUpperCase();
    if (!code) return;
    const items = Cart.items();
    const btn = $('co-coupon').querySelector('button');
    btn.disabled = true; btn.textContent = '…';
    let r = null;
    try {
      const res = await fetch('/api/coupon.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ code, phone: form.phone.value, items: items.map((it) => ({ id: it.id, qty: +it.quantity || 1 })) }) });
      r = await res.json();
    } catch (e) { r = null; }
    btn.disabled = false; btn.textContent = 'Apply';
    if (!r || !r.ok) {
      coupon = null;
      if (!quiet) { couponMsg.textContent = (r && r.error) || 'Couldn’t check the coupon right now.'; couponMsg.className = 'co-coupon-msg err'; couponMsg.hidden = false; }
      render(); return;
    }
    coupon = { code: r.code, discount: r.discount, label: r.label };
    try { sessionStorage.setItem('vh_coupon', r.code); } catch (e) {}
    couponMsg.textContent = '✓ ' + r.label + ' — you save ' + money(r.discount);
    couponMsg.className = 'co-coupon-msg ok'; couponMsg.hidden = false;
    render();
  }
  $('co-coupon').addEventListener('submit', (e) => { e.preventDefault(); applyCoupon($('co-coupon-input').value); });
  $('co-coupon-remove').addEventListener('click', () => {
    coupon = null; couponMsg.hidden = true; $('co-coupon-input').value = '';
    try { sessionStorage.removeItem('vh_coupon'); } catch (e) {}
    render();
  });
  // cart changed → re-check the coupon (minimum order etc.)
  document.addEventListener('vh:cart', () => { if (coupon) applyCoupon(coupon.code, true); });

  $('co-items').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-a]'); if (!b) return;
    const i = +b.dataset.i;
    const it = Cart.items()[i]; if (!it) return;
    if (b.dataset.a === 'inc') Cart.setQty(i, (+it.quantity || 1) + 1);
    if (b.dataset.a === 'dec') Cart.setQty(i, (+it.quantity || 1) - 1);
    if (b.dataset.a === 'rm') Cart.remove(i);
  });
  document.addEventListener('vh:cart', render);

  /* ---------- place order ---------- */
  const errBox = $('co-error');
  function showError(msg, fieldName) {
    errBox.textContent = msg; errBox.hidden = false;
    form.querySelectorAll('.co-f.bad, .co-age.bad').forEach((x) => x.classList.remove('bad'));
    if (fieldName) {
      const el = form.querySelector('[name="' + fieldName + '"]');
      const wrap = el && el.closest('.co-f, .co-age');
      if (wrap) { wrap.classList.add('bad'); el.focus({ preventScroll: true }); wrap.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    }
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errBox.hidden = true;
    const items = Cart.items();
    if (!items.length) return;
    if (items.some((it) => it.soldOut)) { showError('Please remove out-of-stock items first.'); return; }
    const fd = new FormData(form);
    const v = (k) => String(fd.get(k) || '').trim();
    if (v('name').length < 2) return showError('Please enter your name.', 'name');
    if (v('phone').replace(/\D/g, '').length < 10) return showError('Please enter a valid 10-digit mobile number.', 'phone');
    if (v('address').length < 10) return showError('Please enter your full delivery address.', 'address');
    if (!v('area')) return showError('Please enter your area.', 'area');
    if (!fd.get('age_confirmed')) return showError('Please confirm you are 18 or older.', 'age_confirmed');

    const btn = $('co-place');
    btn.disabled = true; btn.firstChild.textContent = 'Placing order… ';
    let data = null;
    try {
      const res = await fetch('/api/order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
          items: items.map((it) => ({ id: it.id, color: it.color || '', qty: +it.quantity || 1 })),
          name: v('name'), phone: v('phone'), email: v('email'), address: v('address'), area: v('area'), notes: v('notes'),
          payment: v('payment'), age_confirmed: !!fd.get('age_confirmed'), website: v('website'), coupon: coupon ? coupon.code : ''
        })
      });
      try { data = await res.json(); } catch (err) { data = null; }
    } catch (err) { data = null; }
    btn.disabled = false; btn.firstChild.textContent = 'Place order';

    if (!data) return showError('We couldn’t place your order right now. Please try again, or message us on WhatsApp.');
    if (!data.ok) {
      if (data.errors && data.errors.coupon) { coupon = null; render(); couponMsg.textContent = data.errors.coupon; couponMsg.className = 'co-coupon-msg err'; couponMsg.hidden = false; }
      const map = { name: 'name', phone: 'phone', email: 'email', address: 'address', area: 'area', payment: 'payment', age: 'age_confirmed' };
      const firstKey = data.errors ? Object.keys(data.errors)[0] : null;
      return showError(data.error || 'Please check your details.', firstKey ? map[firstKey] : null);
    }

    // success
    Cart.clear();
    try { sessionStorage.removeItem('vh_coupon'); } catch (e) {}
    $('co-main').hidden = true; $('co-empty').hidden = true; $('co-done').hidden = false;
    $('co-step3').classList.add('on');
    $('co-done-no').textContent = '#' + data.order_no;
    $('co-done-total').textContent = money(data.total);
    if (data.whatsapp) { $('co-done-wa').href = data.whatsapp; $('co-done-wa').hidden = false; }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  /* ---------- account: prefill + login prompt ---------- */
  (async () => {
    const bar = $('co-account');
    let me = null;
    try {
      const r = await fetch('/api/account.php?action=me', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: '{}' });
      me = (await r.json()).customer || null;
    } catch (e) { me = null; }
    if (me) {
      bar.innerHTML = '<span>✓ Logged in as <b>' + esc(me.name) + '</b> — your order will appear in <a href="/account">My account</a>.</span>';
      const set = (n, v) => { if (v && !form[n].value) form[n].value = v; };
      set('name', me.name); set('phone', (me.phone || '').replace(/^\+91\s*/, '')); set('email', me.email); set('address', me.address); set('area', me.area);
    } else {
      bar.innerHTML = '<span>Have an account? <a href="/account?next=/checkout">Log in</a> for faster checkout and your personal coupons — or just continue as a guest.</span>';
    }
    bar.hidden = false;
    // a coupon copied from My account is applied automatically
    let saved = null; try { saved = sessionStorage.getItem('vh_coupon'); } catch (e) {}
    if (saved && Cart.items().length) { $('co-coupon-input').value = saved; applyCoupon(saved, true); }
  })();

  render();
})();
