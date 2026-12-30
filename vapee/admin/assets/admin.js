/* VAPE HOUSE — admin dashboard interactions */
(function () {
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  function toast(msg, type = 'ok') {
    const t = $('#toast');
    if (!t) return;
    t.textContent = msg;
    t.className = 'toast on ' + type;
    clearTimeout(t._h);
    t._h = setTimeout(() => (t.className = 'toast'), type === 'err' ? 6000 : 3200);
  }

  async function api(action, body, isForm) {
    const res = await fetch('/admin/api.php?action=' + action, {
      method: 'POST',
      headers: isForm ? { 'X-CSRF-Token': csrf } : { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: isForm ? body : JSON.stringify(body || {}),
      credentials: 'same-origin'
    });
    let data = {};
    try { data = await res.json(); } catch (e) { data = { ok: false, error: 'Unexpected server response (' + res.status + ').' }; }
    if (res.status === 401) { toast(data.error || 'Please log in again.', 'err'); setTimeout(() => (location.href = '/admin/?p=login'), 1500); }
    return data;
  }

  function setPending(n) {
    const b = $('#btn-publish');
    if (!b) return;
    b.dataset.pending = n;
    b.classList.toggle('has-pending', n > 0);
    b.innerHTML = 'Publish' + (n > 0 ? ' <span class="count">' + n + '</span>' : '');
  }
  setPending(+($('#btn-publish')?.dataset.pending || 0));
  window.VH = { api, toast, setPending };

  /* ---------- order page ---------- */
  const orderBox = $('[data-order]');
  $('#order-status')?.addEventListener('change', async (e) => {
    const r = await api('order-update', { id: +orderBox.dataset.order, status: e.target.value });
    toast(r.ok ? 'Order status updated.' : (r.error || 'Update failed.'), r.ok ? 'ok' : 'err');
  });
  $('#order-note-save')?.addEventListener('click', async () => {
    const r = await api('order-update', { id: +orderBox.dataset.order, note: $('#order-note').value });
    toast(r.ok ? 'Note saved.' : (r.error || 'Failed.'), r.ok ? 'ok' : 'err');
  });

  /* ---------- list search (products / customers) ---------- */
  $('#list-search')?.addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    $$('[data-search].prow, [data-search].prow-wrap').forEach((r) => { r.style.display = !q || r.dataset.search.includes(q) ? '' : 'none'; });
  });

  /* ---------- publish ---------- */
  $('#btn-publish')?.addEventListener('click', async (e) => {
    const b = e.currentTarget;
    if (dirty.size && !confirm('You have unsaved changes on this page. Publish without them?')) return;
    if (+b.dataset.pending === 0 && !confirm('There are no new saved changes. Publish anyway?')) return;
    b.disabled = true; b.textContent = 'Publishing…';
    const r = await api('publish');
    b.disabled = false;
    if (r.ok) {
      setPending(r.pending || 0);
      toast(r.changed && r.changed.length ? 'Published! Updated: ' + r.changed.join(', ') : 'Published — the website is up to date.');
      $$('.state.pending').forEach((s) => { s.className = 'state live'; s.textContent = 'Edited · live'; });
    } else {
      setPending(+b.dataset.pending);
      toast(r.error || 'Publish failed.', 'err');
    }
  });

  /* ---------- restore ---------- */
  $('#btn-restore')?.addEventListener('click', async () => {
    if (!confirm('Restore the website pages to how they were before the last Publish?')) return;
    const r = await api('restore');
    toast(r.ok ? 'Restored the previous version.' : (r.error || 'Restore failed.'), r.ok ? 'ok' : 'err');
  });

  /* ---------- editor ---------- */
  const dirty = new Map(); // key -> value
  const savebar = $('#savebar');

  function fieldValue(f) {
    if (f.dataset.type === 'image') return { src: $('.img-src', f).value, alt: $('.img-alt', f).value };
    return $('.val', f).value;
  }
  function originalOf(f) {
    if (f.dataset.type === 'image') return JSON.stringify({ src: $('.img-src', f).dataset.saved, alt: $('.img-alt', f).dataset.saved });
    return $('.val', f).dataset.saved;
  }
  function markDirty(f) {
    const now = fieldValue(f);
    const cur = typeof now === 'string' ? now : JSON.stringify(now);
    const changed = cur !== originalOf(f);
    f.classList.toggle('dirty', changed);
    const st = $('.state', f);
    if (changed) {
      dirty.set(f.dataset.key, now);
      if (!st.dataset.prev) { st.dataset.prev = st.className + '|' + st.textContent; }
      st.className = 'state unsaved'; st.textContent = 'Unsaved';
    } else {
      dirty.delete(f.dataset.key);
      if (st.dataset.prev) { const [c, t] = st.dataset.prev.split('|'); st.className = c; st.textContent = t; delete st.dataset.prev; }
    }
    if (savebar) {
      savebar.hidden = dirty.size === 0;
      $('#savebar-text').textContent = dirty.size + ' unsaved change' + (dirty.size === 1 ? '' : 's');
    }
  }

  $$('.field').forEach((f) => {
    // remember the value that's currently saved, to detect edits
    if (f.dataset.type === 'image') {
      $('.img-src', f).dataset.saved = $('.img-src', f).value;
      $('.img-alt', f).dataset.saved = $('.img-alt', f).value;
    } else {
      $('.val', f).dataset.saved = $('.val', f).value;
    }
    $$('input:not([type=file]), textarea', f).forEach((el) => el.addEventListener('input', () => markDirty(f)));

    // image upload
    const file = $('input[type=file]', f);
    file?.addEventListener('change', async () => {
      if (!file.files[0]) return;
      if (file.files[0].size > 5 * 1024 * 1024) { toast('That image is larger than 5 MB.', 'err'); file.value = ''; return; }
      const fd = new FormData();
      fd.append('file', file.files[0]);
      const lbl = file.closest('label');
      lbl.classList.add('busy'); lbl.firstChild.textContent = 'Uploading… ';
      const r = await api('upload', fd, true);
      lbl.classList.remove('busy'); lbl.firstChild.textContent = 'Upload new image';
      file.value = '';
      if (!r.ok) { toast(r.error || 'Upload failed.', 'err'); return; }
      $('.img-src', f).value = r.url;
      $('.img-prev img', f).src = r.url;
      markDirty(f);
      toast('Image uploaded — click Save changes to keep it.');
    });

    // reset to original
    $('.reset', f)?.addEventListener('click', async () => {
      if (!confirm('Restore the original website content for this item?')) return;
      const r = await api('reset', { key: f.dataset.key });
      if (!r.ok) { toast(r.error || 'Reset failed.', 'err'); return; }
      const d = r.default;
      if (f.dataset.type === 'image') {
        $('.img-src', f).value = $('.img-src', f).dataset.saved = d.src;
        $('.img-alt', f).value = $('.img-alt', f).dataset.saved = d.alt;
        $('.img-prev img', f).src = /^(https?:)?\//.test(d.src) ? d.src : '/' + d.src;
      } else {
        $('.val', f).value = $('.val', f).dataset.saved = d;
      }
      const st = $('.state', f);
      delete st.dataset.prev;
      st.className = 'state pending'; st.textContent = 'Not published';
      $('.reset', f).hidden = true;
      markDirty(f);
      setPending(r.pending || 0);
      toast('Restored. Click Publish to update the website.');
    });
  });

  $('#btn-save')?.addEventListener('click', async (e) => {
    const b = e.currentTarget;
    b.disabled = true; b.textContent = 'Saving…';
    const values = Object.fromEntries(dirty);
    const r = await api('save', { values });
    b.disabled = false; b.textContent = 'Save changes';
    const errors = r.errors || {};
    Object.keys(values).forEach((key) => {
      const f = $('.field[data-key="' + CSS.escape(key) + '"]');
      if (!f) return;
      if (errors[key]) { toast(errors[key], 'err'); return; }
      // saved: new baseline
      if (f.dataset.type === 'image') { $('.img-src', f).dataset.saved = $('.img-src', f).value; $('.img-alt', f).dataset.saved = $('.img-alt', f).value; }
      else { $('.val', f).dataset.saved = $('.val', f).value; }
      const st = $('.state', f);
      delete st.dataset.prev;
      markDirty(f);
      st.className = 'state pending'; st.textContent = 'Not published';
      $('.reset', f).hidden = false;
    });
    if (r.pending !== undefined) setPending(r.pending);
    if (r.ok) toast('Saved! Click Publish to make it live.');
    else if (!Object.keys(errors).length) toast(r.error || 'Save failed.', 'err');
  });

  $('#btn-discard')?.addEventListener('click', () => {
    if (!confirm('Discard all unsaved changes on this page?')) return;
    location.reload();
  });

  window.addEventListener('beforeunload', (e) => { if (dirty.size) { e.preventDefault(); e.returnValue = ''; } });

  /* sections open/close */
  $$('.sec-head').forEach((h) => h.addEventListener('click', () => {
    const s = h.closest('.sec');
    s.classList.toggle('open');
    h.setAttribute('aria-expanded', s.classList.contains('open'));
  }));

  /* search */
  $('#field-search')?.addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    $$('.sec').forEach((sec) => {
      let hits = 0;
      $$('.field', sec).forEach((f) => {
        const hit = !q || f.dataset.search.includes(q) || (fieldValue(f) + '').toLowerCase().includes(q);
        f.classList.toggle('hide', !hit);
        if (hit) hits++;
      });
      sec.style.display = hits ? '' : 'none';
      if (q && hits) sec.classList.add('open');
    });
  });

  /* messages: status */
  $$('.msg-status').forEach((sel) => sel.addEventListener('change', async () => {
    const card = sel.closest('.msg');
    const r = await api('message-status', { id: +card.dataset.id, status: sel.value });
    if (r.ok) { card.className = 'msg ' + sel.value; toast('Updated.'); } else toast(r.error || 'Failed.', 'err');
  }));

  /* ---------- collapsible sidebar groups ---------- */
  try {
    const savedGroups = JSON.parse(localStorage.getItem('vh_admin_nav_groups') || '{}');
    $$('.nav-group').forEach((g) => {
      const k = g.dataset.group;
      const hasActive = g.querySelector('a.on') !== null;
      if (!hasActive && savedGroups[k] === true) g.classList.add('collapsed');
      g.querySelector('.nav-group-btn')?.addEventListener('click', () => {
        g.classList.toggle('collapsed');
        savedGroups[k] = g.classList.contains('collapsed');
        localStorage.setItem('vh_admin_nav_groups', JSON.stringify(savedGroups));
      });
    });
  } catch (e) {}

  /* ---------- reusable Confirm & Media Picker modals ---------- */
  function vhConfirm(title, msg) {
    return new Promise((resolve) => {
      const m = $('#vh-confirm-modal');
      if (!m) { resolve(window.confirm(msg)); return; }
      $('#vh-confirm-title').textContent = title || 'Confirm';
      $('#vh-confirm-msg').textContent = msg || '';
      m.hidden = false;
      const done = (v) => { m.hidden = true; resolve(v); };
      $('#vh-confirm-yes').onclick = () => done(true);
      $('#vh-confirm-no').onclick = () => done(false);
    });
  }

  let mediaCache = null;
  async function vhPickMedia(onSelect) {
    const modal = $('#vh-media-modal');
    const grid = $('#vh-media-picker-grid');
    if (!modal || !grid) return;
    modal.hidden = false;
    if (!mediaCache) {
      grid.innerHTML = '<p class="muted">Loading media…</p>';
      const r = await api('media-list', {});
      mediaCache = r.ok ? (r.items || []) : [];
    }
    const render = (q = '') => {
      const ql = q.trim().toLowerCase();
      const list = mediaCache.filter((it) => !ql || (it.filename + ' ' + it.path + ' ' + (it.alt_text || '')).toLowerCase().includes(ql));
      grid.innerHTML = list.slice(0, 120).map((it) =>
        `<button type="button" class="picker-item" data-path="${it.path}" data-alt="${(it.alt_text || '').replace(/"/g, '&quot;')}">
          <img src="${it.path}" alt="" loading="lazy">
          <span>${it.filename}</span>
        </button>`
      ).join('') || '<p class="muted">No matching images.</p>';
      $$('.picker-item', grid).forEach((btn) => btn.addEventListener('click', () => {
        modal.hidden = true;
        onSelect(btn.dataset.path, btn.dataset.alt || '');
      }));
    };
    render($('#vh-media-filter')?.value || '');
    $('#vh-media-filter').oninput = (e) => render(e.target.value);
    $('#vh-media-close').onclick = () => (modal.hidden = true);
  }
  window.VH.confirm = vhConfirm;
  window.VH.pickMedia = vhPickMedia;

  $$('.js-pick-media').forEach((btn) => btn.addEventListener('click', () => {
    const target = $(btn.dataset.target);
    if (target) vhPickMedia((url) => { target.value = url; target.dispatchEvent(new Event('input')); });
  }));

  $$('.js-field-media').forEach((btn) => btn.addEventListener('click', () => {
    const f = btn.closest('.field');
    vhPickMedia((url, alt) => {
      $('.img-src', f).value = url;
      $('.img-prev img', f).src = url;
      if (alt && !$('.img-alt', f).value) $('.img-alt', f).value = alt;
      markDirty(f);
      toast('Image selected — click Save changes to keep it.');
    });
  }));

  $('#btn-save-sections')?.addEventListener('click', async () => {
    const card = $('#page-sections-card');
    const sections = {};
    $$('.js-sec-vis', card).forEach((cb) => {
      sections[cb.dataset.key] = { visible: cb.checked, sort_order: +cb.dataset.order || 0 };
    });
    const r = await api('page-sections-save', { page_id: card.dataset.page, sections });
    toast(r.ok ? 'Section visibility saved.' : (r.error || 'Failed.'), r.ok ? 'ok' : 'err');
  });

  /* ---------- products bulk, restore & purge ---------- */
  const bulkBar = $('#bulk-bar');
  const bulkChks = $$('.bulk-item');
  const syncBulk = () => {
    const n = bulkChks.filter((c) => c.checked).length;
    if (bulkBar) bulkBar.hidden = n === 0;
    if ($('#bulk-count')) $('#bulk-count').textContent = n + ' selected';
  };
  bulkChks.forEach((c) => c.addEventListener('change', syncBulk));
  $('#bulk-all')?.addEventListener('change', (e) => {
    bulkChks.forEach((c) => { if (c.closest('.prow-wrap').style.display !== 'none') c.checked = e.target.checked; });
    syncBulk();
  });
  $('#bulk-apply')?.addEventListener('click', async () => {
    const op = $('#bulk-op')?.value;
    const ids = bulkChks.filter((c) => c.checked).map((c) => c.value);
    if (!op || !ids.length) { toast('Choose an action.', 'err'); return; }
    if (op === 'archive' && !(await vhConfirm('Archive Products', `Archive ${ids.length} selected product(s)?`))) return;
    const r = await api('product-bulk', { ids, op });
    if (r.ok) { toast(`Updated ${r.count} product(s).`); setTimeout(() => location.reload(), 600); }
    else toast(r.error || 'Bulk update failed.', 'err');
  });
  $$('.js-prod-restore').forEach((b) => b.addEventListener('click', async () => {
    const r = await api('product-restore', { id: b.dataset.id });
    if (r.ok) { toast('Product restored as Hidden (draft).'); setTimeout(() => location.reload(), 500); }
    else toast(r.error || 'Restore failed.', 'err');
  }));
  $$('.js-prod-purge').forEach((b) => b.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete Permanently', `Permanently delete "${b.dataset.name}"? This cannot be undone.`))) return;
    const r = await api('product-purge', { id: b.dataset.id });
    if (r.ok) { toast('Product permanently deleted.'); setTimeout(() => location.reload(), 500); }
    else toast(r.error || 'Delete failed.', 'err');
  }));

  /* ---------- Categories, Brands, FAQs ---------- */
  window.VHAdminTaxonomy = {
    editCat(c) {
      $('#cat-orig').value = c.slug; $('#cat-name').value = c.name; $('#cat-slug').value = c.slug;
      $('#cat-desc').value = c.description || ''; $('#cat-img').value = c.image || '';
      $('#cat-sort').value = c.sort_order || 0; $('#cat-active').checked = !!+c.active;
      $('#cat-del').hidden = false; $('#cat-form-title').textContent = 'Edit Category · ' + c.name;
    },
    editBrand(b) {
      $('#brand-orig').value = b.slug; $('#brand-name').value = b.name; $('#brand-slug').value = b.slug;
      $('#brand-desc').value = b.description || ''; $('#brand-img').value = b.image || '';
      $('#brand-sort').value = b.sort_order || 0; $('#brand-active').checked = !!+b.active;
      $('#brand-del').hidden = false; $('#brand-form-title').textContent = 'Edit Brand · ' + b.name;
    },
    editFaq(f) {
      $('#faq-id').value = f.id; $('#faq-q').value = f.question; $('#faq-a').value = f.answer;
      $('#faq-cat').value = f.category || 'General'; $('#faq-sort').value = f.sort_order || 0;
      $('#faq-active').checked = !!+f.active; $('#faq-del').hidden = false;
      $('#faq-form-title').textContent = 'Edit FAQ #' + f.id;
    },
  };
  $('#cat-reset')?.addEventListener('click', () => { $('#cat-form').reset(); $('#cat-orig').value = ''; $('#cat-del').hidden = true; $('#cat-form-title').textContent = 'Add / Edit Category'; });
  $('#cat-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await api('category-save', {
      originalSlug: fd.get('originalSlug'), name: fd.get('name'), slug: fd.get('slug'),
      description: fd.get('description'), image: fd.get('image'), sort_order: +fd.get('sort_order') || 0, active: $('#cat-active').checked
    });
    if (r.ok) { toast('Category saved.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });
  $('#cat-del')?.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete Category', 'Delete this category?'))) return;
    const r = await api('category-delete', { slug: $('#cat-orig').value });
    if (r.ok) { toast('Category deleted.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Delete blocked.', 'err');
  });

  $('#brand-reset')?.addEventListener('click', () => { $('#brand-form').reset(); $('#brand-orig').value = ''; $('#brand-del').hidden = true; $('#brand-form-title').textContent = 'Add / Edit Brand'; });
  $('#brand-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await api('brand-save', {
      originalSlug: fd.get('originalSlug'), name: fd.get('name'), slug: fd.get('slug'),
      description: fd.get('description'), image: fd.get('image'), sort_order: +fd.get('sort_order') || 0, active: $('#brand-active').checked
    });
    if (r.ok) { toast('Brand saved.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });
  $('#brand-del')?.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete Brand', 'Delete this brand?'))) return;
    const r = await api('brand-delete', { slug: $('#brand-orig').value });
    if (r.ok) { toast('Brand deleted.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Delete blocked.', 'err');
  });

  $('#faq-reset')?.addEventListener('click', () => { $('#faq-form').reset(); $('#faq-id').value = 0; $('#faq-del').hidden = true; $('#faq-form-title').textContent = 'Add / Edit FAQ'; });
  $('#faq-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await api('faq-save', {
      id: +fd.get('id') || 0, question: fd.get('question'), answer: fd.get('answer'),
      category: fd.get('category'), sort_order: +fd.get('sort_order') || 0, active: $('#faq-active').checked
    });
    if (r.ok) { toast('FAQ saved.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });
  $('#faq-del')?.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete FAQ', 'Delete this FAQ item?'))) return;
    const r = await api('faq-delete', { id: +$('#faq-id').value });
    if (r.ok) { toast('FAQ deleted.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });

  /* ---------- Deals CMS ---------- */
  $('#deals-cms-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const body = {
      heroBadge: f.heroBadge.value, heroTitle: f.heroTitle.value, heroSubtitle: f.heroSubtitle.value,
      heroImage: f.heroImage.value, columnsDesktop: +f.columnsDesktop.value, countdownHours: +f.countdownHours.value,
      maxDiscountCap: +f.maxDiscountCap.value, complianceNoticeText: f.complianceNoticeText.value,
      showBenefits: f.showBenefits.checked, showFlashDeals: f.showFlashDeals.checked,
      showBundles: f.showBundles.checked, showMoreOffers: f.showMoreOffers.checked,
      showNewsletter: f.showNewsletter.checked, showCountdown: f.showCountdown.checked,
      complianceNoticeEnabled: f.complianceNoticeEnabled.checked,
    };
    const r = await api('deals-cms-save', body);
    toast(r.ok ? 'Offers & Deals CMS saved & synced live.' : (r.error || 'Failed.'), r.ok ? 'ok' : 'err');
  });

  /* ---------- Media Library ---------- */
  $('#media-search')?.addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    $$('#media-grid .media-card').forEach((c) => { c.style.display = !q || c.dataset.search.includes(q) ? '' : 'none'; });
  });
  $('#media-upload-input')?.addEventListener('change', async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    const fd = new FormData(); fd.append('file', file);
    const r = await api('upload', fd, true);
    if (r.ok) { toast('Uploaded to Media Library.'); setTimeout(() => location.reload(), 500); }
    else toast(r.error || 'Upload failed.', 'err');
  });
  $$('.js-media-alt').forEach((inp) => inp.addEventListener('change', async () => {
    const r = await api('media-alt', { path: inp.dataset.path, alt_text: inp.value });
    toast(r.ok ? 'Alt text updated.' : (r.error || 'Failed.'), r.ok ? 'ok' : 'err');
  }));
  $$('.js-copy-url').forEach((b) => b.addEventListener('click', () => {
    navigator.clipboard?.writeText(b.dataset.url).catch(() => {});
    toast('Copied: ' + b.dataset.url);
  }));
  $$('.js-media-del').forEach((b) => b.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete Image', 'Delete this unused image from disk?'))) return;
    const r = await api('media-delete', { path: b.dataset.path });
    if (r.ok) { b.closest('.media-card').remove(); toast('Image deleted.'); }
    else toast(r.error || 'Cannot delete image.', 'err');
  }));

  /* ---------- SEO ---------- */
  $('#seo-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await api('seo-save', Object.fromEntries(fd));
    if (r.ok) { toast('SEO metadata saved. Click Publish to write into HTML.'); setPending(r.pending || 0); }
    else toast(r.error || 'Failed.', 'err');
  });
  $('#btn-save-robots')?.addEventListener('click', async () => {
    const r = await api('seo-generate-robots', { content: $('#robots-txt').value });
    toast(r.ok ? 'robots.txt saved.' : (r.error || 'Failed.'), r.ok ? 'ok' : 'err');
  });
  $('#btn-gen-sitemap')?.addEventListener('click', async () => {
    const r = await api('seo-generate-sitemap', {});
    if (r.ok) { $('#sitemap-status').textContent = `Generated sitemap.xml with ${r.count} URLs.`; toast(`sitemap.xml generated (${r.count} URLs).`); }
    else toast(r.error || 'Failed.', 'err');
  });
  $('#btn-scan-links')?.addEventListener('click', async () => {
    const box = $('#broken-links-box');
    box.innerHTML = '<p class="muted">Scanning pages…</p>';
    const r = await api('seo-scan-links', {});
    if (!r.ok) { box.innerHTML = ''; toast(r.error || 'Scan failed.', 'err'); return; }
    box.innerHTML = r.broken.length
      ? r.broken.map((b) => `<div class="dash-row"><div><b>${b.page}</b><small>${b.url}</small></div><span class="health-badge err">Broken</span></div>`).join('')
      : '<span class="health-badge ok">0 broken internal links found</span>';
  });

  /* ---------- Admin Users & DB Backups ---------- */
  window.VHAdminSecurity = {
    editUser(u) {
      $('#au-id').value = u.id; $('#au-name').value = u.username; $('#au-email').value = u.email || '';
      $('#au-role').value = u.role || 'editor'; $('#au-status').value = u.status || 'active';
      $('#au-pw').value = ''; $('#au-del').hidden = false; $('#user-form-title').textContent = 'Edit Admin · ' + u.username;
    },
  };
  $('#au-reset')?.addEventListener('click', () => { $('#admin-user-form').reset(); $('#au-id').value = 0; $('#au-del').hidden = true; $('#user-form-title').textContent = 'Add / Edit Admin User'; });
  $('#admin-user-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await api('user-save', Object.fromEntries(fd));
    if (r.ok) { toast('Admin user saved.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });
  $('#au-del')?.addEventListener('click', async () => {
    if (!(await vhConfirm('Delete Admin User', 'Delete this admin user account?'))) return;
    const r = await api('user-delete', { id: +$('#au-id').value });
    if (r.ok) { toast('Admin user deleted.'); setTimeout(() => location.reload(), 500); } else toast(r.error || 'Failed.', 'err');
  });
  $('#btn-db-backup')?.addEventListener('click', async () => {
    const r = await api('db-backup', {});
    if (r.ok) { toast(`Snapshot created: ${r.file}`); setTimeout(() => location.reload(), 600); }
    else toast(r.error || 'Backup failed.', 'err');
  });
  $$('.js-db-restore').forEach((b) => b.addEventListener('click', async () => {
    if (!(await vhConfirm('Restore Database', `Restore database snapshot "${b.dataset.file}"? Current changes since that snapshot will be overwritten.`))) return;
    const r = await api('db-restore', { file: b.dataset.file });
    if (r.ok) { toast('Database restored.'); setTimeout(() => location.reload(), 700); }
    else toast(r.error || 'Restore failed.', 'err');
  }));
})();
