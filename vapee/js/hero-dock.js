/* ==========================================================================
   HERO → CATEGORY "BOTTLE DOCK" (home page, desktop only)
   As the page scrolls, the hero's middle bottle lifts off, flies down with a
   3D tilt/turn (layered for real thickness) and docks into the
   "Disposable Vapes" category card. Scrolling back up reverses it.
   ========================================================================== */
(function () {
  const desktop = window.matchMedia('(min-width: 1024px)');
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  const heroCard = document.querySelector('.hero-bottle-card.bottle-center');
  const heroImg = heroCard && heroCard.querySelector('.bottle-3d-img');
  const card = document.querySelector('#shop-catalog .category-glass-card[data-cat="disposable"]');
  if (!heroImg || !card) return;

  // ---- Landing slot inside the Disposable card ----
  const slot = document.createElement('div');
  slot.className = 'dock-slot';
  slot.setAttribute('aria-hidden', 'true');
  slot.innerHTML = '<span class="dock-pad"></span><img class="dock-bottle" alt="">';
  card.appendChild(slot);
  const dockImg = slot.querySelector('.dock-bottle');
  const pad = slot.querySelector('.dock-pad');

  // ---- Flying bottle: stacked image layers give it real depth when it turns ----
  const LAYERS = 8;
  const flyer = document.createElement('div');
  flyer.className = 'dock-flyer';
  flyer.setAttribute('aria-hidden', 'true');
  let layersHtml = '';
  for (let i = LAYERS - 1; i >= 0; i--) {
    // back layers are darker -> reads as the side/edge of the device
    const shade = i === 0 ? 1 : 0.22 + (LAYERS - i) * 0.05;
    layersHtml += `<img class="dock-layer${i === LAYERS - 1 ? ' is-back' : ''}" style="--z:${-i * 1.6}px;--shade:${shade}" alt="">`;
  }
  flyer.innerHTML = `<div class="dock-flyer-inner">${layersHtml}</div>`;
  document.body.appendChild(flyer);
  const inner = flyer.firstElementChild;
  const layers = [...flyer.querySelectorAll('img')];

  const syncSrc = () => {
    const src = heroImg.currentSrc || heroImg.src;
    layers.forEach((l) => { if (l.src !== src) l.src = src; });
    if (dockImg.src !== src) dockImg.src = src;
  };
  syncSrc();

  // ---- helpers ----
  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  const lerp = (a, b, t) => a + (b - a) * t;
  const easeInOutCubic = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
  const easeInOutSine = (t) => -(Math.cos(Math.PI * t) - 1) / 2;

  // The visible picture inside an <img> using object-fit: contain
  function drawnRect(img) {
    const r = img.getBoundingClientRect();
    const nw = img.naturalWidth || 1, nh = img.naturalHeight || 1;
    const scale = Math.min(r.width / nw, r.height / nh);
    const w = nw * scale, h = nh * scale;
    return { x: r.left + (r.width - w) / 2, y: r.top + (r.height - h) / 2, w, h };
  }

  // Scroll distance over which the flight happens: from the top of the page
  // until the card's landing slot sits a little below the middle of the screen.
  let endScroll = 1;
  function measure() {
    const r = slot.getBoundingClientRect();
    const slotCenterDoc = r.top + window.scrollY + r.height / 2;
    endScroll = Math.max(200, slotCenterDoc - window.innerHeight * 0.58);
  }

  let enabled = false;
  let current = 0;      // smoothed progress (what you see)
  let state = '';       // 'home' | 'flying' | 'docked'
  let rafId = 0;

  function setState(next) {
    if (state === next) return;
    const prev = state;
    state = next;
    heroCard.classList.toggle('dock-away', next !== 'home');
    flyer.classList.toggle('is-on', next === 'flying');
    dockImg.classList.toggle('is-on', next === 'docked');
    if (next === 'docked' && prev === 'flying') {
      card.classList.remove('dock-landed');
      void card.offsetWidth; // restart the landing animation
      card.classList.add('dock-landed');
    }
    if (next !== 'docked') card.classList.remove('dock-landed');
  }

  function render() {
    const s = Math.sin(Math.PI * current); // 0 at both ends, 1 mid-flight
    pad.style.opacity = String(clamp((current - 0.55) / 0.45, 0, 1));

    if (current <= 0.004) { setState('home'); return; }
    if (current >= 0.996) { setState('docked'); return; }
    setState('flying');

    const a = drawnRect(heroImg);   // start: the bottle in the hero
    const b = drawnRect(dockImg);   // end: the slot in the card
    const ex = easeInOutSine(current);
    const ey = easeInOutCubic(current);

    // curved path: x and y ease differently, plus an outward swing
    const w = lerp(a.w, b.w, ey);
    const h = lerp(a.h, b.h, ey);
    const x = lerp(a.x, b.x, ex) + s * 70;
    const y = lerp(a.y, b.y, ey) - s * 30;

    const rotY = s * 38;      // turns to show its side/depth
    const rotX = s * 10;
    const rotZ = -s * 14;     // tilts like it's being tossed
    const pop = 1 + s * 0.08;

    flyer.style.width = w + 'px';
    flyer.style.height = h + 'px';
    flyer.style.transform = `translate3d(${x}px, ${y}px, 0)`;
    flyer.style.setProperty('--glow', s.toFixed(3));
    inner.style.transform = `rotateX(${rotX}deg) rotateY(${rotY}deg) rotateZ(${rotZ}deg) scale(${pop})`;
  }

  let lastT = 0;
  function tick(now) {
    rafId = 0;
    if (!enabled) return;
    const dt = lastT ? Math.min(64, now - lastT) : 16.7;
    lastT = now;
    measure(); // the layout can still shift after load (styles, images, fonts) — always use the current landing spot
    const target = clamp(window.scrollY / endScroll, 0, 1);
    // smooth follow (same feel on 30/60/120Hz screens), even with jumpy wheels
    current += (target - current) * (1 - Math.pow(1 - 0.13, dt / 16.7));
    if (Math.abs(target - current) < 0.004) current = target;
    render();
    // keep animating while catching up, or while in the air (hero bottle floats)
    if (current !== target || state === 'flying') rafId = requestAnimationFrame(tick);
    else lastT = 0;
  }
  const kick = () => { if (!rafId) rafId = requestAnimationFrame(tick); };

  function enable() {
    enabled = desktop.matches && !reduce.matches;
    card.classList.toggle('dock-active', enabled);
    if (!enabled) {
      setState('home');
      heroCard.classList.remove('dock-away');
      flyer.classList.remove('is-on');
      dockImg.classList.remove('is-on');
      pad.style.opacity = '0';
      return;
    }
    syncSrc();
    measure();
    current = clamp(window.scrollY / endScroll, 0, 1); // no fly-in on reload mid-page
    state = '';
    render();
  }

  window.addEventListener('scroll', kick, { passive: true });
  // re-check when the page layout changes size (late styles/images on slow connections)
  if ('ResizeObserver' in window) new ResizeObserver(() => { if (enabled) { measure(); kick(); } }).observe(document.body);
  window.addEventListener('resize', () => { measure(); kick(); });
  window.addEventListener('load', () => { syncSrc(); measure(); kick(); });
  desktop.addEventListener ? desktop.addEventListener('change', enable) : desktop.addListener(enable);
  heroImg.addEventListener('load', syncSrc);

  enable();
})();
