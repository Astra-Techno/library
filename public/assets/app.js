/*
 * Library app: small, dependency-free enhancements.
 * Every page works without this file; it makes the phone version feel like an app:
 *  - pages swap in place (no white flash), with back/forward support
 *  - book details open in a bottom sheet
 *  - swipe a lent book left to mark it returned
 *  - barcode scanning with the camera where the browser supports it
 *  - toasts with Undo, confirm prompts, live search, offline app shell
 *  - book and profile photos are shrunk on the phone before upload (small and quick)
 *  - members turn on free reminders on their phone (web push)
 */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const token = () => $('meta[name="csrf-token"]')?.content || '';
  const base = $('meta[name="base-path"]')?.content || '';
  const sameOrigin = (url) => { try { return new URL(url, location.href).origin === location.origin; } catch { return false; } };

  /* ------------------------------------------------------------ Page swapping */

  let navigating = null;

  async function visit(url, { push = true, method = 'GET', body = null } = {}) {
    if (navigating) navigating.abort();
    const ctl = new AbortController();
    navigating = ctl;
    const page = $('#page');
    page && page.classList.add('is-loading');
    try {
      const res = await fetch(url, {
        method, body, signal: ctl.signal, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'library-app' },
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
      $('#shell').replaceWith(newShell);
      if (push) history.pushState({ swap: true }, '', finalUrl);
      else if (finalUrl !== location.href) history.replaceState({ swap: true }, '', finalUrl);
      if (!location.hash) window.scrollTo(0, 0);
      enhance();
    } catch (err) {
      if (err.name !== 'AbortError') location.href = url;
    } finally {
      if (navigating === ctl) navigating = null;
      $('#page')?.classList.remove('is-loading');
    }
  }

  history.replaceState({ swap: true }, '', location.href);
  window.addEventListener('popstate', (e) => {
    if (sheet.open) { closeSheet(false); return; }
    if (e.state && e.state.swap) visit(location.href, { push: false });
  });

  document.addEventListener('click', (e) => {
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
    if (a.closest('.sheet')) closeSheet(false);
    e.preventDefault();
    visit(a.href);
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
    const data = new FormData(form);
    if (e.submitter && e.submitter.name) data.append(e.submitter.name, e.submitter.value);
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    const inSheet = !!form.closest('.sheet');
    if (method === 'GET') {
      const url = new URL(form.action, location.href);
      url.search = new URLSearchParams(data).toString();
      visit(url.toString());
      return;
    }
    $$('button[type="submit"], button:not([type])', form).forEach((b) => { b.disabled = true; });
    for (const input of $$('input[type="file"][data-photo]', form)) {
      const job = photos.get(input);
      if (!job) continue;
      const small = await job.catch(() => null);
      if (small) data.set(input.name, small.blob, input.name + '.jpg');
    }
    if (inSheet) {
      // Actions in the sheet: post, close the sheet, refresh the page underneath.
      data.set('back', location.pathname + location.search);
      closeSheet(false);
    }
    await visit(form.action, { method: 'POST', body: data, push: !inSheet && !form.hasAttribute('data-undo') && !isActionUrl(form.action) });
  });

  // Posting an action redirects back to the page we are on: don't add a history entry.
  const isActionUrl = (u) => /\/(return|extend|undo|remind|renew|block|unblock|toggle|pin|rules|delete|activate|deactivate|find|signup|hold|cancel|photo)$/.test(new URL(u, location.href).pathname) || /\/lend$/.test(new URL(u, location.href).pathname);

  /* ------------------------------------------------------------ JSON actions */

  async function postJson(url, extra = {}) {
    const body = new FormData();
    body.append('_token', token());
    Object.entries(extra).forEach(([k, v]) => body.append(k, v));
    const res = await fetch(url, {
      method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'library-app' },
    });
    let json = {};
    try { json = await res.json(); } catch { /* not JSON */ }
    if (!res.ok || json.ok === false) throw new Error(json.message || 'Something went wrong. Please try again.');
    return json;
  }

  async function markReturned(form) {
    const li = form.closest('li');
    try {
      const json = await postJson(form.action);
      if (navigator.vibrate) navigator.vibrate(15);
      toast(json.message || 'Returned.');
      if (li) {
        const badge = $('[data-status]', li);
        if (badge) { badge.className = 'badge is-returned'; badge.textContent = 'Returned'; }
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
        history.pushState({ sheet: true }, '', location.href);
      }
      sheetBody.scrollTop = 0;
    } catch {
      visit(url);
    }
  }

  function closeSheet(viaHistory = true) {
    if (!sheet || !sheet.open) return;
    sheet.classList.add('is-closing');
    setTimeout(() => { sheet.close(); sheet.classList.remove('is-closing'); sheetBody.replaceChildren(); }, 200);
    if (viaHistory && history.state && history.state.sheet) history.back();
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

  async function startScan(target) {
    if (!scanner) return;
    try {
      const formats = await window.BarcodeDetector.getSupportedFormats();
      const detector = new window.BarcodeDetector({ formats: formats.filter((f) => /ean|upc|code|itf|qr/.test(f)) });
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
      const video = $('video', scanner);
      video.srcObject = stream;
      scanner.hidden = false;
      await video.play();
      const tick = async () => {
        if (!stream) return;
        try {
          const codes = await detector.detect(video);
          if (codes.length) {
            const value = codes[0].rawValue;
            stopScan();
            if (navigator.vibrate) navigator.vibrate(40);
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
      stopScan();
      toast('Could not open the camera. Type the barcode instead.', 'error');
    }
  }

  function stopScan() {
    if (scanLoop) cancelAnimationFrame(scanLoop);
    scanLoop = null;
    if (stream) stream.getTracks().forEach((t) => t.stop());
    stream = null;
    if (scanner) scanner.hidden = true;
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-scan]');
    if (btn) {
      e.preventDefault();
      const sel = btn.getAttribute('data-scan');
      const target = sel ? $(sel) : btn.closest('label, .input-btn')?.querySelector('input');
      if (target) startScan(target);
    }
    if (e.target.closest('[data-scan-close]')) stopScan();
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

  /* ------------------------------------------------------------ Per-page setup */

  let liveTimer = null;

  function enhance() {
    if (canScan) $$('[data-scan]').forEach((b) => { b.hidden = false; });

    // Toast from the server (after a redirect): fade out, keep Undo working for 10 seconds.
    const t = $('[data-toast]');
    if (t) armToast(t, t.querySelector('[data-undo]') ? 10000 : 4000);

    // Live search on list pages.
    $$('form[data-live] input[type="search"]').forEach((input) => {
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

    // Autofocus does not fire after a swap.
    const af = $('#page [autofocus]');
    if (af && !('ontouchstart' in window)) af.focus();
  }

  /* ------------------------------------------------------------ Reminders (web push) */

  const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
  const canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const LATER_KEY = 'library-push-later';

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
    const later = () => { try { return Date.now() - Number(localStorage.getItem(LATER_KEY) || 0) < 30 * 864e5; } catch { return false; } };

    const render = (mode) => {
      $('[data-push-ios]', box).hidden = mode !== 'ios';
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
      try { localStorage.setItem(LATER_KEY, String(Date.now())); } catch { /* private mode */ }
      box.hidden = true;
    });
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
