/* ==========================================================================
   VAPE HOUSE — shared cart (every page)
   Items live in localStorage "vapehouse_cart": [{id, name, price, image, color, quantity}]
   The header cart icon opens /checkout. Prices are re-checked by the server
   when an order is placed.
   ========================================================================== */
(function () {
  const KEY = 'vapehouse_cart';
  const MAX_QTY = 20;
  const isCommercial = () => !(window.VH_SHOP && window.VH_SHOP.commercialEnabled === false);

  function read() {
    try { const c = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(c) ? c : []; } catch (e) { return []; }
  }
  function write(items) {
    try { localStorage.setItem(KEY, JSON.stringify(items)); } catch (e) { /* storage blocked */ }
    try { localStorage.removeItem('vapehouse_cart_count'); } catch (e) { /* legacy counter */ }
    refresh();
    document.dispatchEvent(new CustomEvent('vh:cart', { detail: items }));
  }
  function catalog() { return window.ALL_PRODUCTS_DATA || window.PRODUCTS_DATA || (typeof PRODUCTS_DATA !== 'undefined' ? PRODUCTS_DATA : []); }
  function find(id) { return catalog().find((p) => p.id === id || p.slug === id); }
  function count() { return read().reduce((n, i) => n + (+i.quantity || 1), 0); }

  function refresh() {
    if (!isCommercial()) {
      ['btn-cart-trigger', 'btn-cart-nav', 'cart-badge', 'cart-badge-count'].forEach((id) => {
        const el = document.getElementById(id);
        if (el && (id === 'cart-badge' || id === 'cart-badge-count')) el.hidden = true;
      });
      document.querySelectorAll('.card-cart-btn').forEach((b) => { b.hidden = true; });
      return;
    }
    const n = count();
    ['cart-badge-count', 'cart-badge'].forEach((id) => {
      const b = document.getElementById(id);
      if (b) { b.hidden = false; b.textContent = String(n); }
    });
  }

  function toast(msg) {
    let t = document.getElementById('vh-cart-toast');
    if (!t) {
      t = document.createElement('div');
      t.id = 'vh-cart-toast';
      t.className = 'vh-form-msg is-ok';
      t.setAttribute('role', 'status');
      document.body.appendChild(t);
    }
    t.innerHTML = '';
    t.append(document.createTextNode(msg + ' '));
    const a = document.createElement('a');
    a.href = '/checkout'; a.textContent = 'View cart →'; a.className = 'vh-toast-link';
    t.append(a);
    t.classList.add('is-on');
    clearTimeout(t._h);
    t._h = setTimeout(() => t.classList.remove('is-on'), 3500);
  }

  /** Add a product. `p` can be a product object or an id. Returns false if it can't be added. */
  function add(p, qty = 1, color = null, opts = {}) {
    if (!isCommercial() && !opts.simulate) return false;
    const prod = typeof p === 'string' ? (find(p) || { id: p }) : p;
    if (!prod || !prod.id) return false;
    if (prod.inStock === false) { toast('Sorry — ' + (prod.name || 'this product') + ' is out of stock.'); return false; }
    const items = read();
    const colour = color || (prod.colours && prod.colours[0] ? prod.colours[0].name : '');
    const i = items.findIndex((x) => x.id === prod.id && (x.color || '') === (colour || ''));
    if (i > -1) items[i].quantity = Math.min(MAX_QTY, (+items[i].quantity || 1) + qty);
    else items.push({ id: prod.id, name: prod.name || opts.name || prod.id, price: +prod.price || +opts.price || 0, image: prod.image || opts.image || '', color: colour, quantity: Math.min(MAX_QTY, qty) });
    write(items);
    if (!opts.silent) toast('Added ' + (qty > 1 ? qty + '× ' : '') + (prod.name || opts.name || 'item') + ' to your cart.');
    return true;
  }
  function setQty(index, qty) {
    const items = read();
    if (!items[index]) return;
    if (qty <= 0) items.splice(index, 1); else items[index].quantity = Math.min(MAX_QTY, qty);
    write(items);
  }
  function remove(index) { setQty(index, 0); }
  function clear() { write([]); }

  window.VHCart = { items: read, add, setQty, remove, clear, count, refresh, find };

  /* ---- header cart icon → checkout (replaces the old demo drawer) ---- */
  document.addEventListener('click', (e) => {
    const cartBtn = e.target.closest('#btn-cart-trigger, #btn-cart-nav');
    if (cartBtn) { e.preventDefault(); e.stopImmediatePropagation(); location.href = '/checkout'; return; }

    // Home page "Trending" cards are real products from PRODUCTS_DATA → add to cart & go to /checkout
    const homeCart = e.target.closest('#trending-products .card-cart-btn');
    if (homeCart) {
      e.preventDefault(); e.stopImmediatePropagation();
      if (!isCommercial()) return;
      const card = homeCart.closest('[data-slug]');
      const slug = (card && card.dataset.slug) || homeCart.dataset.slug;
      if (slug) {
        if (add(slug, 1, null, { silent: true })) {
          location.href = '/checkout';
        }
        return;
      }
      const catCard = homeCart.closest('[data-cat]');
      location.href = '/collections' + (catCard && catCard.dataset.cat ? '?category=' + encodeURIComponent(catCard.dataset.cat) : '');
    }
  }, true);

  window.addEventListener('storage', (e) => { if (e.key === KEY) refresh(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', refresh); else refresh();
  // other scripts may write their own badge text on load — settle on the real count
  window.addEventListener('load', () => setTimeout(refresh, 50));
})();
