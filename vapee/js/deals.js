/**
 * VAPE HOUSE - Offers & Deals Interactive Engine
 * Single DB catalog source (/api/products.php with ALL_PRODUCTS_DATA fallback).
 * Consistent equal-height card component + fixed object-fit:contain image stages.
 */

document.addEventListener('DOMContentLoaded', () => {
  initDealsPage();
});

function vhEsc(v) {
  return String(v == null ? '' : v)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function vhImg(src) {
  if (!src || typeof src !== 'string') return '/assets/pods.webp';
  const clean = src.trim();
  if (!clean) return '/assets/pods.webp';
  return /^(https?:)?\//.test(clean) ? clean : '/' + clean;
}

function vhDealsCommercial() {
  return !(window.VH_SHOP && window.VH_SHOP.commercialEnabled === false);
}

function vhProductSub(item) {
  if (item.tagline && String(item.tagline).trim()) return String(item.tagline).trim();
  if (item.specs && typeof item.specs === 'object') {
    const specPick =
      item.specs['Puff Count'] ||
      item.specs['Stated puff count'] ||
      item.specs['Pod Capacity'] ||
      item.specs['Coil Technology'] ||
      item.specs['coil'];
    if (specPick) return String(specPick).trim();
  }
  if (item.shortDescription && String(item.shortDescription).trim()) {
    return String(item.shortDescription).trim();
  }
  return item.categoryLabel || 'Catalog Item';
}

function pickDiverseItems(items, limit) {
  const picked = [];
  const seenNames = new Set();
  const normName = (p) => String(p.name || '').toLowerCase().replace(/[^a-z0-9]/g, '');

  // Pass 1: unique model names + balanced category mix
  const byCategory = {};
  items.forEach((p) => {
    const cat = p.category || 'other';
    if (!byCategory[cat]) byCategory[cat] = [];
    byCategory[cat].push(p);
  });
  const catOrder = Object.keys(byCategory);
  let round = 0;
  while (picked.length < limit && round < items.length) {
    let addedInRound = false;
    for (const c of catOrder) {
      if (picked.length >= limit) break;
      const candidate = byCategory[c][round];
      if (!candidate) continue;
      addedInRound = true;
      const key = normName(candidate);
      if (key && seenNames.has(key)) continue;
      if (key) seenNames.add(key);
      picked.push(candidate);
    }
    if (!addedInRound) break;
    round++;
  }

  // Pass 2: fill remainder if still fewer than limit
  if (picked.length < limit) {
    for (const p of items) {
      if (picked.length >= limit) break;
      if (!picked.some((x) => x.id === p.id)) {
        const key = normName(p);
        if (!key || !seenNames.has(key)) {
          if (key) seenNames.add(key);
          picked.push(p);
        }
      }
    }
  }
  return picked;
}

function clearRevealLocksOnDeals() {
  document.querySelectorAll('.vh-reveal').forEach((el) => {
    el.classList.add('vh-in');
  });
}

function applyDealsCms() {
  const cms = window.VH_SHOP && window.VH_SHOP.dealsCms;
  if (!cms) return;
  const setVis = (sel, show) => {
    const el = document.querySelector(sel);
    if (el) el.style.display = show === false ? 'none' : '';
  };
  setVis('#flash-deals-section', cms.showFlashDeals !== false);
  setVis('#bundle-deals-grid', cms.showBundles !== false);
  const bundleSec = document.getElementById('bundle-deals-grid')?.closest('section');
  if (bundleSec) bundleSec.style.display = cms.showBundles === false ? 'none' : '';
  const moreSec = document.getElementById('more-offers-grid')?.closest('section');
  if (moreSec) moreSec.style.display = cms.showMoreOffers === false ? 'none' : '';
  const nlSec = document.getElementById('deals-newsletter-form')?.closest('section');
  if (nlSec) nlSec.style.display = cms.showNewsletter === false ? 'none' : '';
  const benSec = document.querySelector('.vh-benefits')?.closest('section');
  if (benSec) benSec.style.display = cms.showBenefits === false ? 'none' : '';
  const cdBox = document.getElementById('deals-countdown-box') || document.getElementById('countdown-hours')?.closest('.flex');
  if (cdBox && cms.showCountdown === false) cdBox.style.display = 'none';

  const heroTitle = document.querySelector('h1[data-cms^="deals."]');
  if (heroTitle && cms.heroTitle && !location.search.includes('preview=draft')) heroTitle.textContent = cms.heroTitle;
  const heroSub = document.querySelector('p[data-cms^="deals.s1"]');
  if (heroSub && cms.heroSubtitle) heroSub.textContent = cms.heroSubtitle;
  const heroImg = document.querySelector('img[data-cms^="deals.s1"]');
  if (heroImg && cms.heroImage) heroImg.src = vhImg(cms.heroImage);

  if (cms.complianceNoticeEnabled && cms.complianceNoticeText) {
    const flash = document.getElementById('flash-deals-section');
    if (flash && !document.getElementById('vh-deals-cms-notice')) {
      const note = document.createElement('div');
      note.id = 'vh-deals-cms-notice';
      note.className = 'mb-5 rounded-xl border border-amber-400/30 bg-amber-500/10 px-4 py-3 text-xs font-semibold text-amber-200';
      note.textContent = cms.complianceNoticeText;
      flash.insertBefore(note, flash.firstChild);
    }
  }
}

async function initDealsPage() {
  applyDealsCms();
  const heroShopCta = document.querySelector('a[href$="#flash-deals-section"]');
  if (heroShopCta) {
    heroShopCta.addEventListener('click', (e) => {
      const target = document.getElementById('flash-deals-section');
      if (target) {
        e.preventDefault();
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (history.replaceState) {
          history.replaceState(null, '', location.pathname + location.search + '#flash-deals-section');
        }
      }
    });
  }

  let liveData = null;
  if (typeof window.VH_LOAD_CATALOG === 'function') {
    liveData = await window.VH_LOAD_CATALOG();
  }

  const allCatalog = (liveData && Array.isArray(liveData.allProducts))
    ? liveData.allProducts
    : ((typeof ALL_PRODUCTS_DATA !== 'undefined' && Array.isArray(ALL_PRODUCTS_DATA))
      ? ALL_PRODUCTS_DATA
      : ((typeof PRODUCTS_DATA !== 'undefined' && Array.isArray(PRODUCTS_DATA)) ? PRODUCTS_DATA : []));

  // Strict deduplication by lowercase id & slug
  const seenIds = new Set();
  const seenSlugs = new Set();
  const uniqueAll = allCatalog.filter((p) => {
    if (!p || !p.id) return false;
    const idKey = String(p.id).trim().toLowerCase();
    const slugKey = String(p.slug || p.id).trim().toLowerCase();
    if (seenIds.has(idKey) || seenSlugs.has(slugKey)) return false;
    seenIds.add(idKey);
    seenSlugs.add(slugKey);
    return true;
  });

  const listedProducts = uniqueAll.filter((p) => p.listed !== false && p.category !== 'bundles');
  const bundleProducts = uniqueAll.filter((p) => p.category === 'bundles');

  const withDiscountMeta = listedProducts.map((p) => {
    const orig = Number(p.originalPrice || 0);
    const price = Number(p.price || 0);
    const pct = (orig > price && price > 0) ? Math.round(100 - (price * 100) / orig) : 0;
    return {
      ...p,
      discountNumber: pct,
      discountLabel: pct > 0 ? `${pct}% OFF` : (p.discount || ''),
    };
  });

  const discountedOnly = withDiscountMeta.filter((p) => p.discountNumber > 0);
  const pool = discountedOnly.length >= 4 ? discountedOnly : withDiscountMeta;

  const flashItems = pickDiverseItems(pool, 4);
  const morePool = withDiscountMeta;
  const commercialOn = vhDealsCommercial();

  if (!commercialOn) {
    renderDealsComplianceNotice();
    freezeCountdownClock();
  } else {
    initCountdownTimer();
  }

  renderFlashDeals(flashItems, commercialOn);
  renderBundleDeals(bundleProducts, commercialOn);
  initMoreOffersFilter(morePool, commercialOn);
  initNewsletter();
  updateCartBadge();
  clearRevealLocksOnDeals();
}

function renderDealsComplianceNotice() {
  const slot = document.getElementById('deals-compliance-slot');
  if (!slot) return;
  slot.innerHTML = '';
}

function freezeCountdownClock() {
  const elLabel = document.getElementById('countdown-status-label');
  const elSub = document.getElementById('countdown-subnote');
  const elHours = document.getElementById('countdown-hours');
  const elMins = document.getElementById('countdown-minutes');
  const elSecs = document.getElementById('countdown-seconds');
  if (elLabel) elLabel.textContent = 'Paused';
  if (elSub) elSub.textContent = 'Promotional countdown paused.';
  if (elHours) elHours.textContent = '--';
  if (elMins) elMins.textContent = '--';
  if (elSecs) elSecs.textContent = '--';
}

function initCountdownTimer() {
  const elLabel = document.getElementById('countdown-status-label');
  const elSub = document.getElementById('countdown-subnote');
  const elHours = document.getElementById('countdown-hours');
  const elMins = document.getElementById('countdown-minutes');
  const elSecs = document.getElementById('countdown-seconds');
  if (!elHours || !elMins || !elSecs) return;

  if (elLabel) elLabel.textContent = 'Ends in';
  if (elSub) elSub.textContent = 'Limited-time featured deals.';

  const STORAGE_KEY = 'vapehouse_deal_end_time';
  let endTime = parseInt(localStorage.getItem(STORAGE_KEY) || '0', 10);
  if (!endTime || endTime < Date.now()) {
    endTime = Date.now() + (6 * 3600 + 24 * 60 + 15) * 1000;
    try { localStorage.setItem(STORAGE_KEY, String(endTime)); } catch (e) {}
  }

  function updateClock() {
    const now = Date.now();
    let diff = Math.max(0, Math.floor((endTime - now) / 1000));
    if (diff <= 0) {
      endTime = Date.now() + (6 * 3600 + 24 * 60 + 15) * 1000;
      try { localStorage.setItem(STORAGE_KEY, String(endTime)); } catch (e) {}
      diff = Math.floor((endTime - now) / 1000);
    }
    elHours.textContent = String(Math.floor(diff / 3600)).padStart(2, '0');
    elMins.textContent = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
    elSecs.textContent = String(diff % 60).padStart(2, '0');
  }

  updateClock();
  setInterval(updateClock, 1000);
}

/**
 * Shared equal-height product card component used across Flash & More grids.
 */
function renderDealCardHtml(item, opts) {
  const compact = Boolean(opts && opts.compact);
  const commercialOn = Boolean(opts && opts.commercialOn);
  const isWishlisted = checkIfWishlisted(item.id);
  const detailUrl = `/products/${encodeURIComponent(item.slug || item.id)}`;
  const priceNum = Number(item.price || 0);
  const origNum = Number(item.originalPrice || 0);
  const showOld = commercialOn && origNum > priceNum && priceNum > 0;
  const badgeTxt = commercialOn && item.discountLabel ? item.discountLabel : (item.categoryLabel || 'Catalog');
  const metaLine = [item.brand, item.categoryLabel].filter(Boolean).join(' · ') || 'Vape House';
  const subTxt = vhProductSub(item);
  const ratingVal = Number(item.rating || 4.8).toFixed(1);
  const revCount = item.reviewsCount ? `(${vhEsc(item.reviewsCount)})` : '';

  const priceHtml = priceNum > 0
    ? `<span class="vh-deal-price">₹${priceNum.toLocaleString('en-IN')}</span>${showOld ? `<span class="text-xs text-gray-400 line-through">₹${origNum.toLocaleString('en-IN')}</span>` : ''}`
    : `<span class="vh-deal-price text-sm">See Specs</span>`;

  const waNum = String((window.VH_SHOP && window.VH_SHOP.whatsapp) || '919876543210').replace(/\D/g, '') || '919876543210';
  const waHref = `https://wa.me/${waNum}?text=${encodeURIComponent(`Hi Vape House! I would like to buy: ${item.name} (₹${priceNum.toLocaleString('en-IN')})`)}`;

  let actionHtml = '';
  if (compact) {
    actionHtml = commercialOn
      ? `<div class="flex items-center gap-1.5 flex-shrink-0">
           <a href="${waHref}" target="_blank" rel="noopener noreferrer" class="w-9 h-9 rounded-full bg-[#181126] hover:bg-[#8B00FF] text-[#A3FF12] flex items-center justify-center shadow-sm transition-colors" title="Order via WhatsApp" aria-label="Buy ${vhEsc(item.name)} on WhatsApp">
             <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.997.545 2.012.83 2.801.83h.005c3.18 0 5.767-2.586 5.768-5.766 0-3.18-2.587-5.767-5.778-5.767zm0 10.428c-.808 0-1.6-.217-2.291-.627l-.164-.097-1.701.446.454-1.658-.107-.17c-.451-.718-.689-1.554-.688-2.41 0-2.43 1.977-4.407 4.412-4.407 2.434 0 4.412 1.977 4.412 4.407 0 2.43-1.978 4.409-4.412 4.409z"/></svg>
           </a>
           <button type="button" class="btn-add-flash-cart w-9 h-9 rounded-full bg-[#A3FF12] hover:bg-[#b2ff33] text-[#0B0D12] flex items-center justify-center shadow-sm transition-transform" data-id="${vhEsc(item.id)}" data-name="${vhEsc(item.name)}" data-price="${vhEsc(priceNum)}" title="Add to Cart" aria-label="Add ${vhEsc(item.name)} to cart">
             <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
           </button>
         </div>`
      : `<a href="${detailUrl}" class="text-xs font-bold text-[#8B00FF] hover:underline flex-shrink-0 whitespace-nowrap">Specs →</a>`;
  } else {
    actionHtml = commercialOn
      ? `<div class="space-y-2 w-full">
           <button type="button" class="btn-add-more-cart w-full bg-[#181C28] hover:bg-[#252B3B] text-white py-2.5 px-4 rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition-all shadow-sm cursor-pointer" data-id="${vhEsc(item.id)}" data-name="${vhEsc(item.name)}" data-price="${vhEsc(priceNum)}">
             <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
             <span>Add to Cart</span>
           </button>
           <a href="${waHref}" target="_blank" rel="noopener noreferrer" class="w-full bg-[#A3FF12] hover:bg-[#b2ff33] text-[#0B0D12] py-2.5 px-4 rounded-xl text-xs font-black flex items-center justify-center gap-2 transition-all shadow-sm">
             <span>Order on WhatsApp</span>
           </a>
         </div>`
      : `<a href="${detailUrl}" class="vh-deal-cta-btn">View Specifications →</a>`;
  }

  return `
    <article class="vh-deal-card${compact ? ' vh-deal-card--compact' : ''}" data-id="${vhEsc(item.id)}" data-discount="${vhEsc(item.discountNumber || 0)}">
      <div class="vh-deal-card-top">
        <span class="vh-deal-badge">${vhEsc(badgeTxt)}</span>
        <button type="button" class="btn-card-wishlist p-1 text-gray-400 hover:text-red-500 transition-colors flex-shrink-0" data-id="${vhEsc(item.id)}" title="Add to Wishlist" aria-label="Save ${vhEsc(item.name)} to wishlist">
          <svg class="w-4 h-4 ${isWishlisted ? 'text-red-500 fill-red-500' : 'fill-none'}" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
          </svg>
        </button>
      </div>

      <a href="${detailUrl}" class="vh-deal-media" aria-label="${vhEsc(item.name)}">
        <img src="${vhEsc(vhImg(item.image))}" alt="${vhEsc(item.name || 'Vape product')}" onerror="this.onerror=null;this.src='/assets/pods.webp';" />
      </a>

      <div class="vh-deal-body">
        <div class="vh-deal-meta">${vhEsc(metaLine)}</div>
        <a href="${detailUrl}" class="block" style="text-decoration:none;">
          <h3 class="vh-deal-title">${vhEsc(item.name || 'Unnamed Product')}</h3>
        </a>
        <div class="vh-deal-sub">${vhEsc(subTxt)}</div>
        ${compact ? '' : `
          <div class="vh-deal-rating">
            <svg class="w-3.5 h-3.5 text-amber-400 fill-current flex-shrink-0" viewBox="0 0 20 20">
              <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
            </svg>
            <span class="font-bold text-[#0B0D12]">${vhEsc(ratingVal)}</span>
            ${revCount ? `<span class="text-gray-400">${revCount}</span>` : ''}
          </div>`}

        <div class="vh-deal-footer">
          <div class="vh-deal-price-row">${priceHtml}</div>
          ${actionHtml}
        </div>
      </div>
    </article>`;
}

function renderFlashDeals(items, commercialOn) {
  const container = document.getElementById('flash-deals-grid');
  if (!container) return;
  if (!items.length) {
    container.innerHTML = '<div class="col-span-full rounded-2xl bg-white/10 border border-white/15 p-8 text-center text-sm text-gray-300">No featured products are currently published in the catalog.</div>';
    return;
  }

  container.innerHTML = items.map((item) => renderDealCardHtml(item, { compact: true, commercialOn })).join('');
  attachDealEvents();
}

function renderBundleDeals(bundles, commercialOn) {
  const container = document.getElementById('bundle-deals-grid');
  if (!container) return;
  if (!bundles.length) {
    container.innerHTML = '<div class="col-span-full rounded-2xl bg-white border border-gray-200 p-8 text-center text-sm text-gray-500">No kit bundles are currently published in the catalog.</div>';
    return;
  }

  container.innerHTML = bundles.map((b) => {
    const isWishlisted = checkIfWishlisted(b.id);
    const detailUrl = `/products/${encodeURIComponent(b.slug || b.id)}`;
    const priceNum = Number(b.price || 0);
    const origNum = Number(b.originalPrice || 0);
    const savings = Math.max(0, origNum - priceNum);
    const badgeTxt = commercialOn && savings > 0 ? `Save ₹${savings.toLocaleString('en-IN')}` : (b.brand || 'Kit Bundle');
    const showOld = commercialOn && origNum > priceNum && priceNum > 0;
    const subLine = b.tagline || b.shortDescription || 'Device + Pod kit configuration';

    return `
      <article class="vh-deal-card" data-id="${vhEsc(b.id)}">
        <div class="vh-deal-card-top">
          <span class="vh-deal-badge">${vhEsc(badgeTxt)}</span>
          <button type="button" class="btn-card-wishlist p-1 text-gray-400 hover:text-red-500 transition-colors flex-shrink-0" data-id="${vhEsc(b.id)}" title="Add to Wishlist" aria-label="Save ${vhEsc(b.name)} to wishlist">
            <svg class="w-4 h-4 ${isWishlisted ? 'text-red-500 fill-red-500' : 'fill-none'}" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
            </svg>
          </button>
        </div>

        <a href="${detailUrl}" class="vh-deal-bundle-body">
          <div class="vh-deal-bundle-media">
            <img src="${vhEsc(vhImg(b.image))}" alt="${vhEsc(b.name || 'Bundle kit')}" onerror="this.onerror=null;this.src='/assets/pods.webp';" />
          </div>

          <div class="flex-1 min-w-0">
            <div class="vh-deal-meta">${vhEsc([b.brand, 'Bundle Kit'].filter(Boolean).join(' · '))}</div>
            <h3 class="vh-deal-title" style="min-height:auto;-webkit-line-clamp:2;">${vhEsc(b.name || 'Bundle Kit')}</h3>
            <p class="vh-deal-sub" style="margin-top:0.3rem;">${vhEsc(subLine)}</p>
            <div class="vh-deal-price-row" style="margin-top:0.5rem;">
              <span class="vh-deal-price">₹${priceNum.toLocaleString('en-IN')}</span>
              ${showOld ? `<span class="text-xs text-gray-400 line-through">₹${origNum.toLocaleString('en-IN')}</span>` : ''}
            </div>
          </div>
        </a>

        <div class="vh-deal-footer">
          ${commercialOn ? `
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <button type="button" class="btn-add-bundle w-full bg-[#7E22CE] hover:bg-[#6b21a8] text-white py-2.5 px-4 rounded-xl text-xs font-bold flex items-center justify-center gap-2 shadow-sm transition-all cursor-pointer" data-id="${vhEsc(b.id)}" data-name="${vhEsc(b.name)}" data-price="${vhEsc(priceNum)}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                <span>Add to Cart</span>
              </button>
              <a href="https://wa.me/${vhEsc(String((window.VH_SHOP && window.VH_SHOP.whatsapp) || '919876543210').replace(/\D/g, '') || '919876543210')}?text=${encodeURIComponent(`Hi Vape House! I would like to buy ${b.name} (₹${priceNum.toLocaleString('en-IN')})`)}" target="_blank" rel="noopener noreferrer" class="w-full bg-[#A3FF12] hover:bg-[#b2ff33] text-[#0B0D12] py-2.5 px-4 rounded-xl text-xs font-black flex items-center justify-center gap-2 shadow-sm transition-all">
                <span>Buy on WhatsApp</span>
              </a>
            </div>` : `
            <a href="${detailUrl}" class="vh-deal-cta-btn">View Specifications →</a>`}
        </div>
      </article>`;
  }).join('');

  initBundleActions();
  attachDealEvents();
}

function initMoreOffersFilter(allItems, commercialOn) {
  const container = document.getElementById('more-offers-grid');
  const tabsWrap = document.getElementById('deals-filter-tabs');
  if (!container) return;

  const tabs = commercialOn
    ? [
        { key: 'all', label: 'All Deals' },
        { key: 'up-to-10', label: 'Up to 10%' },
        { key: '10-20', label: '10 – 20%' },
        { key: 'above-20', label: 'Above 20%' },
      ]
    : [
        { key: 'all', label: 'All Highlights' },
        { key: 'disposable', label: 'Disposable Vapes' },
        { key: 'reusable', label: 'Reusable Kits' },
        { key: 'pods-salts', label: 'Pods & Salts' },
      ];

  if (tabsWrap) {
    tabsWrap.innerHTML = tabs.map((t, idx) => `
      <button type="button" class="deal-filter-btn ${idx === 0 ? 'active bg-[#181126] text-white border-[#181126]' : 'bg-transparent hover:bg-gray-100 text-gray-700 border-gray-300'} px-4 py-2 rounded-full border transition-all shadow-sm" data-filter="${vhEsc(t.key)}">
        ${vhEsc(t.label)}
      </button>`).join('');
  }

  function renderMoreOffers(filtered) {
    if (!filtered.length) {
      container.innerHTML = '<div class="col-span-full bg-white rounded-2xl p-10 text-center border border-gray-200 text-sm text-gray-500">No items match this filter in the current catalog.</div>';
      return;
    }

    container.innerHTML = filtered.map((item) => renderDealCardHtml(item, { compact: false, commercialOn })).join('');
    attachDealEvents();
  }

  const initialItems = commercialOn
    ? pickDiverseItems(allItems.filter((i) => i.discountNumber > 0).length ? allItems.filter((i) => i.discountNumber > 0) : allItems, 8)
    : pickDiverseItems(allItems, 8);
  renderMoreOffers(initialItems);

  if (tabsWrap) {
    const filterButtons = tabsWrap.querySelectorAll('.deal-filter-btn');
    filterButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        filterButtons.forEach((b) => {
          b.classList.remove('active', 'bg-[#181126]', 'text-white', 'border-[#181126]');
          b.classList.add('bg-transparent', 'text-gray-700', 'border-gray-300');
        });
        btn.classList.add('active', 'bg-[#181126]', 'text-white', 'border-[#181126]');
        btn.classList.remove('bg-transparent', 'text-gray-700', 'border-gray-300');

        const f = btn.getAttribute('data-filter');
        let next = initialItems;
        if (commercialOn) {
          const base = allItems.filter((i) => i.discountNumber > 0);
          const pool = base.length ? base : allItems;
          if (f === 'up-to-10') next = pickDiverseItems(pool.filter((i) => i.discountNumber <= 10), 8);
          else if (f === '10-20') next = pickDiverseItems(pool.filter((i) => i.discountNumber >= 10 && i.discountNumber <= 20), 8);
          else if (f === 'above-20') next = pickDiverseItems(pool.filter((i) => i.discountNumber >= 20), 8);
          else next = pickDiverseItems(pool, 8);
        } else {
          if (f === 'disposable') next = pickDiverseItems(allItems.filter((i) => i.category === 'disposable'), 8);
          else if (f === 'reusable') next = pickDiverseItems(allItems.filter((i) => i.category === 'reusable'), 8);
          else if (f === 'pods-salts') next = pickDiverseItems(allItems.filter((i) => i.category === 'pods' || i.category === 'salts'), 8);
          else next = initialItems;
        }
        renderMoreOffers(next);
      });
    });
  }
}

