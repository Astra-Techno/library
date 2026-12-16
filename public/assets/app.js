/*
 * Library app: small, dependency-free enhancements.
 * Every page works without this file; it makes the phone version feel like an app:
 *  - pages swap in place (no white flash), with back/forward support
 *  - book details open in a bottom sheet
 *  - swipe a lent book left to mark it returned
 *  - barcode scanning with the camera where the browser supports it
 *  - toasts with Undo, confirm prompts, live search, suggestions under search boxes, offline app shell
 *  - book and profile photos are shrunk on the phone before upload (small and quick)
 *  - members turn on free reminders on their phone (web push, or the phone app's own push)
 *  - inside a phone app (AppifyWeb24 and similar): Android back closes sheets, pull to refresh,
 *    slide between screens, a short vibration on lend and return
 *  - with no connection, the last loaded lists show, marked as saved earlier
 */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const token = () => $('meta[name="csrf-token"]')?.content || '';
  const base = $('meta[name="base-path"]')?.content || '';
  const sameOrigin = (url) => { try { return new URL(url, location.href).origin === location.origin; } catch { return false; } };
  const root = document.documentElement;
  const installed = navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
  // AppifyWeb24 puts window.SaaS on the page inside its app.
  const saas = () => (window.SaaS && typeof window.SaaS.updateUserIdentity === 'function' ? window.SaaS : null);
  const inApp = () => root.classList.contains('in-app') || !!saas();
  const appLike = () => inApp() || installed;
  // Added to the home screen: like the phone app, the screen does not bounce when pulled (see app.css).
  if (installed) root.classList.add('is-installed');
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode */ } },
    del(k) { try { localStorage.removeItem(k); } catch { /* private mode */ } },
  };
  const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // A short buzz to confirm lend and return. Phones without a vibration motor (and iPhones) ignore it.
  const buzz = (pattern) => { try { if (navigator.vibrate) navigator.vibrate(pattern); } catch { /* not allowed */ } };

  /* ------------------------------------------------------------ Page swapping */

  let navigating = null;

  // Where we are in this tab's history, so Back slides the right way and the page's
  // own "< Books" link can step back instead of piling up screens.
  const STACK_KEY = 'library-stack';
  let here = (history.state && Number.isInteger(history.state.idx)) ? history.state.idx : 0;
  const stack = (() => { try { return JSON.parse(sessionStorage.getItem(STACK_KEY) || '[]'); } catch { return []; } })();
  const saveStack = () => { try { sessionStorage.setItem(STACK_KEY, JSON.stringify(stack.slice(0, here + 1))); } catch { /* full */ } };
  const samePage = (a, b) => { try { const x = new URL(a, location.href); const y = new URL(b, location.href); return x.pathname === y.pathname && x.search === y.search; } catch { return false; } };

  function pushEntry(state, url) {
    here += 1;
    history.pushState({ ...state, idx: here }, '', url);
    stack[here] = location.href;
    stack.length = here + 1;
    saveStack();
  }

  /*
   * Screens move like a phone app. Before the new screen goes in, a copy of the old one,
   * frozen where it was scrolled to, is kept in a layer on top, then:
   *   fwd   the new screen slides in from the right, the old one drifts left and darkens
   *   back  the old screen slides off to the right and shows the new one under it
   *   up    a form (add a book, new member, edit) rises from the bottom like a sheet
   *   down  leaving a form, it drops away
   *   fade  tabs cross-fade
   * Phones with Reduce Motion on get no movement, and wide screens get a short fade.
   */
  const isFormPage = (u) => { try { return /\/(new|edit)$/.test(new URL(u, location.href).pathname); } catch { return false; } };
  let edgeSwipeAt = 0;
  // The address of the screen on show. On Back the address bar already shows the next one.
  let shownUrl = location.href;
  // iPhone's own swipe from the left edge already moves the screen: don't move it twice.
  document.addEventListener('touchstart', (e) => { if (e.touches[0] && e.touches[0].clientX < 24) edgeSwipeAt = Date.now(); }, { passive: true });

  const MOVES = ['is-moving', 'is-under', 'go-fwd', 'go-back', 'go-up', 'go-down', 'go-fade'];

  function ghostOf(page) {
    if (!page || reducedMotion() || window.innerWidth >= 768) return null;
    const box = page.getBoundingClientRect();
    const layer = document.createElement('div');
    layer.className = 'page-ghost';
    layer.setAttribute('aria-hidden', 'true');
    const copy = page.cloneNode(true);
    copy.removeAttribute('id');
    copy.classList.remove('is-loading', 'is-skeleton', ...MOVES);
    $$('[id]', copy).forEach((el) => el.removeAttribute('id'));
    $$('.skeleton', copy).forEach((el) => el.replaceWith());
    copy.setAttribute('inert', '');
    Object.assign(copy.style, { top: box.top + 'px', left: box.left + 'px', width: box.width + 'px', right: 'auto', margin: '0' });
    layer.append(copy);
    return layer;
  }

  function animatePage(dir, ghost) {
    const page = $('#page');
    if (!page || !dir || reducedMotion()) { if (ghost) ghost.replaceWith(); return; }
    page.classList.remove(...MOVES);
    if (dir === 'fade' || !ghost) {
      page.classList.add('go-fade');
      page.addEventListener('animationend', () => page.classList.remove('go-fade'), { once: true });
      return;
    }
    ghost.classList.add('go-' + dir);
    page.classList.add('is-moving', 'go-' + dir);
    if (dir === 'back' || dir === 'down') page.classList.add('is-under');
    document.body.append(ghost);
    let ended = false;
    const end = () => {
      if (ended) return;
      ended = true;
      ghost.replaceWith();
      page.classList.remove(...MOVES);
    };
    (dir === 'back' || dir === 'down' ? ghost.firstElementChild : page).addEventListener('animationend', end, { once: true });
    setTimeout(end, 700);
  }

  // Grey placeholder rows while a slow page loads, in place of a blank or frozen screen.
  function showSkeleton() {
    const page = $('#page');
    if (!page || page.classList.contains('is-skeleton')) return;
    const sk = document.createElement('div');
    sk.className = 'skeleton';
    sk.setAttribute('aria-hidden', 'true');
    sk.innerHTML = '<div class="sk sk-title"></div><div class="sk sk-search"></div>'
      + '<div class="sk-list">' + '<div class="sk-row"><div class="sk sk-thumb"></div><div class="sk-lines"><div class="sk sk-line"></div><div class="sk sk-line sk-short"></div></div></div>'.repeat(6) + '</div>';
    page.append(sk);
    page.classList.add('is-skeleton');
    page.setAttribute('aria-busy', 'true');
  }

  async function visit(url, { push = true, method = 'GET', body = null, dir = null } = {}) {
    if (navigating) navigating.abort();
    const ctl = new AbortController();
    navigating = ctl;
    const page = $('#page');
    const moving = method === 'GET' && !samePage(url, location.href);
    page && page.classList.add('is-loading');
    const skel = moving ? setTimeout(showSkeleton, 180) : null;
    try {
      const res = await fetch(url, {
        method, body, signal: ctl.signal, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'library-app', Accept: 'text/html' },
      });
      const finalUrl = res.url || url;
      const type = res.headers.get('content-type') || '';
      if (!type.includes('text/html')) { location.href = finalUrl; return; }
      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const newShell = $('#shell', doc);
      if (!newShell || document.body.classList.contains('is-bare') !== doc.body.classList.contains('is-bare')) {
        location.href = finalUrl; return;
      }
      document.title = doc.title;
      const meta = $('meta[name="csrf-token"]', doc);
      if (meta) $('meta[name="csrf-token"]').content = meta.content;
      ['who', 'member'].forEach((k) => {
        if (doc.body.dataset[k] !== undefined) document.body.dataset[k] = doc.body.dataset[k];
        else delete document.body.dataset[k];
      });
      if (dir === 'fwd' && isFormPage(finalUrl) && !isFormPage(shownUrl)) dir = 'up';
      else if (dir && dir !== 'fade' && isFormPage(shownUrl) && !isFormPage(finalUrl)) dir = 'down';
      const ghost = dir ? ghostOf(page) : null;
      // The browser would jump to an autofocus box while the screen is still sliding in.
      $$('[autofocus]', newShell).forEach((el) => { el.removeAttribute('autofocus'); el.setAttribute('data-autofocus', ''); });
      $('#shell').replaceWith(newShell);
      syncLook(doc);
      if (push) pushEntry({ swap: true }, finalUrl);
      else if (finalUrl !== location.href) {
        history.replaceState({ swap: true, idx: here }, '', finalUrl);
        stack[here] = location.href; saveStack();
      }
      if (!location.hash) window.scrollTo(0, 0);
      shownUrl = location.href;
      animatePage(dir, ghost);
      enhance();
    } catch (err) {
      if (err.name !== 'AbortError') location.href = url;
    } finally {
      clearTimeout(skel);
      if (navigating === ctl) navigating = null;
      const p = $('#page');
      if (p && p === page && p.classList.contains('is-skeleton')) {
        p.classList.remove('is-skeleton'); p.removeAttribute('aria-busy'); $('.skeleton', p)?.remove();
      }
      p?.classList.remove('is-loading');
    }
  }

  // The library's colour, logo icons and manifest live in <head>: bring them up to date after a page swap,
  // so a change saved in Settings shows straight away.
  function syncLook(doc) {
    const css = 'link[rel="stylesheet"][href*="brand.css"]';
    const fresh = $(css, doc);
    const now = $(css);
    if (fresh && !now) document.head.appendChild(fresh.cloneNode());
    else if (!fresh && now) now.remove();
    else if (fresh && now && fresh.getAttribute('href') !== now.getAttribute('href')) now.setAttribute('href', fresh.getAttribute('href'));
    for (const sel of ['link[rel="manifest"]', 'link[rel="icon"]', 'link[rel="apple-touch-icon"]', 'meta[name="theme-color"][media*="light"]']) {
      const f = $(sel, doc);
      const n = $(sel);
      const attr = n && n.tagName === 'META' ? 'content' : 'href';
      if (f && n && f.getAttribute(attr) !== n.getAttribute(attr)) n.setAttribute(attr, f.getAttribute(attr));
    }
  }

  history.replaceState({ ...(history.state || {}), swap: true, idx: here }, '', location.href);
  stack[here] = location.href;
  saveStack();

  // Step back over an entry we added ourselves (an open sheet or scanner) without reloading anything.
  let quietPop = null;
  function backQuietly() {
    return new Promise((done) => {
      quietPop = done;
      history.back();
      setTimeout(() => { if (quietPop === done) { quietPop = null; done(); } }, 500);
    });
  }

  // Back (the Android back button, a swipe, or the browser's): close what is on top first.
  window.addEventListener('popstate', (e) => {
    const idx = e.state && Number.isInteger(e.state.idx) ? e.state.idx : here - 1;
    const back = idx < here;
    here = idx;
    if (quietPop) { const done = quietPop; quietPop = null; done(); return; }
    if (scanner && !scanner.hidden) { stopScan(); return; }
    if (sheet.open) { closeSheet(false); return; }
    const native = Date.now() - edgeSwipeAt < 1200;
    if (e.state && e.state.swap) visit(location.href, { push: false, dir: native ? null : (back ? 'back' : 'fwd') });
  });

  document.addEventListener('click', async (e) => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (a.target || a.hasAttribute('download') || !sameOrigin(a.href)) return;
    const href = a.getAttribute('href');
    if (href.startsWith('#') || href.startsWith('tel:') || href.startsWith('mailto:')) return;

    // Book details open as a sheet on top of the current page.
    if (a.hasAttribute('data-sheet') && !a.closest('.sheet')) {
      e.preventDefault();
      openSheet(a.href);
      return;
    }
    e.preventDefault();
    if (a.closest('.sheet')) await closeSheet();
    // "< Books" on a details page: when Books is the screen we came from, step back to it.
    if (a.hasAttribute('data-back') && here > 0 && stack[here - 1] && samePage(stack[here - 1], a.href)) {
      history.back();
      return;
    }
    const tab = a.closest('.tabbar, .topnav, .brand');
    if (a.closest('.tabbar')) buzz(8);
    visit(a.href, { dir: tab ? 'fade' : (a.hasAttribute('data-back') ? 'back' : 'fwd') });
  });

  // Forms: GET forms swap in place; POST forms post with fetch and swap the result.
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
    const confirmText = form.getAttribute('data-confirm');
    if (confirmText && !window.confirm(confirmText)) { e.preventDefault(); return; }
    if (form.hasAttribute('data-return')) { e.preventDefault(); markReturned(form); return; }
    if (!sameOrigin(form.action)) return;
    e.preventDefault();
    const method0 = (form.getAttribute('method') || 'GET').toUpperCase();
    if (method0 !== 'GET' && navigator.onLine === false) { toast('You are offline. This needs a connection.', 'error'); return; }
    const data = new FormData(form);
    if (e.submitter && e.submitter.name) data.append(e.submitter.name, e.submitter.value);
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    const inSheet = !!form.closest('.sheet');
    if (method === 'GET') {
      const url = new URL(form.action, location.href);
      url.search = new URLSearchParams(data).toString();
      visit(url.toString(), { dir: url.pathname === location.pathname ? null : 'fwd' });
      return;
    }
    $$('button[type="submit"], button:not([type])', form).forEach((b) => { b.disabled = true; });
    for (const input of $$('input[type="file"][data-photo]', form)) {
      const job = photos.get(input);
      if (!job) continue;
      const small = await job.catch(() => null);
      if (small) data.set(input.name, small.blob, input.name + '.jpg');
    }
    for (const input of $$('input[type="file"][data-logo]', form)) {
      const job = logos.get(input);
      if (!job) continue;
      const made = await job.catch(() => null);
      if (!made) continue;
      data.set(input.name, made.logo, 'logo.png');
      Object.entries(made.icons).forEach(([key, blob]) => data.set('icon_' + key, blob, 'icon-' + key + '.png'));
    }
    if (inSheet) {
      // Actions in the sheet: post, close the sheet, refresh the page underneath.
      data.set('back', location.pathname + location.search);
      await closeSheet();
    }
    const path = new URL(form.action, location.href).pathname;
    const feel = /\/lend$/.test(path) ? 'lend' : /\/return$/.test(path) ? 'return' : null;
    await visit(form.action, { method: 'POST', body: data, push: !inSheet && !form.hasAttribute('data-undo') && !isActionUrl(form.action), dir: isFormPage(location.href) ? 'down' : (form.closest('.desk-flow') ? 'fwd' : null) });
    // Lent or returned: a short buzz, only when the page says it worked.
    if (feel && $('[data-toast].is-ok')) buzz(feel === 'lend' ? [12, 60, 12] : 18);
  });

  // Posting an action redirects back to the page we are on: don't add a history entry.
  const isActionUrl = (u) => /\/(return|extend|undo|remind|renew|block|unblock|toggle|pin|rules|delete|activate|deactivate|find|signup|look|hold|cancel|photo)$/.test(new URL(u, location.href).pathname) || /\/lend$/.test(new URL(u, location.href).pathname);

  /* ------------------------------------------------------------ JSON actions */

  async function postJson(url, extra = {}) {
    const body = new FormData();
    body.append('_token', token());
    Object.entries(extra).forEach(([k, v]) => body.append(k, v));
    let res;
    try {
      res = await fetch(url, {
        method: 'POST', body, credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'library-app' },
      });
    } catch {
      throw new Error('No connection. Please try again when you are online.');
    }
    let json = {};
    try { json = await res.json(); } catch { /* not JSON */ }
    if (!res.ok || json.ok === false) throw new Error(json.message || 'Something went wrong. Please try again.');
    return json;
  }

  async function markReturned(form) {
    const li = form.closest('li');
    try {
      const json = await postJson(form.action);
      buzz(18);
      toast(json.message || 'Returned.');
      if (li) {
        const badge = $('[data-status]', li);
        if (badge) { badge.className = 'st is-returned'; badge.textContent = 'Back on the shelf'; }
        li.classList.remove('is-open');
        const list = li.closest('[data-list]') || li.closest('.list');
        const keep = new URLSearchParams(location.search).get('filter') === null && location.pathname.endsWith('/books');
        if (keep) {
          // On the full list the book stays, now "on the shelf".
          setTimeout(() => visit(location.href, { push: false }), 900);
        } else {
          setTimeout(() => { li.classList.add('is-gone'); setTimeout(() => { li.remove(); if (list && !list.children.length) visit(location.href, { push: false }); }, 350); }, 600);
        }
      }
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  /* ------------------------------------------------------------ Toasts */

  let toastTimer = null;
  function toast(text, type = 'ok') {
    $$('[data-toast]').forEach((t) => t.remove());
    const el = document.createElement('div');
    el.className = 'toast is-' + type;
    el.setAttribute('role', 'status');
    el.setAttribute('data-toast', '');
    const span = document.createElement('span');
    span.textContent = text;
    const x = document.createElement('button');
    x.type = 'button'; x.className = 'toast-x'; x.setAttribute('aria-label', 'Close'); x.setAttribute('data-toast-close', '');
    x.textContent = '×';
    el.append(span, x);
    $('#shell').append(el);
    armToast(el, type === 'error' ? 6000 : 3500);
  }

  function armToast(el, ms) {
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => dismiss(el), ms);
  }
  function dismiss(el) {
    if (!el || !el.isConnected) return;
    el.classList.add('is-leaving');
    setTimeout(() => el.remove(), 260);
  }
  document.addEventListener('click', (e) => {
    const x = e.target.closest('[data-toast-close]');
    if (x) dismiss(x.closest('[data-toast]'));
  });

  /* ------------------------------------------------------------ Bottom sheet */

  const sheet = $('#sheet');
  const sheetBody = sheet ? $('.sheet-body', sheet) : null;

  async function openSheet(url) {
    if (!sheet || typeof sheet.showModal !== 'function') { visit(url); return; }
    try {
      const res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'library-app' } });
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const content = $('[data-sheet-content]', doc);
      if (!content) { visit(url); return; }
      sheetBody.replaceChildren(document.importNode(content, true));
      sheet.dataset.url = url;
      sheet.classList.remove('is-closing');
      if (!sheet.open) {
        sheet.showModal();
        pushEntry({ sheet: true }, location.href);
      }
      sheetBody.scrollTop = 0;
    } catch {
      visit(url);
    }
  }

  // Close the sheet. Unless Back already did, also step back over the sheet's history entry,
  // so the next Back goes to the previous screen and not to an empty step.
  function closeSheet(viaHistory = true) {
    if (!sheet || !sheet.open || sheet.classList.contains('is-closing')) return Promise.resolve();
    sheet.classList.add('is-closing');
    setTimeout(() => { sheet.close(); sheet.classList.remove('is-closing'); sheetBody.replaceChildren(); }, 200);
    return viaHistory && history.state && history.state.sheet ? backQuietly() : Promise.resolve();
  }

  if (sheet) {
    sheet.addEventListener('click', (e) => { if (e.target === sheet) closeSheet(); });
    sheet.addEventListener('cancel', (e) => { e.preventDefault(); closeSheet(); });
    // Drag the sheet down to close it.
    let startY = null; let dy = 0;
    sheet.addEventListener('touchstart', (e) => {
      if (sheetBody.scrollTop > 0 && !e.target.closest('.sheet-grip')) return;
      startY = e.touches[0].clientY; dy = 0;
    }, { passive: true });
    sheet.addEventListener('touchmove', (e) => {
      if (startY === null) return;
      dy = e.touches[0].clientY - startY;
      if (dy > 0) sheet.style.transform = `translateY(${dy}px)`;
    }, { passive: true });
    sheet.addEventListener('touchend', () => {
      if (startY === null) return;
      sheet.style.transform = '';
      if (dy > 110) closeSheet();
      startY = null;
    });
  }

  /* ------------------------------------------------------------ Swipe to return */

  const ACTION_W = 104;
  let swipe = null;

  document.addEventListener('touchstart', (e) => {
    const li = e.target.closest('.swipe.can-swipe');
    $$('.swipe.is-open').forEach((o) => { if (o !== li) o.classList.remove('is-open'); });
    if (!li || e.target.closest('.swipe-action')) return;
    const t = e.touches[0];
    swipe = { li, row: $('.row', li), x: t.clientX, y: t.clientY, dx: 0, locked: null, open: li.classList.contains('is-open') };
  }, { passive: true });

  document.addEventListener('touchmove', (e) => {
    if (!swipe) return;
    const t = e.touches[0];
    const dx = t.clientX - swipe.x;
    const dy = t.clientY - swipe.y;
    if (swipe.locked === null) {
      if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
      swipe.locked = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
      if (swipe.locked === 'x') swipe.li.classList.add('is-dragging');
    }
    if (swipe.locked !== 'x') return;
    const startX = swipe.open ? -ACTION_W : 0;
    swipe.dx = Math.min(0, Math.max(-ACTION_W * 1.6, startX + dx));
    swipe.row.style.transform = `translateX(${swipe.dx}px)`;
  }, { passive: true });

  document.addEventListener('touchend', () => {
    if (!swipe) return;
    const s = swipe; swipe = null;
    s.li.classList.remove('is-dragging');
    s.row.style.transform = '';
    if (s.locked !== 'x') return;
    if (s.dx < -ACTION_W * 1.4) {
      // A long swipe returns the book straight away.
      s.li.classList.add('is-open');
      markReturned($('.swipe-action', s.li));
    } else {
      s.li.classList.toggle('is-open', s.dx < -ACTION_W / 2);
    }
    // Stop the click that follows a swipe from opening the book.
    const block = (ev) => { ev.preventDefault(); ev.stopPropagation(); };
    s.row.addEventListener('click', block, { capture: true, once: true });
    setTimeout(() => s.row.removeEventListener('click', block, { capture: true }), 400);
  });

  /* ------------------------------------------------------------ Barcode scanner */

  const canScan = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
  const scanner = $('#scanner');
  let stream = null; let scanLoop = null;

  async function startScan(target, failText) {
    if (!scanner) return;
    try {
      const formats = await window.BarcodeDetector.getSupportedFormats();
      const detector = new window.BarcodeDetector({ formats: formats.filter((f) => /ean|upc|code|itf|qr/.test(f)) });
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
      const video = $('video', scanner);
      video.srcObject = stream;
      scanner.hidden = false;
      pushEntry({ scanner: true }, location.href);
      await video.play();
      const tick = async () => {
        if (!stream) return;
        try {
          const codes = await detector.detect(video);
          if (codes.length) {
            const value = codes[0].rawValue;
            stopScan(true);
            buzz(40);
            target.value = value;
            const form = target.form;
            if (form && target.type === 'search') form.requestSubmit ? form.requestSubmit() : form.submit();
            return;
          }
        } catch { /* keep trying */ }
        scanLoop = requestAnimationFrame(tick);
      };
      tick();
    } catch {
      stopScan(true);
      toast(failText || 'Could not open the camera. Type the barcode instead.', 'error');
    }
  }

  function stopScan(viaHistory = false) {
    if (scanLoop) cancelAnimationFrame(scanLoop);
    scanLoop = null;
    if (stream) stream.getTracks().forEach((t) => t.stop());
    stream = null;
    const wasOpen = scanner && !scanner.hidden;
    if (scanner) scanner.hidden = true;
    if (viaHistory && wasOpen && history.state && history.state.scanner) backQuietly();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-scan]');
    if (btn) {
      e.preventDefault();
      const sel = btn.getAttribute('data-scan');
      const target = sel ? $(sel) : btn.closest('label, .input-btn')?.querySelector('input');
      if (target) startScan(target, btn.dataset.fail);
    }
    if (e.target.closest('[data-scan-close]')) stopScan(true);
  });

  /* ------------------------------------------------------------ Book and profile photos */

  // A phone photo is several MB. Shrink it to a small JPEG here, show it, and send that instead.
  const photos = new WeakMap();
  const PHOTO_SIDE = 640;

  function readAsDataUrl(file) {
    return new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = no; r.readAsDataURL(file); });
  }
  function loadImage(src) {
    return new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = src; });
  }
  async function shrinkPhoto(file) {
    const img = await loadImage(await readAsDataUrl(file));
    const scale = Math.min(1, PHOTO_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
    const w = Math.max(1, Math.round(img.naturalWidth * scale));
    const h = Math.max(1, Math.round(img.naturalHeight * scale));
    const canvas = document.createElement('canvas');
    canvas.width = w; canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);
    ctx.drawImage(img, 0, 0, w, h);
    const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.8));
    if (!blob) throw new Error('no blob');
    return { blob, preview: canvas.toDataURL('image/jpeg', 0.7) };
  }

  document.addEventListener('change', (e) => {
    const input = e.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('input[type="file"][data-photo]')) return;
    const file = input.files && input.files[0];
    const pick = input.closest('.photo-pick');
    const box = pick ? $('[data-photo-preview]', pick) : null;
    if (!file) { photos.delete(input); return; }
    pick?.classList.add('is-busy');
    const job = shrinkPhoto(file);
    photos.set(input, job);
    job.then(({ preview }) => {
      if (!box) return;
      const img = document.createElement('img');
      img.className = input.dataset.photo === 'avatar' ? 'avatar avatar-lg avatar-img' : 'cover cover-lg cover-img';
      img.alt = 'The new photo';
      img.src = preview;
      box.replaceChildren(img);
      const remove = pick.querySelector('input[name="remove_cover"], input[name="remove_photo"]');
      if (remove) remove.checked = false;
    }).catch(() => {
      // The browser can't read this file (for example some HEIC photos): send it as it is and let the server decide.
      photos.delete(input);
    }).finally(() => pick?.classList.remove('is-busy'));
  });

  /* ------------------------------------------------------------ The library's logo and colour (Settings) */

  // The phone shrinks the logo (keeping a see-through background) and makes the
  // app icons from it, so the server needs no picture library.
  const logos = new WeakMap();
  const LOGO_SIDE = 512;
  const ICONS = { 192: [192, 0.78], 512: [512, 0.78], maskable: [512, 0.56] };
  const toPng = (canvas) => new Promise((ok, no) => canvas.toBlob((b) => (b ? ok(b) : no(new Error('no blob'))), 'image/png'));

  async function makeLogo(file) {
    const img = await loadImage(await readAsDataUrl(file));
    const w0 = img.naturalWidth; const h0 = img.naturalHeight;
    const scale = Math.min(1, LOGO_SIDE / Math.max(w0, h0));
    const logo = document.createElement('canvas');
    logo.width = Math.max(1, Math.round(w0 * scale)); logo.height = Math.max(1, Math.round(h0 * scale));
    logo.getContext('2d').drawImage(img, 0, 0, logo.width, logo.height);
    const icons = {};
    for (const [key, [size, fill]] of Object.entries(ICONS)) {
      const c = document.createElement('canvas');
      c.width = size; c.height = size;
      const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, size, size);
      const k = (size * fill) / Math.max(w0, h0);
      const w = Math.round(w0 * k); const h = Math.round(h0 * k);
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(img, Math.round((size - w) / 2), Math.round((size - h) / 2), w, h);
      icons[key] = await toPng(c);
    }
    return { logo: await toPng(logo), icons, preview: logo.toDataURL('image/png') };
  }

  document.addEventListener('change', (e) => {
    const input = e.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('input[type="file"][data-logo]')) return;
    const file = input.files && input.files[0];
    const pick = input.closest('.logo-pick');
    const box = pick ? $('[data-logo-preview]', pick) : null;
    if (!file) { logos.delete(input); return; }
    pick?.classList.add('is-busy');
    const job = makeLogo(file);
    logos.set(input, job);
    job.then(({ preview }) => {
      if (!box) return;
      const img = document.createElement('img');
      img.className = 'logo'; img.alt = 'The new logo'; img.src = preview;
      box.replaceChildren(img);
      const remove = pick.querySelector('input[name="remove_logo"]');
      if (remove) remove.checked = false;
    }).catch(() => {
      // The browser can't read this file: send it as it is and let the server decide.
      logos.delete(input);
    }).finally(() => pick?.classList.remove('is-busy'));
  });

  // Colour: a ready-made swatch or any colour; the Save button shows it straight away.
  function previewColor(form, hex) {
    if (!/^#[0-9a-f]{6}$/i.test(hex)) return;
    const n = parseInt(hex.slice(1), 16);
    form.style.setProperty('--primary', hex);
    form.style.setProperty('--primary-rgb', [(n >> 16) & 255, (n >> 8) & 255, n & 255].join(', '));
    $$('[data-set-color]', form).forEach((b) => {
      const on = b.getAttribute('data-set-color').toLowerCase() === hex.toLowerCase();
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-set-color]');
    if (!btn) return;
    const form = btn.closest('form');
    const field = form && $('input[name="brand_color"]', form);
    if (!field) return;
    field.value = btn.getAttribute('data-set-color').toLowerCase();
    previewColor(form, field.value);
  });
  document.addEventListener('input', (e) => {
    const field = e.target;
    if (field instanceof HTMLInputElement && field.name === 'brand_color' && field.form) previewColor(field.form, field.value);
  });

  /* ------------------------------------------------------------ Copy a link */

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    const field = $(btn.getAttribute('data-copy'));
    if (!field) return;
    try {
      await navigator.clipboard.writeText(field.value);
      toast('Link copied.');
    } catch {
      field.focus(); field.select();
      toast('Press and hold the link to copy it.');
    }
  });


  /* ------------------------------------------------------------ Desk steps: voice search, receipt, text size */

  const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
  const TEXT_KEY = 'desk-text-size';
  if (store.get(TEXT_KEY) === 'big') root.classList.add('d-text-big');

  document.addEventListener('click', (e) => {
    const voice = e.target.closest('[data-voice]');
    if (voice) {
      e.preventDefault();
      const input = $(voice.dataset.voice);
      if (!input || !Speech) return;
      const label = $('span', voice);
      const idle = voice.dataset.idle || (label ? label.textContent : '');
      voice.dataset.idle = idle;
      const fail = voice.dataset.fail || 'Voice search does not work on this phone. Please type.';
      let rec;
      try { rec = new Speech(); } catch { toast(fail, 'error'); return; }
      const lang = voice.closest('[lang]')?.getAttribute('lang') || root.lang;
      rec.lang = lang === 'ta' ? 'ta-IN' : 'en-IN';
      rec.interimResults = false;
      rec.maxAlternatives = 1;
      const done = () => { voice.classList.remove('is-listening'); if (label) label.textContent = idle; };
      rec.onresult = (ev) => {
        const said = ((ev.results[0] && ev.results[0][0] && ev.results[0][0].transcript) || '').trim();
        done();
        if (!said) return;
        input.value = said;
        if (input.form) (input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit());
      };
      rec.onerror = () => { done(); toast(fail, 'error'); };
      rec.onend = done;
      voice.classList.add('is-listening');
      if (label) label.textContent = voice.dataset.listening || idle;
      try { rec.start(); } catch { done(); }
      return;
    }
    if (e.target.closest('[data-print]')) { e.preventDefault(); window.print(); return; }
    const size = e.target.closest('[data-text-size]');
    if (size) {
      e.preventDefault();
      const big = size.dataset.textSize === 'big';
      root.classList.toggle('d-text-big', big);
      store.set(TEXT_KEY, big ? 'big' : 'normal');
      markTextSize();
    }
  });

  function markTextSize() {
    const big = root.classList.contains('d-text-big');
    $$('[data-text-size]').forEach((b) => {
      const on = (b.dataset.textSize === 'big') === big;
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.classList.toggle('is-on', on);
    });
  }

  function deskSetup() {
    if (Speech) $$('[data-voice]').forEach((b) => { b.hidden = false; });
    if (typeof window.print === 'function') $$('[data-print]').forEach((b) => { b.hidden = false; });
    markTextSize();
    if ($('#page .d-result.is-ok')) buzz([40, 60, 40]);
  }

  /* ------------------------------------------------------------ Suggestions as you type */

  // Search boxes with data-suggest show a short list of matching books or members under the box.
  // Tapping one goes straight to it (data-pick-book / data-pick-member, with {id} for its number);
  // pressing Search still shows the full results, as before.
  const suggestCache = new Map();
  let suggestSeq = 0;

  function setupSuggest(input) {
    if (input.dataset.suggestOn) return;
    input.dataset.suggestOn = '1';
    const form = input.form;
    const field = input.closest('.search, .d-field') || input;
    const id = 'suggest-' + (++suggestSeq);
    const box = document.createElement('ul');
    box.className = 'suggest' + (input.dataset.suggestDesk ? ' is-desk' : '');
    box.id = id;
    box.setAttribute('role', 'listbox');
    box.setAttribute('aria-label', input.dataset.suggestLabel || 'Suggestions');
    box.hidden = true;
    (form || field.parentNode).classList.add('has-suggest');
    field.insertAdjacentElement('afterend', box);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', id);
    input.setAttribute('aria-expanded', 'false');

    let timer = null;
    let ctl = null;
    let active = -1;
    let shownFor = '';

    const rows = () => $$('[role="option"]:not([aria-disabled="true"])', box);
    const place = () => {
      // Line the list up with the box itself (the Search button may sit beside it).
      box.style.top = (field.offsetTop + field.offsetHeight + 6) + 'px';
      box.style.left = field.offsetLeft + 'px';
      box.style.width = field.offsetWidth + 'px';
    };
    const close = () => {
      box.hidden = true;
      active = -1;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
    };
    const mark = (i) => {
      const list = rows();
      list.forEach((r, n) => r.classList.toggle('is-active', n === i));
      active = i;
      if (list[i]) {
        input.setAttribute('aria-activedescendant', list[i].id);
        list[i].scrollIntoView({ block: 'nearest' });
      } else input.removeAttribute('aria-activedescendant');
    };
    const pickUrl = (item) => {
      const tpl = input.dataset[item.kind === 'member' ? 'pickMember' : 'pickBook'] || '';
      return tpl.replace(/\{id\}|%7Bid%7D/gi, String(item.id));
    };

    // The words typed, in bold, wherever they appear in the name. Text only, never HTML.
    function highlight(el, text, q) {
      const at = q ? text.toLocaleLowerCase().indexOf(q.toLocaleLowerCase()) : -1;
      if (at < 0) { el.textContent = text; return; }
      const b = document.createElement('b');
      b.textContent = text.slice(at, at + q.length);
      el.append(text.slice(0, at), b, text.slice(at + q.length));
    }

    function render(data, q) {
      box.replaceChildren();
      active = -1;
      const items = data.items || [];
      if (!items.length) {
        const li = document.createElement('li');
        li.className = 'suggest-none';
        li.textContent = input.dataset.suggestNone || 'Nothing matches yet. Keep typing.';
        box.append(li);
      }
      const onlyFree = !!input.dataset.suggestFree;
      items.forEach((item, n) => {
        const li = document.createElement('li');
        const usable = !onlyFree || item.free;
        const row = document.createElement(usable ? 'a' : 'div');
        row.className = 'suggest-row' + (usable ? '' : ' is-disabled');
        row.id = id + '-' + n;
        row.setAttribute('role', 'option');
        if (usable) {
          row.href = pickUrl(item);
          if (item.kind === 'book' && input.dataset.suggestSheet) row.setAttribute('data-sheet', '');
        } else row.setAttribute('aria-disabled', 'true');
        let pic;
        if (item.img) {
          pic = document.createElement('img');
          pic.src = item.img; pic.alt = ''; pic.loading = 'lazy'; pic.decoding = 'async';
          pic.className = item.kind === 'member' ? 'avatar avatar-img' : 'cover cover-img';
        } else {
          pic = document.createElement('span');
          pic.className = (item.kind === 'member' ? 'avatar' : 'cover') + ' tone-' + (item.tone || 'slate');
          pic.setAttribute('aria-hidden', 'true');
          pic.textContent = item.letters || '?';
        }
        const main = document.createElement('span');
        main.className = 'suggest-main';
        const title = document.createElement('span');
        title.className = 'suggest-title';
        highlight(title, item.title || '', q);
        main.append(title);
        if (item.sub) {
          const sub = document.createElement('span');
          sub.className = 'suggest-sub';
          highlight(sub, item.sub, q);
          main.append(sub);
        }
        row.append(pic, main);
        if (item.badge && item.badge.label) {
          const badge = document.createElement('span');
          badge.className = (input.dataset.suggestDesk ? 'd-status' : 'badge') + ' is-' + item.badge.key;
          badge.textContent = item.badge.label;
          row.append(badge);
        }
        li.append(row);
        box.append(li);
      });
      if (data.more && form) {
        const li = document.createElement('li');
        const all = document.createElement('button');
        all.type = 'button';
        all.className = 'suggest-all';
        all.textContent = input.dataset.suggestMore || 'See all results';
        all.addEventListener('click', () => { close(); form.requestSubmit ? form.requestSubmit() : form.submit(); });
        li.append(all);
        box.append(li);
      }
      place();
      box.hidden = false;
      shownFor = q;
      input.setAttribute('aria-expanded', 'true');
    }

    async function look() {
      const q = input.value.trim();
      if (!q) { close(); shownFor = ''; return; }
      const url = new URL(input.dataset.suggestUrl || (base + '/suggest'), location.href);
      url.searchParams.set('q', q);
      url.searchParams.set('type', input.dataset.suggest || 'all');
      for (const [k, attr] of [['filter', 'suggestFilter'], ['for', 'suggestFor'], ['desk', 'suggestDesk']]) {
        if (input.dataset[attr]) url.searchParams.set(k, input.dataset[attr]);
      }
      const key = url.toString();
      if (suggestCache.has(key)) { render(suggestCache.get(key), q); return; }
      if (ctl) ctl.abort();
      ctl = new AbortController();
      try {
        const res = await fetch(key, {
          signal: ctl.signal, credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'library-app' },
        });
        if (!res.ok) { close(); return; }
        const data = await res.json();
        if (suggestCache.size > 60) suggestCache.delete(suggestCache.keys().next().value);
        suggestCache.set(key, data);
        // Only show it if the box still says the same thing.
        if (input.value.trim() === q && document.activeElement === input) render(data, q);
      } catch {
        // No connection or a newer word typed: leave the box as it is. Search still works.
      }
    }

    input.addEventListener('input', () => {
      clearTimeout(timer);
      if (!input.value.trim()) { close(); shownFor = ''; return; }
      timer = setTimeout(look, 160);
    });
    input.addEventListener('focus', () => {
      if (input.value.trim() && input.value.trim() === shownFor && box.children.length) { place(); box.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    });
    input.addEventListener('keydown', (e) => {
      if (box.hidden) return;
      const list = rows();
      if (e.key === 'ArrowDown') { e.preventDefault(); mark(Math.min(list.length - 1, active + 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark(Math.max(-1, active - 1)); }
      else if (e.key === 'Escape') { e.preventDefault(); close(); }
      else if (e.key === 'Enter' && active >= 0 && list[active]) { e.preventDefault(); const a = list[active]; close(); a.click(); }
      else if (e.key === 'Enter') close();
    });
    // Keep the cursor in the box while a suggestion is tapped, by finger or mouse, so the
    // box never loses focus mid-tap; close when the person moves on.
    box.addEventListener('pointerdown', (e) => e.preventDefault());
    box.addEventListener('mousedown', (e) => e.preventDefault());
    box.addEventListener('click', (e) => { if (e.target.closest('a.suggest-row')) close(); });
    input.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== input) close(); }, 150));
    window.addEventListener('resize', () => { if (!box.hidden) place(); });
    if (form) form.addEventListener('submit', close);
  }

  /* ------------------------------------------------------------ Per-page setup */

  let liveTimer = null;

  /* ------------------------------------------------------------ Native touches */

  // A small title bar fades in once the big title scrolls away, like iPhone's Settings.
  let navWatch = null;
  function setupNavbar() {
    if (navWatch) { navWatch.disconnect(); navWatch = null; }
    const bar = $('[data-navbar]');
    const h1 = $('#page .head h1, #page .hero2 h1, #page .d-h1');
    if (!bar || !h1 || !('IntersectionObserver' in window)) return;
    $('.navbar-title', bar).textContent = h1.textContent.trim();
    $$('.back', bar).forEach((b) => b.replaceWith());
    const back = $('#page .back');
    if (back) {
      const copy = back.cloneNode(true);
      copy.setAttribute('tabindex', '-1');
      bar.prepend(copy);
    }
    navWatch = new IntersectionObserver(([entry]) => {
      const show = !entry.isIntersecting && entry.boundingClientRect.top < 0;
      bar.classList.toggle('is-shown', show);
      bar.setAttribute('aria-hidden', show ? 'false' : 'true');
    }, { threshold: 0 });
    navWatch.observe(h1);
  }

  // Lists that can be swiped peek once to show the hidden Take back button.
  function swipeHint() {
    if (store.get('library-swipe-hint') || reducedMotion()) return;
    const li = $('[data-swipe-hint] .swipe.can-swipe');
    if (!li) return;
    store.set('library-swipe-hint', '1');
    li.classList.add('is-hint');
    li.addEventListener('animationend', () => li.classList.remove('is-hint'), { once: true });
  }

  // Search remembers the last few things looked for on this phone.
  const RECENT_KEY = 'library-recent';
  const recentList = () => { try { return JSON.parse(store.get(RECENT_KEY) || '[]').filter((x) => typeof x === 'string'); } catch { return []; } };
  function setupRecent() {
    const form = $('form[data-recent-form]');
    if (!form) return;
    const input = $('input[name="q"]', form);
    const q = (input?.value || '').trim();
    if (q) store.set(RECENT_KEY, JSON.stringify([q, ...recentList().filter((x) => x.toLowerCase() !== q.toLowerCase())].slice(0, 6)));
    const box = $('[data-recent]');
    if (!box) return;
    const items = recentList();
    const ul = $('[data-recent-list]', box);
    ul.textContent = '';
    items.forEach((text) => {
      const li = document.createElement('li');
      const a = document.createElement('a');
      a.className = 'row';
      const url = new URL(form.action, location.href);
      url.searchParams.set('q', text);
      a.href = url.pathname + url.search;
      const ic = document.createElement('span');
      ic.className = 'mi mi-grey';
      ic.innerHTML = '<svg class="icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/></svg>';
      const label = document.createElement('span');
      label.className = 'mi-label';
      label.textContent = text;
      a.append(ic, label);
      li.append(a);
      ul.append(li);
    });
    box.hidden = items.length === 0;
    const clear = $('[data-recent-clear]', box);
    if (clear) clear.onclick = () => { store.del(RECENT_KEY); box.hidden = true; };
  }

  function nativeTouches() {
    setupNavbar();
    swipeHint();
    setupRecent();
  }

  function enhance() {
    if (canScan) $$('[data-scan]').forEach((b) => { b.hidden = false; });
    deskSetup();
    nativeTouches();

    // Toast from the server (after a redirect): fade out, keep Undo working for 10 seconds.
    const t = $('[data-toast]');
    if (t) armToast(t, t.querySelector('[data-undo]') ? 10000 : 4000);

    // Suggestions under every book and member search box.
    $$('input[data-suggest]').forEach(setupSuggest);

    // Live search on list pages. A box with suggestions shows them while typing and
    // never reloads the page by itself: the list below changes only when the person
    // presses Search, or empties the box to see the whole list again.
    $$('form[data-live] input[type="search"]').forEach((input) => {
      if (input.dataset.suggest) {
        if (!input.value) return;
        input.addEventListener('input', () => {
          clearTimeout(liveTimer);
          if (input.value) return;
          liveTimer = setTimeout(() => {
            if (input.value || navigating) return;
            const url = new URL(input.form.action, location.href);
            url.search = new URLSearchParams(new FormData(input.form)).toString();
            visit(url.toString(), { push: false }).then(() => {
              const again = $('form[data-live] input[type="search"]');
              if (again) again.focus();
            });
          }, 350);
        });
        return;
      }
      input.addEventListener('input', () => {
        clearTimeout(liveTimer);
        liveTimer = setTimeout(() => {
          const form = input.form;
          const url = new URL(form.action, location.href);
          url.search = new URLSearchParams(new FormData(form)).toString();
          visit(url.toString(), { push: false }).then(() => {
            const again = $('form[data-live] input[type="search"]');
            if (again) { again.focus(); again.setSelectionRange(again.value.length, again.value.length); }
          });
        }, 350);
      });
    });

    // Lend: show the due date as the choice changes.
    const lend = $('form[data-lend]');
    if (lend) {
      const line = $('[data-due-line] strong', lend);
      const dateInput = $('#due_date', lend);
      const fmt = (iso) => new Date(iso + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' });
      const update = () => {
        const picked = $('input[name="due"]:checked', lend);
        const custom = picked && picked.value === 'custom';
        lend.classList.toggle('is-custom', custom);
        const iso = custom ? dateInput.value : picked?.dataset.date;
        if (line && iso) line.textContent = fmt(iso);
      };
      lend.addEventListener('change', update);
      update();
    }

    setupPush();
    syncSaas();
    if (inApp()) sendAppToken().catch(() => {});
    offlineBar();
    checkWho();

    // Autofocus does not fire after a swap. On phones only the desk's scan box takes it, once the screen is still.
    const af = $('#page [autofocus], #page [data-autofocus]');
    if (af && (!('ontouchstart' in window) || af.closest('.desk-flow'))) setTimeout(() => af.focus({ preventScroll: true }), 420);
  }

  /* ------------------------------------------------------------ Reminders (web push) */

  const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const LATER_KEY = 'library-push-later';
  const later = () => Date.now() - Number(store.get(LATER_KEY) || 0) < 30 * 864e5;

  function keyBytes(b64) {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
  }
  const sameKey = (sub, key) => {
    const k = sub.options && sub.options.applicationServerKey;
    if (!k) return true;
    const a = new Uint8Array(k); const b = keyBytes(key);
    return a.length === b.length && a.every((v, i) => v === b[i]);
  };
  const deviceName = () => (isIos ? 'iPhone' : /Android/i.test(navigator.userAgent) ? 'Android phone' : 'Computer');

  async function pushRegistration() {
    const reg = await navigator.serviceWorker.getRegistration(base + '/');
    return reg || navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' });
  }

  async function sendSubscription(sub) {
    const j = sub.toJSON();
    return postJson(base + '/me/push', { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth, device: deviceName() });
  }

  async function setupPush() {
    const box = $('[data-push]');
    if (!box || box.dataset.ready) return;
    box.dataset.ready = '1';
    const prompt = box.dataset.mode === 'prompt';
    const key = box.dataset.key;
    const state = $('[data-push-state]', box);
    const btn = (name) => $('[data-push-' + name + ']', box);
    const show = (names) => ['on', 'off', 'test', 'later'].forEach((n) => { btn(n).hidden = !names.includes(n); });
    if (box.hasAttribute('data-push-app')) { setupAppPush(box, { prompt, state, btn, show }); return; }

    const render = (mode) => {
      const ios = $('[data-push-ios]', box);
      if (ios) ios.hidden = mode !== 'ios';
      if (mode === 'on') { state.textContent = 'On. You will get an alert before a book is due, and if one is late.'; show(['test', 'off']); }
      else if (mode === 'off') { state.textContent = 'Get a free alert before a book is due, and if one is late.'; show(prompt ? ['on', 'later'] : ['on']); }
      else if (mode === 'blocked') { state.textContent = 'Alerts are blocked for this app. Allow notifications for it in your phone’s settings, then come back here.'; show([]); }
      else if (mode === 'ios') { state.textContent = 'Get a free alert before a book is due, and if one is late.'; show(prompt ? ['later'] : []); }
      else { state.textContent = 'This browser can’t show alerts. Your due dates are always here in the app.'; show([]); }
      // On the home page the box only asks; once it's on (or can't be) the profile page has it.
      box.hidden = prompt ? !((mode === 'off' || mode === 'ios') && !later()) : false;
    };

    if (!canPush) { render(isIos && !installed ? 'ios' : 'none'); return; }
    if (Notification.permission === 'denied') { render('blocked'); return; }
    let reg = null; let sub = null;
    try {
      reg = await pushRegistration();
      sub = await reg.pushManager.getSubscription();
      if (sub && !sameKey(sub, key)) { await sub.unsubscribe(); sub = null; }
      // The phone has reminders on but the library lost track (new phone list, restored data): tell it again.
      if (sub && Notification.permission === 'granted' && box.dataset.phones === '0') await sendSubscription(sub);
    } catch { /* show the button anyway */ }
    render(sub && Notification.permission === 'granted' ? 'on' : 'off');

    const busy = (on) => $$('button', box).forEach((b) => { b.disabled = on; });

    btn('on').addEventListener('click', async () => {
      busy(true);
      try {
        const answer = await Notification.requestPermission();
        if (answer !== 'granted') { render(answer === 'denied' ? 'blocked' : 'off'); return; }
        reg = reg || await pushRegistration();
        await navigator.serviceWorker.ready;
        sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) });
        const json = await sendSubscription(sub);
        box.dataset.phones = '1';
        toast(json.message || 'Reminders are on.');
        render('on');
        if (prompt) box.hidden = true;
      } catch (err) {
        // Our server's own words when it refused; the browser's errors are not for people.
        toast(err.name === 'Error' && err.message ? err.message : 'Could not turn reminders on. Please try again.', 'error');
      } finally { busy(false); }
    });

    btn('off').addEventListener('click', async () => {
      busy(true);
      try {
        const current = sub || (reg && await reg.pushManager.getSubscription());
        if (current) {
          const endpoint = current.endpoint;
          await current.unsubscribe().catch(() => {});
          const json = await postJson(base + '/me/push/off', { endpoint });
          toast(json.message || 'Reminders are off.');
        }
        sub = null;
        render('off');
      } catch (err) { toast(err.message, 'error'); } finally { busy(false); }
    });

    btn('test').addEventListener('click', async () => {
      busy(true);
      try { const json = await postJson(base + '/me/push/test'); toast(json.message || 'Sent.'); }
      catch (err) { toast(err.message, 'error'); } finally { busy(false); }
    });

    btn('later').addEventListener('click', () => {
      store.set(LATER_KEY, String(Date.now()));
      box.hidden = true;
    });
  }

  /* ------------------------------------------------------------ Reminders inside the phone app */

  /*
   * Inside AppifyWeb24 (or a similar app that wraps this website) web push usually
   * does not work. The app hands the page its own push token instead, by calling
   *     window.LibraryApp.setPushToken(token, 'android' | 'ios')
   * or, before this script has loaded, by setting
   *     window.libraryPushToken = { token, platform }
   * or by firing  document.dispatchEvent(new CustomEvent('library:push-token', { detail: { token, platform } })).
   * A signed-in member's token is sent to the library, which sends due and late reminders to it.
   */
  const TOKEN_KEY = 'library-app-token';
  const SENT_KEY = 'library-app-token-sent';
  const OFF_KEY = 'library-app-push-off';

  function appToken() {
    try { const t = JSON.parse(store.get(TOKEN_KEY) || 'null'); return t && typeof t.token === 'string' ? t : null; } catch { return null; }
  }

  async function sendAppToken(force = false) {
    const t = appToken();
    const member = document.body.dataset.member;
    if (!t || !member || store.get(OFF_KEY) === member) return false;
    const day = new Date().toISOString().slice(0, 10);
    const key = member + '|' + t.token + '|' + day;
    if (!force && store.get(SENT_KEY) === key) return true;
    await postJson(base + '/me/app-push', { token: t.token, platform: t.platform || 'other' });
    store.set(SENT_KEY, key);
    return true;
  }

  function setPushToken(token, platform) {
    token = String(token || '').trim();
    if (!token) return;
    platform = /^(android|ios)$/i.test(String(platform || '')) ? String(platform).toLowerCase() : (/Android/i.test(navigator.userAgent) ? 'android' : (/iPhone|iPad|iPod/.test(navigator.userAgent) ? 'ios' : 'other'));
    const old = appToken();
    store.set(TOKEN_KEY, JSON.stringify({ token, platform }));
    if (!old || old.token !== token) store.del(SENT_KEY);
    // Only the phone app hands over a token: remember that this is the app, for the server too.
    markApp();
    sendAppToken().catch(() => {}).finally(() => { const box = $('[data-push-app]'); if (box) { delete box.dataset.ready; setupPush(); } });
  }

  function markApp() {
    if (root.classList.contains('in-app')) return;
    root.classList.add('in-app');
    document.cookie = 'library_app=1; Path=/; Max-Age=63072000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }

  /*
   * AppifyWeb24: tell the app who is signed in, so the library's reminders reach only that member
   * (window.SaaS.updateUserIdentity after sign in, clearUserIdentity after sign out). The same id
   * is handed to the library as this phone's "token".
   */
  const SAAS_KEY = 'library-saas-id';
  function syncSaas() {
    const app = saas();
    if (!app) return;
    markApp();
    const who = document.body.dataset.who || '';
    const id = /^m\d+$/.test(who) ? 'member-' + who.slice(1) : '';
    const last = store.get(SAAS_KEY);
    try {
      if (id && last !== id) {
        app.updateUserIdentity(id, '', document.body.dataset.name || '');
        if (typeof app.setUserTags === 'function') app.setUserTags(JSON.stringify(['member']));
        store.set(SAAS_KEY, id);
      } else if (!id && last) {
        if (typeof app.clearUserIdentity === 'function') app.clearUserIdentity();
        store.del(SAAS_KEY);
      }
    } catch { /* the app's bridge failed; try again on the next page */ }
    if (id) {
      const t = appToken();
      if (!t || t.token !== id) setPushToken(id);
    }
  }
  // The app may add window.SaaS a moment after the page loads.
  window.addEventListener('load', syncSaas);
  [1500, 4000].forEach((ms) => setTimeout(syncSaas, ms));

  window.LibraryApp = Object.freeze({ setPushToken, inApp: () => inApp() });
  document.addEventListener('library:push-token', (e) => { if (e.detail) setPushToken(e.detail.token, e.detail.platform); });
  if (window.libraryPushToken && window.libraryPushToken.token) setPushToken(window.libraryPushToken.token, window.libraryPushToken.platform);

  async function setupAppPush(box, { prompt, state, btn, show }) {
    const member = document.body.dataset.member;
    const render = (mode) => {
      if (mode === 'on') { state.textContent = 'On. You will get an alert before a book is due, and if one is late.'; show(['test', 'off']); }
      else if (mode === 'off') { state.textContent = 'Get a free alert before a book is due, and if one is late.'; show(prompt ? ['on', 'later'] : ['on']); }
      else { state.textContent = 'Allow notifications for this app in your phone’s settings to get an alert before a book is due.'; show([]); }
      box.hidden = prompt ? !(mode === 'off' && !later()) : false;
    };
    const busy = (on) => $$('button', box).forEach((b) => { b.disabled = on; });
    const mode = () => (!appToken() ? 'none' : store.get(OFF_KEY) === member ? 'off' : 'on');

    // The library lost track of this phone (new phone list, restored data): tell it again.
    if (mode() === 'on' && box.dataset.phones === '0') await sendAppToken(true).catch(() => {});
    render(mode());
    if (box.dataset.wired) return;
    box.dataset.wired = '1';

    btn('on').addEventListener('click', async () => {
      busy(true);
      try {
        store.del(OFF_KEY);
        await sendAppToken(true);
        toast('Reminders are on for this phone.');
        render('on');
        if (prompt) box.hidden = true;
      } catch (err) { toast(err.message, 'error'); } finally { busy(false); }
    });
    btn('off').addEventListener('click', async () => {
      busy(true);
      try {
        const t = appToken();
        const json = await postJson(base + '/me/app-push/off', { token: t ? t.token : '' });
        store.set(OFF_KEY, member);
        store.del(SENT_KEY);
        toast(json.message || 'Reminders are off.');
        render('off');
      } catch (err) { toast(err.message, 'error'); } finally { busy(false); }
    });
    btn('test').addEventListener('click', async () => {
      busy(true);
      try { const json = await postJson(base + '/me/push/test'); toast(json.message || 'Sent.'); }
      catch (err) { toast(err.message, 'error'); } finally { busy(false); }
    });
    btn('later').addEventListener('click', () => { store.set(LATER_KEY, String(Date.now())); box.hidden = true; });
  }

  /* ------------------------------------------------------------ Pull to refresh (in the app) */

  const ptr = document.createElement('div');
  ptr.className = 'ptr';
  ptr.setAttribute('aria-hidden', 'true');
  ptr.innerHTML = '<span class="ptr-spin"></span>';
  document.body.append(ptr);
  const PTR_AT = 72;
  let pull = null;

  document.addEventListener('touchstart', (e) => {
    if (!appLike() || e.touches.length !== 1 || window.scrollY > 0 || (sheet && sheet.open) || (scanner && !scanner.hidden)) return;
    if (e.target.closest('input, textarea, select, video, .sheet, [data-no-pull]') || document.body.classList.contains('is-bare')) return;
    pull = { y: e.touches[0].clientY, x: e.touches[0].clientX, d: 0, on: false };
  }, { passive: true });

  document.addEventListener('touchmove', (e) => {
    if (!pull) return;
    const dy = e.touches[0].clientY - pull.y;
    const dx = e.touches[0].clientX - pull.x;
    if (!pull.on) {
      if (dy < 10 || Math.abs(dx) > dy || window.scrollY > 0) { if (dy < -4 || Math.abs(dx) > 10) pull = null; return; }
      pull.on = true;
      ptr.classList.add('is-pulling');
    }
    pull.d = Math.min(120, (dy - 10) * 0.5);
    ptr.style.transform = `translate(-50%, ${pull.d}px) rotate(${pull.d * 3}deg)`;
    ptr.classList.toggle('is-ready', pull.d >= PTR_AT * 0.75);
  }, { passive: true });

  document.addEventListener('touchend', () => {
    if (!pull) return;
    const p = pull; pull = null;
    if (!p.on) return;
    ptr.classList.remove('is-pulling', 'is-ready');
    if (p.d >= PTR_AT * 0.75) {
      ptr.classList.add('is-loading');
      ptr.style.transform = '';
      buzz(8);
      visit(location.href, { push: false }).finally(() => { ptr.classList.remove('is-loading'); });
    } else {
      ptr.style.transform = '';
    }
  });

  /* ------------------------------------------------------------ Offline copies */

  // A page from the phone's saved copy (no connection): say so, and when it was saved.
  function offlineBar() {
    const shell = $('#shell');
    const saved = shell && shell.dataset.offlineSaved;
    if (!saved || $('.offline-bar', shell)) return;
    const when = new Date(saved);
    const bar = document.createElement('div');
    bar.className = 'offline-bar';
    bar.setAttribute('role', 'status');
    const sameDay = when.toDateString() === new Date().toDateString();
    const at = isNaN(when) ? '' : (sameDay ? when.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : when.toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }));
    bar.textContent = 'You are offline. This is the copy from ' + (at || 'earlier') + '. Pull down to try again.';
    $('#page', shell)?.prepend(bar);
  }

  // Someone else signed in on this phone: drop the lists kept for the last person.
  function checkWho() {
    const who = document.body.dataset.who || '';
    const last = store.get('library-who');
    if (last !== null && last !== who && navigator.serviceWorker && navigator.serviceWorker.controller) {
      navigator.serviceWorker.controller.postMessage({ type: 'forget-pages' });
    }
    store.set('library-who', who);
  }

  /* ------------------------------------------------------------ PWA */

  const secure = location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname);
  if ('serviceWorker' in navigator && secure) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch(() => {});
    });
  }

  window.addEventListener('offline', () => toast('You are offline. Changes need a connection.', 'error'));

  enhance();
})();
