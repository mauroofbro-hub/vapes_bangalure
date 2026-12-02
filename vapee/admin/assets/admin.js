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

  /* ---------- list search (products) ---------- */
  $('#list-search')?.addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    $$('.prow[data-search]').forEach((r) => { r.style.display = !q || r.dataset.search.includes(q) ? '' : 'none'; });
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
})();