function initBundleActions() {
  document.querySelectorAll('.btn-add-bundle').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      if (!vhDealsCommercial()) return;
      const name = btn.getAttribute('data-name');
      const price = parseInt(btn.getAttribute('data-price') || '4500', 10);
      incrementCart(btn.getAttribute('data-id'), name, price);

      const originalHTML = btn.innerHTML;
      btn.innerHTML = '<span>Added to Cart!</span>';
      btn.classList.add('bg-[#581C87]');
      setTimeout(() => {
        btn.innerHTML = originalHTML;
        btn.classList.remove('bg-[#581C87]');
      }, 1600);
    });
  });
}

function attachDealEvents() {
  document.querySelectorAll('.btn-add-flash-cart').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      if (!vhDealsCommercial()) return;
      const name = btn.getAttribute('data-name');
      const price = parseInt(btn.getAttribute('data-price') || '2500', 10);
      incrementCart(btn.getAttribute('data-id'), name, price);
      btn.classList.add('scale-125', 'bg-white');
      setTimeout(() => btn.classList.remove('scale-125', 'bg-white'), 300);
    };
  });

  document.querySelectorAll('.btn-add-more-cart').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      if (!vhDealsCommercial()) return;
      const name = btn.getAttribute('data-name');
      const price = parseInt(btn.getAttribute('data-price') || '2500', 10);
      incrementCart(btn.getAttribute('data-id'), name, price);
      const originalText = btn.innerHTML;
      btn.innerHTML = '<span>Added!</span>';
      setTimeout(() => { btn.innerHTML = originalText; }, 1400);
    };
  });

  document.querySelectorAll('.btn-card-wishlist').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      const id = btn.getAttribute('data-id');
      const isNowWishlisted = toggleWishlist(id);
      const svg = btn.querySelector('svg');
      if (!svg) return;
      if (isNowWishlisted) {
        svg.classList.add('text-red-500', 'fill-red-500');
        svg.classList.remove('fill-none');
      } else {
        svg.classList.remove('text-red-500', 'fill-red-500');
        svg.classList.add('fill-none');
      }
    };
  });
}

