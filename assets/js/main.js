/* Gurajo Paris Business — front-end behaviour.
   No inline handlers (strict CSP). DOM built with textContent only (no innerHTML with data). */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const meta = (name) => (document.querySelector(`meta[name="${name}"]`) || {}).content || '';
  const BASE = meta('base-path');
  const CSRF = meta('csrf-token');
  const inr = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 });
  const fmtMoney = (paise, cur = '₹') => cur + inr.format(Math.round(paise) / 100);

  function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') node.className = v;
      else if (k === 'text') node.textContent = v;
      else node.setAttribute(k, v);
    }
    children.flat().forEach((c) => c != null && node.append(c.nodeType ? c : document.createTextNode(String(c))));
    return node;
  }

  function svgIcon(name, cls = '') {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'icon ' + cls);
    svg.setAttribute('aria-hidden', 'true');
    const use = document.createElementNS(ns, 'use');
    use.setAttribute('href', '#i-' + name);
    svg.append(use);
    return svg;
  }

  function swatchSvg(hex) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 16 16');
    svg.setAttribute('aria-hidden', 'true');
    const c = document.createElementNS(ns, 'circle');
    c.setAttribute('cx', '8'); c.setAttribute('cy', '8'); c.setAttribute('r', '7');
    c.setAttribute('fill', /^#[0-9a-f]{6}$/i.test(hex) ? hex : '#888888');
    c.setAttribute('stroke', 'rgba(0,0,0,.18)');
    svg.append(c);
    return svg;
  }

  // Product photo thumbnail (falls back to a colour dot)
  function thumbOrSwatch(item) {
    if (item.img && /^\/[A-Za-z0-9_\-\/.]+$/.test(item.img)) return el('img', { src: item.img, alt: '', loading: 'lazy' });
    return swatchSvg(item.hex);
  }

  async function api(path, data = null) {
    const opts = {
      method: data ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF, Accept: 'application/json' },
    };
    if (data) opts.body = data instanceof FormData ? data : new URLSearchParams(data);
    const res = await fetch(BASE + '/' + path.replace(/^\//, ''), opts);
    let json = {};
    try { json = await res.json(); } catch (_) { json = { ok: false, message: 'Unexpected response. Please refresh.' }; }
    if (!res.ok && json.ok === undefined) json.ok = false;
    return json;
  }

  // ---------- Toasts ----------
  const toastStack = $('[data-toasts]');
  function toast(msg, isError = false) {
    if (!toastStack || !msg) return;
    const t = el('div', { class: 'toast' + (isError ? ' is-error' : ''), role: 'status' }, svgIcon(isError ? 'close' : 'check'), el('span', { text: msg }));
    toastStack.append(t);
    setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 300); }, 3800);
  }

  // ---------- Overlays (drawers, search) ----------
  const scrim = $('[data-scrim]');
  let openPanel = null;
  let lastFocus = null;

  function openOverlay(id) {
    const panel = document.getElementById(id);
    if (!panel) return;
    if (openPanel) closeOverlay();
    lastFocus = document.activeElement;
    panel.hidden = false;
    if (scrim) scrim.hidden = false;
    document.body.style.overflow = 'hidden';
    openPanel = panel;
    $$(`[data-open="${id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'true'));
    const focusable = panel.querySelector('input, button, a[href]');
    if (focusable) setTimeout(() => focusable.focus(), 50);
    if (id === 'cart-drawer') loadMiniCart();
  }

  function closeOverlay() {
    if (!openPanel) return;
    $$(`[data-open="${openPanel.id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'false'));
    openPanel.hidden = true;
    openPanel = null;
    if (scrim) scrim.hidden = true;
    document.body.style.overflow = '';
    const f = $('.filters.is-open');
    if (f) f.classList.remove('is-open');
    if (lastFocus) lastFocus.focus();
  }

  document.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-open]');
    if (opener) { e.preventDefault(); openOverlay(opener.dataset.open); return; }
    if (e.target.closest('[data-close]') || e.target === scrim) {
      closeOverlay();
      closeFilters();
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { closeOverlay(); closeFilters(); closeMega(true); }
  });

  // ---------- Header ----------
  const header = $('[data-header]');
  const toTop = $('[data-to-top]');
  const onScroll = () => {
    const y = window.scrollY;
    if (header) header.classList.toggle('is-scrolled', y > 10);
    if (toTop) toTop.hidden = y < 700;
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
  if (toTop) toTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));

  // Men category dropdown
  const mega = $('.has-mega');
  function closeMega(restoreFocus = false) {
    if (!mega?.classList.contains('is-open')) return;
    if (restoreFocus && mega.contains(document.activeElement)) $('.mega-trigger', mega).focus();
    mega.classList.remove('is-open');
    $('.mega-trigger', mega).setAttribute('aria-expanded', 'false');
  }
  if (mega) {
    const trigger = $('.mega-trigger', mega);
    trigger.addEventListener('click', () => {
      const open = !mega.classList.contains('is-open');
      mega.classList.toggle('is-open', open);
      trigger.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (e) => { if (!mega.contains(e.target)) closeMega(); });
    document.addEventListener('focusin', (e) => { if (!mega.contains(e.target)) closeMega(); });
    window.matchMedia('(max-width: 1024px)').addEventListener('change', () => closeMega());
  }

  // ---------- Live search ----------
  const searchInput = $('[data-live-search]');
  const searchBox = $('[data-search-results]');
  if (searchInput && searchBox) {
    let timer = null;
    let seq = 0;
    searchInput.addEventListener('input', () => {
      clearTimeout(timer);
      const q = searchInput.value.trim();
      if (q.length < 2) { searchBox.replaceChildren(); return; }
      timer = setTimeout(async () => {
        const my = ++seq;
        const res = await api('api/search.php?q=' + encodeURIComponent(q));
        if (my !== seq) return;
        searchBox.replaceChildren();
        if (!res.items || !res.items.length) {
          searchBox.append(el('p', { class: 'muted', text: 'No matches. Press Enter to search the full catalogue.' }));
          return;
        }
        res.items.forEach((it) => {
          searchBox.append(el('a', { class: 'search-hit', href: it.url },
            el('span', { class: 'mini-thumb' }, thumbOrSwatch(it)),
            el('span', {}, el('strong', { text: it.name }), el('small', { text: it.cat + ' · ' + it.price }))));
        });
        if (res.total > res.items.length) {
          searchBox.append(el('a', { class: 'search-more', href: res.more, text: `See all ${res.total} results →` }));
        }
      }, 220);
    });
  }

  // ---------- Cart count + mini cart ----------
  function setCount(selector, n) {
    $$(selector).forEach((c) => {
      c.textContent = String(n);
      c.hidden = !n;
      c.classList.remove('bump'); void c.offsetWidth; c.classList.add('bump');
    });
  }

  const mini = $('[data-minicart]');
  const miniFoot = $('[data-minicart-foot]');

  function renderMiniCart(cart) {
    if (!mini || !cart) return;
    setCount('[data-cart-count]', cart.units);
    mini.replaceChildren();
    if (!cart.lines.length) {
      mini.append(el('div', { class: 'mini-empty' }, svgIcon('bag'),
        el('p', { text: 'Your basket is empty.' }),
        el('a', { class: 'btn btn-primary', href: BASE + '/shop.php', text: 'Continue shopping' })));
      if (miniFoot) miniFoot.hidden = true;
      return;
    }
    cart.lines.forEach((l) => {
      const rm = el('button', { type: 'button', class: 'icon-btn mini-remove', 'aria-label': 'Remove ' + l.name + ' ' + l.size }, svgIcon('trash'));
      rm.addEventListener('click', async () => {
        rm.disabled = true;
        const res = await api('api/cart.php', { action: 'remove', key: l.key, _csrf: CSRF });
        renderMiniCart(res.cart);
      });
      mini.append(el('div', { class: 'mini-line' },
        el('span', { class: 'mini-thumb' }, thumbOrSwatch(l)),
        el('div', {}, el('a', { href: l.url, text: l.name }), el('small', { text: `Size ${l.size} · ${l.qty} × ${l.price}` })),
        el('div', {}, el('strong', { text: l.total }), rm)));
    });
    if (miniFoot) {
      miniFoot.hidden = false;
      $('[data-minicart-subtotal]').textContent = cart.subtotal;
      $('[data-minicart-total]').textContent = cart.total;
      $('[data-minicart-discount-row]').hidden = !cart.discount;
      $('[data-minicart-discount]').textContent = cart.discount;
      const hint = $('[data-minicart-hint]');
      hint.textContent = cart.hint;
      hint.hidden = !cart.hint;
    }
  }

  async function loadMiniCart() {
    const res = await api('api/cart.php');
    renderMiniCart(res.cart);
  }

  // ---------- Wishlist ----------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-wish]');
    if (!btn) return;
    e.preventDefault();
    btn.disabled = true;
    const id = btn.dataset.wish;
    const res = await api('api/wishlist.php', { product_id: id, _csrf: CSRF });
    btn.disabled = false;
    if (!res.ok) { toast(res.message || 'Could not update wishlist.', true); return; }
    $$(`[data-wish="${CSS.escape(id)}"]`).forEach((b) => {
      b.classList.toggle('is-on', res.on);
      b.setAttribute('aria-pressed', String(res.on));
    });
    setCount('[data-wish-count]', res.count);
    toast(res.message);
    if (!res.on && btn.closest('[data-wishlist-page]')) {
      const card = btn.closest('.product-card');
      if (card) card.remove();
      if (!$('[data-wishlist-page] .product-card')) window.location.reload();
    }
  });

  // ---------- Quantity steppers ----------
  document.addEventListener('click', (e) => {
    const step = e.target.closest('.qty [data-step]');
    if (!step) return;
    const input = $('input', step.closest('.qty'));
    if (!input || input.disabled) return;
    const min = Number(input.min || 0);
    const max = input.max !== '' ? Number(input.max) : Infinity;
    const next = Math.min(max, Math.max(min, (parseInt(input.value, 10) || 0) + Number(step.dataset.step)));
    input.value = String(next);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  // ---------- Size matrix (product page) ----------
  const matrix = $('[data-matrix]');
  let addAfterLogin = false;
  const auth = $('#customer-auth');
  if (auth) {
    const card = $('.gate-card', auth);
    const error = $('.alert-error', auth);
    const success = $('[data-auth-success]', auth);
    const tabs = $$('.gate-tabs a', card);
    let busy = false;
    $$('[data-view-price]').forEach(link => link.addEventListener('click', event => {
      event.preventDefault();
      addAfterLogin = false;
      auth.showModal();
    }));
    auth.addEventListener('click', (event) => {
      const link = event.target.closest('.gate-tabs a, .gate-switch a, .gate-done a');
      if (!link) return;
      event.preventDefault();
      if (busy) return;
      const register = new URL(link.href).searchParams.get('tab') === 'register';
      success.hidden = true;
      card.hidden = false;
      error.hidden = true;
      tabs.forEach((tab, i) => {
        const active = i === Number(register);
        tab.classList.toggle('is-on', active);
        tab.setAttribute('aria-selected', String(active));
      });
      $$('[data-auth-panel]', card).forEach(panel => {
        panel.hidden = panel.dataset.authPanel !== (register ? 'register' : 'login');
      });
      auth.scrollTop = 0;
    });
    auth.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      const form = event.target;
      const button = $('button[type="submit"]', form);
      busy = button.disabled = error.hidden = true;
      try {
        const result = await api('login.php', new FormData(form));
        if (!result.ok) throw new Error(result.message || 'Please refresh and try again.');
        if (result.submitted) {
          form.reset();
          card.hidden = true;
          $('[data-signup-mail-error]', success).hidden = result.emailSent !== false;
          success.hidden = false;
          auth.scrollTop = 0;
          $('a', success).focus();
        } else if (result.csrf) {
          if (addAfterLogin && matrix) {
            matrix.elements._csrf.value = result.csrf;
            matrix.submit();
          } else {
            location.reload();
          }
        }
      } catch (err) {
        error.textContent = err.message;
        error.hidden = false;
        auth.scrollTop = 0;
      } finally {
        busy = button.disabled = false;
      }
    });
  }

  if (matrix) {
    const price = Number(matrix.dataset.price);
    const moq = Number(matrix.dataset.moq);
    const cur = matrix.dataset.currency || '₹';
    let tiers = [];
    try { tiers = JSON.parse(matrix.dataset.tiers || '[]').sort((a, b) => a[0] - b[0]); } catch (_) { tiers = []; }
    const inputs = $$('input[type="number"]', matrix);
    const unitsEl = $('[data-m-units]', matrix);
    const totalEl = $('[data-m-total]', matrix);
    const note = $('[data-m-note]', matrix);
    const submit = $('[data-m-submit]', matrix);
    const defaultNote = note.textContent;
    const recalc = () => {
      let units = 0;
      inputs.forEach((i) => {
        let v = parseInt(i.value, 10);
        if (Number.isNaN(v) || v < 0) v = 0;
        const max = Number(i.max || 0);
        if (v > max) { v = max; i.value = String(max); }
        units += v;
      });
      unitsEl.textContent = String(units);
      if (totalEl) totalEl.textContent = fmtMoney(units * price, cur);
      // Messages only appear when a minimum order or volume tiers are configured.
      note.classList.remove('is-warn', 'is-ok');
      note.textContent = defaultNote;
      if (units && moq > 1 && units < moq) {
        note.textContent = `Minimum order for this product is ${moq} pcs — add ${moq - units} more.`;
        note.classList.add('is-warn');
      } else if (units && tiers.length) {
        const next = tiers.find((t) => units < t[0]);
        if (next) {
          note.textContent = `Add ${next[0] - units} more pcs to your cart to get ${next[1]}% off.`;
          note.classList.add('is-ok');
        }
      }
      note.hidden = note.textContent === '';
      submit.disabled = units === 0 && (!auth || !inputs.some(input => !input.disabled));
    };
    matrix.addEventListener('input', recalc);
    $('[data-m-clear]', matrix).addEventListener('click', () => { inputs.forEach((i) => { if (!i.disabled) i.value = '0'; }); recalc(); });

    matrix.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (auth) {
        addAfterLogin = inputs.some(input => Number(input.value) > 0);
        auth.showModal();
        return;
      }
      submit.disabled = true;
      const res = await api('api/cart.php', new FormData(matrix));
      if (res.ok) {
        inputs.forEach((i) => { if (!i.disabled) i.value = '0'; });
        recalc();
        toast(res.message);
        renderMiniCart(res.cart);
        openOverlay('cart-drawer');
      } else {
        toast(res.message || 'Could not add to basket.', true);
        submit.disabled = false;
      }
    });
    recalc();
  }

  // ---------- Shop: sort, filters, view ----------
  $$('[data-autosubmit]').forEach((s) => s.addEventListener('change', () => s.form.submit()));

  const filterForm = $('[data-filter-form]');
  const filters = $('#filters');
  function closeFilters() {
    if (filters && filters.classList.contains('is-open')) {
      filters.classList.remove('is-open');
      if (scrim && !openPanel) scrim.hidden = true;
      document.body.style.overflow = '';
    }
  }
  if (filterForm) {
    filterForm.addEventListener('change', (e) => {
      // Desktop: apply instantly. Mobile drawer: wait for "Apply".
      if (window.innerWidth > 1024 && e.target.matches('input[type="checkbox"], input[type="radio"]')) filterForm.submit();
    });
    // Drop empty params for clean URLs
    filterForm.addEventListener('submit', () => {
      $$('input[type="number"]', filterForm).forEach((i) => { if (!i.value) i.disabled = true; });
    });
    const openBtn = $('[data-filters-open]');
    if (openBtn) openBtn.addEventListener('click', () => {
      filters.classList.add('is-open');
      if (scrim) scrim.hidden = false;
      document.body.style.overflow = 'hidden';
    });
    const closeBtn = $('[data-filters-close]');
    if (closeBtn) closeBtn.addEventListener('click', closeFilters);
  }

  const grid = $('[data-product-grid]');
  $$('[data-view]').forEach((a) => a.addEventListener('click', (e) => {
    if (!grid) return;
    e.preventDefault();
    const list = a.dataset.view === 'list';
    grid.classList.toggle('is-list', list);
    $$('[data-view]').forEach((x) => x.classList.toggle('is-on', x === a));
    $$('input[name="view"]').forEach((i) => i.remove());
    history.replaceState(null, '', a.href);
    $$('.pagination a').forEach((p) => {
      const u = new URL(p.href, location.href);
      if (list) u.searchParams.set('view', 'list'); else u.searchParams.delete('view');
      p.href = u.toString();
    });
  }));

  // ---------- Gallery ----------
  const gallery = $('[data-gallery]');
  if (gallery) {
    const thumbs = $$('[data-thumb]', gallery);
    const slides = $$('[data-slide]', gallery);
    const main = $('.gallery-main', gallery);
    let current = 0;

    const show = (i) => {
      current = (i + slides.length) % slides.length;
      slides.forEach((s, k) => s.classList.toggle('is-on', k === current));
      thumbs.forEach((x, k) => { x.classList.toggle('is-on', k === current); x.setAttribute('aria-selected', String(k === current)); });
      if (thumbs[current]) thumbs[current].scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };
    thumbs.forEach((t, k) => t.addEventListener('click', () => show(k)));
    $$('[data-gallery-step]', gallery).forEach((b) => b.addEventListener('click', (e) => {
      e.stopPropagation();
      show(current + Number(b.dataset.galleryStep));
    }));

    // Swipe on touch screens
    let startX = null;
    main.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; }, { passive: true });
    main.addEventListener('touchend', (e) => {
      if (startX === null) return;
      const dx = e.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 40 && slides.length > 1) show(current + (dx < 0 ? 1 : -1));
      startX = null;
    });

    // Full-screen viewer
    const srcs = slides.map((s) => { const img = $('img', s); return img ? img.getAttribute('src') : null; }).filter(Boolean);
    if (srcs.length) {
      main.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        let at = current;
        const img = el('img', { src: srcs[at], alt: '' });
        const count = el('span', { class: 'lb-count' });
        const close = el('button', { type: 'button', class: 'lb-close', 'aria-label': 'Close' }, svgIcon('close'));
        const box = el('div', { class: 'lightbox', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Product image' }, img, close, count);
        const go = (n) => { at = (n + srcs.length) % srcs.length; img.src = srcs[at]; count.textContent = `${at + 1} / ${srcs.length}`; };
        if (srcs.length > 1) {
          const p = el('button', { type: 'button', class: 'lb-prev', 'aria-label': 'Previous image' }, svgIcon('chev-left'));
          const n = el('button', { type: 'button', class: 'lb-next', 'aria-label': 'Next image' }, svgIcon('chev-right'));
          p.addEventListener('click', (ev) => { ev.stopPropagation(); go(at - 1); });
          n.addEventListener('click', (ev) => { ev.stopPropagation(); go(at + 1); });
          box.append(p, n);
        }
        const onKey = (ev) => {
          if (ev.key === 'Escape') shut();
          if (ev.key === 'ArrowRight') go(at + 1);
          if (ev.key === 'ArrowLeft') go(at - 1);
        };
        const shut = () => { box.remove(); document.removeEventListener('keydown', onKey); document.body.style.overflow = ''; show(at); };
        close.addEventListener('click', shut);
        box.addEventListener('click', (ev) => { if (ev.target === box) shut(); });
        document.addEventListener('keydown', onKey);
        document.body.append(box);
        document.body.style.overflow = 'hidden';
        go(at);
        close.focus();
      });
    }
  }

  // ---------- Tabs ----------
  $$('[data-tabs]').forEach((wrap) => {
    const tabs = $$('[role="tab"]', wrap);
    const select = (tab, focus = false) => {
      tabs.forEach((t) => {
        const on = t === tab;
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        const panel = document.getElementById(t.getAttribute('aria-controls'));
        if (panel) panel.hidden = !on;
      });
      if (focus) tab.focus();
    };
    tabs.forEach((t, i) => {
      t.addEventListener('click', () => select(t));
      t.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight') select(tabs[(i + 1) % tabs.length], true);
        if (e.key === 'ArrowLeft') select(tabs[(i - 1 + tabs.length) % tabs.length], true);
      });
    });
    const openReviews = () => {
      const r = tabs.find((t) => t.getAttribute('aria-controls') === 'reviews');
      if (r) { select(r); wrap.scrollIntoView({ behavior: 'smooth' }); }
    };
    if (location.hash === '#reviews') openReviews();
    $$('a[href="#reviews"]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); openReviews(); }));
  });

  // ---------- AJAX forms (newsletter) ----------
  $$('[data-ajax-form]').forEach((form) => form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('button[type="submit"]', form);
    btn.disabled = true;
    const res = await api(form.getAttribute('action').replace(BASE, ''), new FormData(form));
    btn.disabled = false;
    toast(res.message, !res.ok);
    if (res.ok) form.reset();
  }));

  // ---------- Small enhancements ----------
  $$('[data-progress]').forEach((bar) => {
    requestAnimationFrame(() => { bar.style.width = Math.min(100, Number(bar.dataset.progress) || 0) + '%'; });
  });

  $$('[data-pw-toggle]').forEach((b) => b.addEventListener('click', () => {
    const input = $('input', b.parentElement);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  }));

  $$('[data-strength]').forEach((input) => {
    const meter = input.closest('.field').nextElementSibling;
    if (!meter || !meter.matches('[data-strength-meter]')) return;
    const bar = $('span', meter);
    const label = $('em', meter);
    const original = label.textContent;
    input.addEventListener('input', () => {
      const v = input.value;
      let s = 0;
      if (v.length >= 10) s++;
      if (v.length >= 14) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v)) s++;
      const levels = [['0%', '#9e2a2b', original], ['25%', '#9e2a2b', 'Weak'], ['50%', '#a86a12', 'Fair'], ['75%', '#7a5c30', 'Good'], ['100%', '#2f6b4f', 'Strong'], ['100%', '#2f6b4f', 'Excellent']];
      const [w, c, t] = v ? levels[s] || levels[5] : levels[0];
      bar.style.setProperty('--w', w);
      bar.style.setProperty('--c', c);
      label.textContent = t;
    });
  });

  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
    const once = $('[data-once]', form);
    if (once && !e.defaultPrevented) setTimeout(() => { once.disabled = true; }, 0);
  });
  $$('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  // ---------- Dialogs (size chart) ----------
  $$('[data-open-dialog]').forEach((b) => b.addEventListener('click', () => {
    const d = document.getElementById(b.dataset.openDialog);
    if (d && typeof d.showModal === 'function') d.showModal();
  }));
  $$('dialog').forEach((d) => {
    d.addEventListener('click', (e) => {
      if (e.target === d || e.target.closest('[data-close-dialog]')) d.close();
    });
  });

  // ---------- Confirm on individual submit buttons ----------
  $$('[data-confirm-click]').forEach((b) => b.addEventListener('click', (e) => {
    if (!window.confirm(b.dataset.confirmClick)) e.preventDefault();
  }));

  // ---------- Admin: Team — hide permission ticks when role is Admin ----------
  $$('[data-role-select]').forEach((sel) => {
    const wrap = sel.form ? $('[data-perm-wrap]', sel.form) : null;
    if (!wrap) return;
    const sync = () => { wrap.hidden = sel.value === 'admin'; };
    sel.addEventListener('change', sync);
    sync();
  });

  // ---------- Admin: photo upload box ----------
  $$('[data-upload-input]').forEach((input) => {
    const drop = input.closest('.upload-drop');
    const label = drop ? $('strong', drop) : null;
    const original = label ? label.textContent : '';
    input.addEventListener('change', () => {
      if (!label) return;
      const n = input.files ? input.files.length : 0;
      label.textContent = n ? `${n} photo${n > 1 ? 's' : ''} selected` : original;
    });
    if (drop) {
      ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, () => drop.classList.add('is-drag')));
      ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, () => drop.classList.remove('is-drag')));
    }
  });

  // ---------- Admin: live size chart preview ----------
  const chartInput = $('[data-chart-input]');
  const chartPreview = $('[data-chart-preview]');
  if (chartInput && chartPreview) {
    const render = () => {
      const lines = chartInput.value.split(/\r?\n/).map((l) => l.trim()).filter(Boolean).slice(0, 31);
      const rows = lines.map((l) => l.split(',').slice(0, 8).map((c) => c.trim().slice(0, 30)));
      const head = rows.shift() || [];
      const table = el('table', { class: 'size-table' });
      const thead = el('thead', {}, el('tr', {}, head.map((h) => el('th', { scope: 'col', text: h }))));
      const tbody = el('tbody', {}, rows.map((r) => el('tr', {}, r.map((c, i) => el(i ? 'td' : 'th', i ? { text: c } : { scope: 'row', text: c })))));
      table.append(thead, tbody);
      chartPreview.replaceChildren(el('div', { class: 'table-scroll' }, table));
    };
    chartInput.addEventListener('input', render);
  }
})();
