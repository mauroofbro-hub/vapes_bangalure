/* ==========================================================================
   VAPE HOUSE — real form submissions (saved to MySQL via /api/*.php)
   Handles: Contact page form + newsletter forms on Blog, Deals, Product.
   Runs before the pages' old demo handlers and replaces them.
   ========================================================================== */
(function () {
  const FORMS = {
    'contact-page-form':       { type: 'contact' },
    'newsletter-form':         { type: 'newsletter', source: 'blog' },
    'deals-newsletter-form':   { type: 'newsletter', source: 'deals' },
    'product-newsletter-form': { type: 'newsletter', source: 'product' },
    'footer-newsletter-form':  { type: 'newsletter', source: 'footer' }
  };

  // Hidden "honeypot" field on every form — bots fill it, people don't.
  Object.keys(FORMS).forEach((id) => {
    const form = document.getElementById(id);
    if (!form || form.querySelector('input[name="website"]')) return;
    const trap = document.createElement('input');
    trap.type = 'text';
    trap.name = 'website';
    trap.tabIndex = -1;
    trap.autocomplete = 'off';
    trap.setAttribute('aria-hidden', 'true');
    trap.style.cssText = 'position:absolute;left:-9999px;width:1px;height:1px;opacity:0;';
    form.appendChild(trap);
  });

  function notice(form, text, ok) {
    let box = document.getElementById('vh-form-msg');
    if (!box) {
      box = document.createElement('div');
      box.id = 'vh-form-msg';
      box.className = 'vh-form-msg';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      document.body.appendChild(box);
    }
    box.textContent = text;
    box.classList.toggle('is-ok', !!ok);
    box.classList.toggle('is-err', !ok);
    box.classList.add('is-on');
    clearTimeout(box._t);
    box._t = setTimeout(() => box.classList.remove('is-on'), ok ? 6000 : 8000);
  }

  function collect(form, cfg) {
    const honeypot = form.querySelector('input[name="website"]');
    const base = { website: honeypot ? honeypot.value : '', page: location.pathname };
    if (cfg.type === 'contact') {
      const v = (id) => (document.getElementById(id) || {}).value || '';
      return Object.assign(base, {
        name: v('contact-name').trim(),
        email: v('contact-email').trim(),
        phone: v('contact-phone').trim(),
        subject: v('contact-subject'),
        message: v('contact-message').trim()
      });
    }
    const email = form.querySelector('input[type="email"]');
    return Object.assign(base, { email: email ? email.value.trim() : '', source: cfg.source });
  }

  async function send(form, cfg) {
    const btn = form.querySelector('button[type="submit"], button:not([type])');
    const btnHtml = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.classList.add('is-loading'); btn.innerHTML = '<span>Sending…</span>'; }

    const url = cfg.type === 'contact' ? '/api/contact.php' : '/api/subscribe.php';
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(collect(form, cfg))
      });
      let data = null;
      try { data = await res.json(); } catch (e) { /* not JSON = API not running */ }
      if (!data) throw new Error('offline');
      if (data.ok) {
        form.reset();
        notice(form, data.message || 'Thank you!', true);
      } else {
        notice(form, data.error || 'Something went wrong. Please try again.', false);
      }
    } catch (e) {
      notice(form, 'We couldn’t send this right now. Please try again, or message us on WhatsApp.', false);
    } finally {
      if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); btn.innerHTML = btnHtml; }
    }
  }

  // Capture phase: runs before (and stops) the old demo "thank you" handlers.
  document.addEventListener('submit', (e) => {
    const form = e.target;
    const cfg = form && FORMS[form.id];
    if (!cfg) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (!form.checkValidity()) { form.reportValidity(); return; }
    send(form, cfg);
  }, true);
})();
