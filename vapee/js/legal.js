/* VAPE HOUSE — Privacy Policy / Terms pages: "On this page" contents + active section */
(function () {
  const article = document.querySelector('.legal-article');
  const toc = document.querySelector('.legal-toc');
  if (!article) return;
  const heads = [...article.querySelectorAll('h2')];
  heads.forEach((h, i) => { h.id = h.id || 'section-' + (i + 1); });
  if (toc) {
    toc.innerHTML = heads.map((h, i) =>
      '<li><a href="#' + h.id + '"><span class="post-toc-num">' + String(i + 1).padStart(2, '0') + '</span><span></span></a></li>').join('');
    toc.querySelectorAll('a span:last-child').forEach((s, i) => { s.textContent = heads[i].textContent.trim(); });
  }
  const links = toc ? [...toc.querySelectorAll('a')] : [];
  let ticking = false;
  function onScroll() {
    ticking = false;
    let active = 0;
    heads.forEach((h, i) => { if (h.getBoundingClientRect().top < window.innerHeight * 0.3) active = i; });
    links.forEach((a, i) => a.classList.toggle('is-active', i === active));
  }
  window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();
})();
