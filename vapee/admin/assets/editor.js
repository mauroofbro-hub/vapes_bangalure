/* VAPE HOUSE admin — product & blog article editor (schema-driven form) */
(function () {
  const holder = document.getElementById('editor');
  const payloadEl = document.getElementById('editor-data');
  if (!holder || !payloadEl) return;
  const P = JSON.parse(payloadEl.textContent);
  const { api, toast, setPending } = window.VH;

  const opt = (obj) => Object.entries(obj).map(([value, label]) => ({ value, label }));
  const SCHEMAS = {
    product: [
      { title: 'Basics', fields: [
        { k: 'name', label: 'Product name', type: 'text', req: true },
        { k: 'slug', label: 'Web address', type: 'slug', prefix: '/products/', help: 'Filled in from the name. Letters, numbers and dashes.' },
        { k: 'brand', label: 'Brand', type: 'text', list: (P.options.brands && P.options.brands.length) ? P.options.brands : ['Elf Bar', 'Lost Mary', 'Caliburn', 'OXVA', 'Others'] },
        { k: 'category', label: 'Category', type: 'select', options: opt(P.options.categories) },
        { k: 'tagline', label: 'Tagline (one line under the name)', type: 'text', wide: true },
      ]},
      { title: 'Price & stock', fields: [
        { k: 'price', label: 'Selling price (₹)', type: 'number', min: 1, req: true },
        { k: 'originalPrice', label: 'Original price (₹) — for a “% OFF” label', type: 'number', min: 0, help: 'Leave 0 if there’s no discount.' },
        { k: '_discount', label: 'Discount shown', type: 'computed', compute: (d) => (+d.originalPrice > +d.price && +d.price > 0) ? Math.round(100 - d.price * 100 / d.originalPrice) + '% OFF' : 'No discount' },
        { k: 'meta.trackStock', label: 'Track stock for this product', type: 'checkbox', help: 'When on, stock goes down with every order and the product shows “Out of stock” at 0.' },
        { k: 'meta.stock', label: 'Units in stock', type: 'number', min: 0, showIf: (d, m) => m.trackStock },
      ]},
      { title: 'Visibility & labels', fields: [
        { k: 'meta.status', label: 'Status', type: 'select', options: [{ value: 'published', label: 'Visible on the website' }, { value: 'hidden', label: 'Hidden (draft)' }] },
        { k: 'meta.listed', label: 'Show in the Collections page', type: 'checkbox', help: 'Turn off for products sold only through a deal (e.g. bundles).' },
        { k: 'meta.sort', label: 'Position (lower = shown first)', type: 'number' },
        { k: 'badge', label: 'Badge text', type: 'text', list: ['Best Seller', 'Trending', 'New Arrival', 'Limited Stock'], help: 'Optional, e.g. Best Seller.' },
        { k: 'badgeType', label: 'Badge colour', type: 'select', options: [{ value: 'none', label: 'Default' }, { value: 'lime', label: 'Lime' }, { value: 'blue', label: 'Blue' }] },
        { k: 'glowColor', label: 'Glow colour behind the product', type: 'select', options: ['green', 'cyan', 'purple', 'orange', 'blue'].map((v) => ({ value: v, label: v[0].toUpperCase() + v.slice(1) })) },
      ]},
      { title: 'Images', fields: [
        { k: 'image', label: 'Card image (Collections & cart)', type: 'image', req: true },
        { k: 'fullImage', label: 'Main image (product page)', type: 'image' },
        { k: 'thumbnails', label: 'Gallery images (product page)', type: 'images', wide: true },
      ]},
      { title: 'Description', fields: [
        { k: 'shortDescription', label: 'Short description', type: 'textarea', rows: 3, wide: true },
        { k: 'longDescription', label: 'Full description (Description tab)', type: 'textarea', rows: 6, wide: true },
        { k: 'bulletFeatures', label: 'Highlights (bullet points)', type: 'strings', wide: true, add: 'Add highlight' },
      ]},
      { title: 'Features, flavours & colours', fields: [
        { k: 'features', label: 'Feature icons', type: 'objects', wide: true, add: 'Add feature', item: [
          { k: 'icon', label: 'Icon', type: 'select', options: [{ value: 'battery', label: 'Battery' }, { value: 'flavour', label: 'Flavour' }, { value: 'shield', label: 'Shield' }] },
          { k: 'label', label: 'Text', type: 'text' } ] },
        { k: 'flavours', label: 'Flavour groups', type: 'strings', add: 'Add flavour', help: 'Used by the Collections “Flavour” filter, e.g. Fruits, Mint, Dessert, Tobacco.' },
        { k: 'colours', label: 'Colour options', type: 'objects', add: 'Add colour', item: [
          { k: 'name', label: 'Name', type: 'text' }, { k: 'hex', label: 'Colour', type: 'color' } ] },
      ]},
      { title: 'Specifications', fields: [
        { k: 'specs', label: 'Specifications tab', type: 'kv', wide: true, add: 'Add specification', kl: 'e.g. Puff Count', vl: 'e.g. Up to 25,000 Puffs' },
        { k: 'additionalInfo', label: 'Additional information tab', type: 'kv', wide: true, add: 'Add row', kl: 'e.g. Warranty', vl: 'Details' },
      ]},
      { title: 'Ratings & reviews', fields: [
        { k: 'rating', label: 'Rating (0–5)', type: 'number', min: 0, max: 5, step: 0.1 },
        { k: 'reviewsCount', label: 'Reviews label', type: 'text', help: 'e.g. 2.5k reviews' },
        { k: 'positiveReviews', label: 'Positive label', type: 'text', help: 'e.g. 98% Positive Reviews' },
        { k: 'reviews', label: 'Customer reviews', type: 'objects', wide: true, add: 'Add review', item: [
          { k: 'author', label: 'Name', type: 'text' }, { k: 'location', label: 'Location', type: 'text' },
          { k: 'rating', label: 'Stars', type: 'select', options: [5, 4, 3, 2, 1].map((n) => ({ value: n, label: '★'.repeat(n) })) },
          { k: 'date', label: 'Date text', type: 'text' }, { k: 'title', label: 'Title', type: 'text', wide: true },
          { k: 'text', label: 'Review', type: 'textarea', rows: 2, wide: true }, { k: 'verified', label: 'Verified buyer', type: 'checkbox' } ] },
      ]},
    ],
    post: [
      { title: 'Basics', fields: [
        { k: 'title', label: 'Title', type: 'text', req: true, wide: true },
        { k: 'slug', label: 'Web address', type: 'slug', prefix: '/blog/' },
        { k: 'category', label: 'Category', type: 'select', options: opt(P.options.categories) },
        { k: 'author', label: 'Author', type: 'text', help: 'e.g. Vape House Editorial' },
        { k: 'tag', label: 'Label shown on the article', type: 'text', help: 'e.g. Vaping Guides' },
        { k: 'date', label: 'Date', type: 'text', help: 'e.g. Mar 10, 2026' },
        { k: 'read', label: 'Reading time', type: 'text', help: 'e.g. 5 min read' },
        { k: 'meta.status', label: 'Status', type: 'select', options: [{ value: 'published', label: 'Visible on the website' }, { value: 'hidden', label: 'Hidden (draft)' }] },
        { k: 'meta.sort', label: 'Position (lower = first)', type: 'number' },
      ]},
      { title: 'Cover & intro', fields: [
        { k: 'image', label: 'Cover image', type: 'image', req: true },
        { k: 'excerpt', label: 'Summary (shown under the title & in cards)', type: 'textarea', rows: 3, wide: true },
        { k: 'lead', label: 'Opening paragraph', type: 'textarea', rows: 4, wide: true },
      ]},
      { title: 'Article sections', fields: [
        { k: 'sections', label: 'Sections (numbered headings)', type: 'objects', wide: true, add: 'Add section', item: [
          { k: 'title', label: 'Heading', type: 'text', wide: true },
          { k: 'body', label: 'Text', type: 'textarea', rte: true, rows: 7, wide: true, help: 'Blank line = new paragraph · start a line with “- ” for a bullet · **text** for bold' } ] },
      ]},
      { title: 'Quote, key points & shop link', fields: [
        { k: 'quote', label: 'Highlighted quote (shown after section 2)', type: 'textarea', rows: 2, wide: true },
        { k: 'takeaways', label: '“Quick take” key points', type: 'strings', wide: true, add: 'Add key point' },
        { k: 'shop.label', label: '“Shop the story” button text', type: 'text' },
        { k: 'shop.href', label: '“Shop the story” link', type: 'text', help: 'e.g. /collections?category=salts' },
      ]},
      { title: 'SEO Metadata', fields: [
        { k: 'seoTitle', label: 'Meta Title', type: 'text', wide: true, help: 'Optional override for <title>' },
        { k: 'seoDescription', label: 'Meta Description', type: 'textarea', rows: 2, wide: true },
        { k: 'canonicalUrl', label: 'Canonical URL', type: 'text', help: 'e.g. /blog/article-slug' },
        { k: 'ogImage', label: 'Open Graph Share Image', type: 'image' },
      ]},
    ],
  };

  /* ---------- state ---------- */
  const data = JSON.parse(JSON.stringify(P.data || {}));
  const meta = JSON.parse(JSON.stringify(P.meta || {}));
  ['specs', 'additionalInfo'].forEach((k) => {
    if (data[k] && !Array.isArray(data[k])) data[k] = Object.entries(data[k]).map(([key, value]) => ({ key, value }));
  });
  let dirty = false;
  let slugTouched = !!P.originalId;

  const get = (k) => {
    if (k.startsWith('meta.')) return meta[k.slice(5)];
    return k.split('.').reduce((o, p) => (o == null ? undefined : o[p]), data);
  };
  const set = (k, v) => {
    if (k.startsWith('meta.')) { meta[k.slice(5)] = v; return; }
    const parts = k.split('.'); let o = data;
    parts.slice(0, -1).forEach((p) => { if (typeof o[p] !== 'object' || o[p] === null) o[p] = {}; o = o[p]; });
    o[parts[parts.length - 1]] = v;
  };
  const markDirty = () => { dirty = true; bar.classList.add('dirty'); refreshComputed(); refreshShowIf(); preview(); };
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const imgUrl = (s) => (!s ? '' : /^(https?:)?\//.test(s) ? s : '/' + s);
  const slugify = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

  async function upload(file) {
    if (file.size > 5 * 1024 * 1024) { toast('That image is larger than 5 MB.', 'err'); return null; }
    const fd = new FormData(); fd.append('file', file);
    const r = await api('upload', fd, true);
    if (!r.ok) { toast(r.error || 'Upload failed.', 'err'); return null; }
    return r.url;
  }
  function uploadButton(label, onUrl) {
    const l = document.createElement('label');
    l.className = 'btn ghost upload';
    l.innerHTML = '<span>' + label + '</span><input type="file" accept="image/jpeg,image/png,image/webp,image/avif,image/gif,.avif" hidden>';
    const inp = l.querySelector('input');
    inp.addEventListener('change', async () => {
      if (!inp.files[0]) return;
      l.querySelector('span').textContent = 'Uploading…';
      const url = await upload(inp.files[0]);
      l.querySelector('span').textContent = label;
      inp.value = '';
      if (url) onUrl(url);
    });
    return l;
  }

  /* ---------- field renderers ---------- */
  function control(f, value, onChange) {
    const wrap = document.createElement('div');
    switch (f.type) {
      case 'textarea': {
        const t = document.createElement('textarea'); t.rows = f.rows || 3; t.value = value ?? '';
        t.addEventListener('input', () => onChange(t.value));
        if (f.rte) {
          const bar = document.createElement('div'); bar.className = 'rte-bar';
          const ins = (before, after = '') => {
            const s = t.selectionStart || 0, e = t.selectionEnd || 0, sel = t.value.slice(s, e) || 'text';
            t.value = t.value.slice(0, s) + before + sel + after + t.value.slice(e);
            onChange(t.value); t.focus();
          };
          [['Bold', () => ins('**', '**')], ['Bullet', () => ins('\n- ', '')], ['Paragraph', () => ins('\n\n', '')]].forEach(([lbl, fn]) => {
            const b = document.createElement('button'); b.type = 'button'; b.textContent = lbl; b.addEventListener('click', fn); bar.append(b);
          });
          wrap.append(bar);
        }
        wrap.append(t); break;
      }
      case 'number': {
        const i = document.createElement('input'); i.type = 'number'; i.value = value ?? '';
        if (f.min !== undefined) i.min = f.min; if (f.max !== undefined) i.max = f.max; i.step = f.step || 1;
        i.addEventListener('input', () => onChange(i.value === '' ? '' : Number(i.value))); wrap.append(i); break;
      }
      case 'select': {
        const s = document.createElement('select');
        f.options.forEach((o) => { const op = document.createElement('option'); op.value = o.value; op.textContent = o.label; s.append(op); });
        s.value = value ?? f.options[0].value;
        if (value === undefined || value === null) onChange(f.options[0].value, true);
        s.addEventListener('change', () => onChange(typeof f.options[0].value === 'number' ? Number(s.value) : s.value)); wrap.append(s); break;
      }
      case 'checkbox': {
        const l = document.createElement('label'); l.className = 'check';
        l.innerHTML = '<input type="checkbox"><span></span>';
        const c = l.querySelector('input'); c.checked = !!value;
        c.addEventListener('change', () => onChange(c.checked)); wrap.append(l); break;
      }
      case 'color': {
        const row = document.createElement('div'); row.className = 'color-row';
        const c = document.createElement('input'); c.type = 'color'; c.value = /^#[0-9a-f]{6}$/i.test(value || '') ? value : '#111827';
        const t = document.createElement('input'); t.value = c.value.toUpperCase(); t.maxLength = 7;
        c.addEventListener('input', () => { t.value = c.value.toUpperCase(); onChange(t.value); });
        t.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(t.value)) { c.value = t.value; onChange(t.value.toUpperCase()); } });
        if (!value) onChange(c.value.toUpperCase(), true);
        row.append(c, t); wrap.append(row); break;
      }
      case 'image': {
        const box = document.createElement('div'); box.className = 'img-row';
        box.innerHTML = '<div class="img-prev"></div><div class="img-ctrl"><code class="img-path"></code><span class="hint">JPG, PNG, WEBP, AVIF or GIF · max 5 MB</span></div>';
        const render = (v) => {
          box.querySelector('.img-prev').innerHTML = v ? '<img src="' + esc(imgUrl(v)) + '" alt="">' : '<span class="hint">No image</span>';
          box.querySelector('.img-path').textContent = v || '—';
        };
        render(value);
        const btns = document.createElement('div'); btns.className = 'row-btns';
        btns.append(uploadButton(value ? 'Replace image' : 'Upload image', (url) => { onChange(url); render(url); }));
        if (window.VH && window.VH.pickMedia) {
          const pick = document.createElement('button'); pick.type = 'button'; pick.className = 'btn ghost sm'; pick.textContent = 'Media Library';
          pick.addEventListener('click', () => window.VH.pickMedia((url) => { onChange(url); render(url); }));
          btns.append(pick);
        }
        box.querySelector('.img-ctrl').prepend(btns);
        wrap.append(box); break;
      }
      case 'images': {
        let list = Array.isArray(value) ? value.slice() : [];
        const grid = document.createElement('div'); grid.className = 'thumbs';
        const draw = () => {
          grid.innerHTML = '';
          list.forEach((src, i) => {
            const t = document.createElement('div'); t.className = 'thumb';
            t.innerHTML = '<img src="' + esc(imgUrl(src)) + '" alt=""><div class="thumb-btns"><button type="button" data-a="l" title="Move left">‹</button><button type="button" data-a="x" title="Remove">✕</button><button type="button" data-a="r" title="Move right">›</button></div>';
            t.addEventListener('click', (e) => {
              const a = e.target.closest('button')?.dataset.a; if (!a) return;
              if (a === 'x') list.splice(i, 1);
              if (a === 'l' && i > 0) [list[i - 1], list[i]] = [list[i], list[i - 1]];
              if (a === 'r' && i < list.length - 1) [list[i + 1], list[i]] = [list[i], list[i + 1]];
              onChange(list.slice()); draw();
            });
            grid.append(t);
          });
          const add = document.createElement('div'); add.className = 'thumb add';
          add.append(uploadButton('+ Add image', (url) => { list.push(url); onChange(list.slice()); draw(); }));
          grid.append(add);
        };
        draw(); wrap.append(grid); break;
      }
      case 'strings': {
        let list = Array.isArray(value) ? value.slice() : [];
        const box = document.createElement('div'); box.className = 'list';
        const draw = () => {
          box.innerHTML = '';
          list.forEach((s, i) => {
            const row = document.createElement('div'); row.className = 'list-row';
            const inp = document.createElement('input'); inp.value = s;
            inp.addEventListener('input', () => { list[i] = inp.value; onChange(list.slice()); });
            row.append(inp, rowButtons(list, i, () => { onChange(list.slice()); draw(); }));
            box.append(row);
          });
          const b = document.createElement('button'); b.type = 'button'; b.className = 'btn ghost add-btn'; b.textContent = '+ ' + (f.add || 'Add');
          b.addEventListener('click', () => { list.push(''); onChange(list.slice()); draw(); box.querySelectorAll('input')[list.length - 1]?.focus(); });
          box.append(b);
        };
        draw(); wrap.append(box); break;
      }
      case 'kv': {
        let list = Array.isArray(value) ? value.map((r) => ({ ...r })) : [];
        const box = document.createElement('div'); box.className = 'list';
        const draw = () => {
          box.innerHTML = '';
          list.forEach((r, i) => {
            const row = document.createElement('div'); row.className = 'list-row kv';
            const a = document.createElement('input'); a.value = r.key || ''; a.placeholder = f.kl || 'Name';
            const b = document.createElement('input'); b.value = r.value || ''; b.placeholder = f.vl || 'Value';
            a.addEventListener('input', () => { list[i].key = a.value; onChange(list.map((x) => ({ ...x }))); });
            b.addEventListener('input', () => { list[i].value = b.value; onChange(list.map((x) => ({ ...x }))); });
            row.append(a, b, rowButtons(list, i, () => { onChange(list.map((x) => ({ ...x }))); draw(); }));
            box.append(row);
          });
          const add = document.createElement('button'); add.type = 'button'; add.className = 'btn ghost add-btn'; add.textContent = '+ ' + (f.add || 'Add');
          add.addEventListener('click', () => { list.push({ key: '', value: '' }); onChange(list.map((x) => ({ ...x }))); draw(); });
          box.append(add);
        };
        draw(); wrap.append(box); break;
      }
      case 'objects': {
        let list = Array.isArray(value) ? value.map((r) => ({ ...r })) : [];
        const box = document.createElement('div'); box.className = 'objlist';
        const draw = () => {
          box.innerHTML = '';
          list.forEach((obj, i) => {
            const card = document.createElement('div'); card.className = 'obj';
            const head = document.createElement('div'); head.className = 'obj-head';
            head.innerHTML = '<span class="obj-num">' + (i + 1) + '</span>';
            head.append(rowButtons(list, i, () => { onChange(list.map((x) => ({ ...x }))); draw(); }));
            card.append(head);
            const grid = document.createElement('div'); grid.className = 'obj-grid';
            f.item.forEach((sf) => {
              const cell = document.createElement('div'); cell.className = 'fld' + (sf.wide ? ' wide' : '');
              cell.innerHTML = '<label>' + esc(sf.label) + '</label>';
              cell.append(control(sf, obj[sf.k], (v, silent) => { list[i][sf.k] = v; onChange(list.map((x) => ({ ...x })), silent); }));
              if (sf.help) cell.insertAdjacentHTML('beforeend', '<span class="hint">' + esc(sf.help) + '</span>');
              grid.append(cell);
            });
            card.append(grid); box.append(card);
          });
          const add = document.createElement('button'); add.type = 'button'; add.className = 'btn ghost add-btn'; add.textContent = '+ ' + (f.add || 'Add');
          add.addEventListener('click', () => { const o = {}; f.item.forEach((sf) => { if (sf.type === 'checkbox') o[sf.k] = true; if (sf.type === 'select') o[sf.k] = sf.options[0].value; }); list.push(o); onChange(list.map((x) => ({ ...x }))); draw(); });
          box.append(add);
        };
        draw(); wrap.append(box); break;
      }
      case 'slug': {
        const row = document.createElement('div'); row.className = 'slug-row';
        row.innerHTML = '<span>' + esc(f.prefix || '/') + '</span>';
        const i = document.createElement('input'); i.value = value ?? ''; i.className = 'slug-input';
        i.addEventListener('input', () => { slugTouched = true; onChange(slugify(i.value)); });
        i.addEventListener('blur', () => { i.value = slugify(i.value); });
        row.append(i); wrap.append(row); break;
      }
      case 'computed': {
        const o = document.createElement('output'); o.className = 'computed'; o.dataset.k = f.k; o.textContent = f.compute(data, meta); wrap.append(o); break;
      }
      default: {
        const i = document.createElement('input'); i.value = value ?? '';
        if (f.list) { const id = 'dl-' + f.k.replace(/\W/g, ''); i.setAttribute('list', id); wrap.insertAdjacentHTML('beforeend', '<datalist id="' + id + '">' + f.list.map((v) => '<option value="' + esc(v) + '">').join('') + '</datalist>'); }
        i.addEventListener('input', () => onChange(i.value)); wrap.prepend(i);
      }
    }
    return wrap;
  }

  function rowButtons(list, i, after) {
    const b = document.createElement('div'); b.className = 'row-tools';
    b.innerHTML = '<button type="button" data-a="u" title="Move up">↑</button><button type="button" data-a="d" title="Move down">↓</button><button type="button" data-a="x" title="Remove" class="del">✕</button>';
    b.addEventListener('click', (e) => {
      const a = e.target.closest('button')?.dataset.a; if (!a) return;
      if (a === 'x') list.splice(i, 1);
      if (a === 'u' && i > 0) [list[i - 1], list[i]] = [list[i], list[i - 1]];
      if (a === 'd' && i < list.length - 1) [list[i + 1], list[i]] = [list[i], list[i + 1]];
      after();
    });
    return b;
  }

  /* ---------- build the form ---------- */
  const schema = SCHEMAS[P.kind];
  const form = document.createElement('div'); form.className = 'editor';
  const fieldEls = {};
  schema.forEach((g, gi) => {
    const sec = document.createElement('section'); sec.className = 'sec open';
    sec.innerHTML = '<div class="sec-head static"><span class="sec-num">' + String(gi + 1).padStart(2, '0') + '</span><span class="sec-title">' + esc(g.title) + '</span></div>';
    const body = document.createElement('div'); body.className = 'sec-body form-grid';
    g.fields.forEach((f) => {
      const cell = document.createElement('div'); cell.className = 'fld' + (f.wide || ['images', 'objects', 'kv'].includes(f.type) ? ' wide' : '');
      cell.innerHTML = '<label>' + esc(f.label) + (f.req ? ' <em>*</em>' : '') + '</label>';
      cell.append(control(f, get(f.k), (v, silent) => {
        set(f.k, v);
        if (f.k === 'name' || f.k === 'title') autoSlug();
        if (!silent) markDirty();
      }));
      if (f.help) cell.insertAdjacentHTML('beforeend', '<span class="hint">' + esc(f.help) + '</span>');
      cell.insertAdjacentHTML('beforeend', '<span class="err" hidden></span>');
      fieldEls[f.k] = { cell, f };
      body.append(cell);
    });
    sec.append(body); form.append(sec);
  });

  function autoSlug() {
    if (slugTouched) return;
    const s = slugify(get(P.kind === 'product' ? 'name' : 'title'));
    set('slug', s);
    const inp = form.querySelector('.slug-input'); if (inp) inp.value = s;
  }
  function refreshComputed() {
    form.querySelectorAll('output.computed').forEach((o) => { const f = fieldEls[o.dataset.k]?.f; if (f) o.textContent = f.compute(data, meta); });
  }
  function refreshShowIf() {
    Object.values(fieldEls).forEach(({ cell, f }) => { if (f.showIf) cell.hidden = !f.showIf(data, meta); });
  }

  /* ---------- side panel: live preview + actions ---------- */
  const side = document.createElement('aside'); side.className = 'editor-side';
  side.innerHTML = '<div class="card pv"><div class="pv-img"></div><div class="pv-body"><b class="pv-title"></b><span class="pv-sub"></span><span class="pv-price"></span></div></div>';
  function preview() {
    const img = imgUrl(data.image);
    side.querySelector('.pv-img').innerHTML = img ? '<img src="' + esc(img) + '" alt="">' : '';
    side.querySelector('.pv-title').textContent = data.name || data.title || (P.kind === 'product' ? 'New product' : 'New article');
    if (P.kind === 'product') {
      side.querySelector('.pv-sub').textContent = [data.brand, P.options.categories[data.category]].filter(Boolean).join(' · ');
      const disc = +data.originalPrice > +data.price ? ' <s>₹' + Number(data.originalPrice).toLocaleString('en-IN') + '</s>' : '';
      side.querySelector('.pv-price').innerHTML = data.price ? '₹' + Number(data.price).toLocaleString('en-IN') + disc : '';
    } else {
      side.querySelector('.pv-sub').textContent = [data.tag, data.date].filter(Boolean).join(' · ');
      side.querySelector('.pv-price').textContent = '';
    }
  }

  const bar = document.createElement('div'); bar.className = 'editor-bar';
  bar.innerHTML = '<button type="button" class="btn lime" data-a="save">Save</button>'
    + (P.originalId ? (P.kind === 'product' ? '<button type="button" class="btn ghost" data-a="dup">Duplicate</button>' : '') + '<button type="button" class="btn ghost danger" data-a="del">Delete</button>' : '')
    + '<span class="hint">Saved changes go live when you click <b>Publish</b>.</span>';
  side.append(bar);

  const layout = document.createElement('div'); layout.className = 'editor-layout';
  layout.append(form, side);
  holder.append(layout);
  refreshShowIf(); preview();

  function showErrors(errs) {
    Object.values(fieldEls).forEach(({ cell }) => { const e = cell.querySelector('.err'); e.hidden = true; cell.classList.remove('has-err'); });
    let first = null;
    Object.entries(errs || {}).forEach(([k, msg]) => {
      const fe = fieldEls[k] || fieldEls['meta.' + k];
      if (!fe) { toast(msg, 'err'); return; }
      const e = fe.cell.querySelector('.err'); e.textContent = msg; e.hidden = false; fe.cell.classList.add('has-err');
      first = first || fe.cell;
    });
    if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  bar.addEventListener('click', async (e) => {
    const a = e.target.closest('button')?.dataset.a; if (!a) return;
    const btn = e.target.closest('button');
    if (a === 'save') {
      btn.disabled = true; btn.textContent = 'Saving…';
      const body = { originalId: P.originalId, meta };
      body[P.kind] = data;
      const r = await api(P.kind + '-save', body);
      btn.disabled = false; btn.textContent = 'Save';
      if (!r.ok) { showErrors(r.errors); if (!r.errors) toast(r.error || 'Save failed.', 'err'); else toast('Please fix the highlighted fields.', 'err'); return; }
      showErrors({}); dirty = false; bar.classList.remove('dirty');
      setPending(r.pending || 0);
      toast('Saved! Click Publish to make it live.');
      if (r.id !== P.originalId) { location.href = '/admin/?p=' + P.kind + '&id=' + encodeURIComponent(r.id); }
    }
    if (a === 'del') {
      if (!confirm('Delete this ' + (P.kind === 'product' ? 'product' : 'article') + '? It disappears from the website at the next Publish.')) return;
      const r = await api(P.kind + '-delete', { id: P.originalId });
      if (r.ok) { dirty = false; setPending(r.pending || 0); location.href = '/admin/?p=' + P.kind + 's'; } else toast(r.error || 'Delete failed.', 'err');
    }
    if (a === 'dup') {
      if (dirty && !confirm('You have unsaved changes. Duplicate the last saved version?')) return;
      const r = await api('product-duplicate', { id: P.originalId });
      if (r.ok) { dirty = false; setPending(r.pending || 0); location.href = '/admin/?p=product&id=' + encodeURIComponent(r.id); } else toast(r.error || 'Failed.', 'err');
    }
  });

  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
