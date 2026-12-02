/* ==========================================================================
   VAPE HOUSE — Blog article page (/blog/<slug>)
   Renders an article from js/blog-data.js into blog-post.html
   ========================================================================== */
(function () {
  const ARTICLES = window.VH_ARTICLES || [];
  const LABELS = window.VH_CATEGORY_LABELS || {};
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---- Which article? /blog/<slug>  (also accepts ?id=<slug|legacy id>) ----
  const parts = location.pathname.replace(/\/+$/, '').split('/');
  const pathSlug = parts[1] === 'blog' && parts[2] ? decodeURIComponent(parts[2]) : '';
  const qId = new URLSearchParams(location.search).get('id') || '';
  const key = pathSlug || qId;
  const index = ARTICLES.findIndex((a) => a.slug === key || a.legacyId === key);
  const post = ARTICLES[index];

  if (!post) {
    $('post-root').innerHTML = `
      <section class="post-missing">
        <div class="max-w-xl mx-auto text-center px-4 py-24">
          <div class="post-missing-icon">?</div>
          <h1 class="font-display font-bold text-3xl sm:text-4xl text-[#0B0D12] mt-6">Article not found</h1>
          <p class="text-gray-500 mt-3">This article may have moved. Browse our latest guides and insights instead.</p>
          <a href="/blog" class="post-btn-lime mt-8 inline-flex">Back to the blog →</a>
        </div>
      </section>`;
    document.title = 'Article not found | VAPE HOUSE Blog';
    return;
  }

  // ---- Head / SEO ----
  document.title = `${post.title} | VAPE HOUSE Blog`;
  const desc = document.querySelector('meta[name="description"]');
  if (desc) desc.setAttribute('content', post.excerpt);

  // ---- Hero ----
  const catLabel = LABELS[post.category] || post.tag;
  $('post-hero-bg').style.backgroundImage = `url('${post.image}')`;
  $('post-watermark').textContent = (catLabel.split(' ').pop() || 'Blog').toUpperCase();
  $('post-crumb-cat').textContent = catLabel;
  $('post-crumb-cat').href = `/blog#category-filter-bar`;
  $('post-tag').textContent = post.tag;
  $('post-title').textContent = post.title;
  $('post-excerpt').textContent = post.excerpt;
  $('post-date').textContent = post.date;
  $('post-read').textContent = post.read;
  $('post-cover').src = post.image;
  $('post-cover').alt = post.title;
  $('post-cover-read').textContent = post.read;

  // ---- Article body ----
  const sectionHtml = post.sections.map((s, i) => {
    const num = String(i + 1).padStart(2, '0');
    let html = `
      <section class="post-section" id="sec-${i + 1}">
        <h2 class="post-h2"><span class="post-h2-num">${num}</span><span>${esc(s.title)}</span></h2>
        ${s.html}
      </section>`;
    if (i === 1 && post.quote) {
      html += `
      <figure class="post-quote">
        <svg class="post-quote-mark" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><path d="M9.3 26C5.4 26 3 23.2 3 19.3 3 13 7.6 7.4 14 5l1.2 2.2c-3.7 1.7-6 4.4-6.4 7.4.4-.1.9-.2 1.4-.2 3.1 0 5.4 2.3 5.4 5.6 0 3.4-2.6 6-6.3 6zm15.9 0c-3.9 0-6.3-2.8-6.3-6.7 0-6.3 4.6-11.9 11-14.3l1.2 2.2c-3.7 1.7-6 4.4-6.4 7.4.4-.1.9-.2 1.4-.2 3.1 0 5.4 2.3 5.4 5.6 0 3.4-2.6 6-6.3 6z"/></svg>
        <blockquote>${esc(post.quote)}</blockquote>
        <figcaption>— VapeHouse Editorial</figcaption>
      </figure>`;
    }
    return html;
  }).join('');

  $('post-article').innerHTML = `
    <details class="post-toc-mobile lg:hidden">
      <summary>In this article <span>${post.sections.length} sections</span></summary>
      <ol>${post.sections.map((s, i) => `<li><a href="#sec-${i + 1}">${esc(s.title)}</a></li>`).join('')}</ol>
    </details>
    <p class="post-lead">${esc(post.lead)}</p>
    ${sectionHtml}
    <div class="post-note">
      <div class="post-note-icon">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
      <p><strong>Need advice?</strong> Our team is happy to help you pick the right device or flavour — message us on WhatsApp or visit the store.</p>
    </div>
    <div class="post-tags">
      <span class="post-tag-pill">#${esc(catLabel.replace(/\s|&/g, ''))}</span>
      <span class="post-tag-pill">#VapeHouse</span>
      <span class="post-tag-pill">#Bangalore</span>
    </div>
    <div class="post-helpful" id="post-helpful">
      <span class="post-helpful-q">Was this article helpful?</span>
      <div class="flex gap-2">
        <button type="button" data-vote="yes" class="post-vote">👍 Yes</button>
        <button type="button" data-vote="no" class="post-vote">👎 Not really</button>
      </div>
    </div>
    <p class="post-disclaimer">Vaping products contain nicotine, which is an addictive substance. For adults 18+ only. This article is general information, not medical advice.</p>`;

  // ---- Sidebars ----
  $('post-toc').innerHTML = post.sections
    .map((s, i) => `<li><a href="#sec-${i + 1}" data-sec="sec-${i + 1}"><span class="post-toc-num">${String(i + 1).padStart(2, '0')}</span><span>${esc(s.title)}</span></a></li>`)
    .join('');
  $('post-takeaways').innerHTML = post.takeaways.map((t) => `<li>${esc(t)}</li>`).join('');
  $('post-shop-link').href = post.shop.href;
  $('post-shop-label').textContent = post.shop.label;

  // ---- Prev / next ----
  const prev = ARTICLES[(index - 1 + ARTICLES.length) % ARTICLES.length];
  const next = ARTICLES[(index + 1) % ARTICLES.length];
  const navCard = (a, dir) => `
    <a href="/blog/${a.slug}" class="post-nav-card ${dir === 'next' ? 'is-next' : ''}">
      <img src="${a.image}" alt="" loading="lazy">
      <div>
        <span class="post-nav-dir">${dir === 'next' ? 'Next article →' : '← Previous article'}</span>
        <span class="post-nav-title">${esc(a.title)}</span>
      </div>
    </a>`;
  $('post-nav').innerHTML = navCard(prev, 'prev') + navCard(next, 'next');

  // ---- Related (same category first) ----
  const others = ARTICLES.filter((a) => a !== post);
  const related = [...others.filter((a) => a.category === post.category), ...others.filter((a) => a.category !== post.category)].slice(0, 3);
  $('post-related').innerHTML = related.map((a) => `
    <a href="/blog/${a.slug}" class="post-related-card group">
      <div class="post-related-img"><img src="${a.image}" alt="" loading="lazy"></div>
      <div class="p-5 sm:p-6">
        <span class="post-related-tag">${esc(a.tag)}</span>
        <h3 class="post-related-title">${esc(a.title)}</h3>
        <div class="post-related-meta"><span>${esc(a.date)} · ${esc(a.read)}</span><span class="post-related-go">Read →</span></div>
      </div>
    </a>`).join('');

  // ---- Share ----
  const url = location.origin + '/blog/' + post.slug;
  $('share-wa').href = 'https://wa.me/?text=' + encodeURIComponent(post.title + ' — ' + url);
  $('share-x').href = 'https://twitter.com/intent/tweet?text=' + encodeURIComponent(post.title) + '&url=' + encodeURIComponent(url);
  $('share-copy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(url); } catch (e) { /* clipboard blocked */ }
    const b = $('share-copy');
    b.classList.add('is-done');
    b.setAttribute('aria-label', 'Link copied');
    setTimeout(() => { b.classList.remove('is-done'); b.setAttribute('aria-label', 'Copy link'); }, 1800);
  });

  // ---- Helpful vote ----
  $('post-helpful').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-vote]');
    if (!btn) return;
    $('post-helpful').innerHTML = `<span class="post-helpful-q">${btn.dataset.vote === 'yes' ? 'Thanks! Glad it helped 💚' : 'Thanks for the feedback — we’ll keep improving.'}</span>`;
  });

  // ---- Reading progress + active TOC ----
  const bar = $('read-progress');
  const article = $('post-article');
  const tocLinks = [...document.querySelectorAll('#post-toc a')];
  const sections = post.sections.map((_, i) => document.getElementById('sec-' + (i + 1)));
  let ticking = false;
  function onScroll() {
    ticking = false;
    const r = article.getBoundingClientRect();
    const total = r.height - window.innerHeight * 0.6;
    const p = Math.min(1, Math.max(0, (-r.top + window.innerHeight * 0.25) / Math.max(1, total)));
    bar.style.transform = `scaleX(${p})`;
    let active = 0;
    sections.forEach((s, i) => { if (s && s.getBoundingClientRect().top < window.innerHeight * 0.35) active = i; });
    tocLinks.forEach((a, i) => a.classList.toggle('is-active', i === active));
  }
  window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();

  // ---- Cover image: soft 3D tilt with the mouse ----
  const tilt = $('post-cover-tilt');
  if (tilt && window.matchMedia('(hover: hover)').matches) {
    tilt.addEventListener('mousemove', (e) => {
      const r = tilt.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width - 0.5;
      const y = (e.clientY - r.top) / r.height - 0.5;
      tilt.style.transform = `perspective(1000px) rotateY(${x * 10}deg) rotateX(${-y * 8}deg)`;
    });
    tilt.addEventListener('mouseleave', () => { tilt.style.transform = ''; });
  }
})();