function initNewsletter() {
  const form = document.getElementById('deals-newsletter-form');
  if (!form) return;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = form.querySelector('input');
    const button = form.querySelector('button');
    if (!input || !input.value.trim()) return;
    try {
      await fetch('/api/subscribe.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: input.value.trim(), source: 'deals' }),
      });
    } catch (err) {}
    button.innerHTML = '<span>Subscribed!</span>';
    button.classList.add('bg-white', 'text-[#0B0D12]');
    input.value = '';
    setTimeout(() => {
      button.innerHTML = '<span>Subscribe</span>';
      button.classList.remove('bg-white', 'text-[#0B0D12]');
    }, 2500);
  });
}

function incrementCart(id, name, price) {
  if (!vhDealsCommercial()) return;
  if (window.VHCart) {
    const list = (typeof ALL_PRODUCTS_DATA !== 'undefined' && ALL_PRODUCTS_DATA) || (typeof PRODUCTS_DATA !== 'undefined' ? PRODUCTS_DATA : []);
    const p = list.find((x) => x.id === id);
    window.VHCart.add(p || id, 1, null, { name, price });
  }
}

function updateCartBadge() {
  if (window.VHCart) { window.VHCart.refresh(); }
}

function checkIfWishlisted(id) {
  try {
    const list = JSON.parse(localStorage.getItem('vapehouse_wishlist') || '[]');
    return Array.isArray(list) && list.includes(id);
  } catch (e) { return false; }
}

function toggleWishlist(id) {
  let list = [];
  try {
    list = JSON.parse(localStorage.getItem('vapehouse_wishlist') || '[]');
    if (!Array.isArray(list)) list = [];
  } catch (e) { list = []; }
  const exists = list.includes(id);
  if (exists) list = list.filter((item) => item !== id);
  else list.push(id);
  try { localStorage.setItem('vapehouse_wishlist', JSON.stringify(list)); } catch (e) {}
  return !exists;
}
