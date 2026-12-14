/*
 * The desk screens: small helpers, no libraries. Every screen works without this file.
 *  - "Please wait" over the screen while a page loads, and no double presses
 *  - camera barcode scanning where the phone supports it (the big type-in box always works)
 *  - voice search on Find book, in English or Tamil, where the phone supports it
 *  - Print receipt, and the Bigger text switch in Help
 */
(() => {
  'use strict';

  const root = document.documentElement;
  const TEXT_KEY = 'desk-text-size';
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode */ } },
  };

  // Bigger text applies before the page draws, so the screen does not jump.
  if (store.get(TEXT_KEY) === 'big') root.classList.add('d-text-big');

  const $ = (sel, el = document) => el.querySelector(sel);
  const $$ = (sel, el = document) => Array.from(el.querySelectorAll(sel));
  const buzz = (p) => { try { if (navigator.vibrate) navigator.vibrate(p); } catch { /* not allowed */ } };

  function ready() {
    const msgs = $('[data-msg-camera]')?.dataset || {};
    const busy = $('.d-busy');
    const toastEl = $('.d-toast');
    let busyTimer = null;
    let toastTimer = null;

    function showBusy(delay) {
      clearTimeout(busyTimer);
      busyTimer = setTimeout(() => { if (busy) busy.hidden = false; }, delay);
    }
    function hideBusy() {
      clearTimeout(busyTimer);
      if (busy) busy.hidden = true;
      $$('button[data-pressed]').forEach((b) => { b.disabled = false; delete b.dataset.pressed; });
    }
    function toast(text) {
      if (!toastEl) return;
      toastEl.textContent = text;
      toastEl.hidden = false;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => { toastEl.hidden = true; }, 5000);
    }

    // Coming back with the phone's Back button shows the page as it was: take the cover away.
    window.addEventListener('pageshow', hideBusy);

    /* ---------------------------------------------------------- Please wait */
    document.addEventListener('submit', (e) => {
      const form = e.target;
      const input = $('input[name="q"]', form);
      if (input && input.required && input.value.trim() === '') {
        e.preventDefault();
        toast(msgs.msgEmpty || '');
        input.focus();
        return;
      }
      if (form.dataset.sent === '1') { e.preventDefault(); return; }
      form.dataset.sent = '1';
      $$('button[type="submit"], button:not([type])', form).forEach((b) => { b.dataset.pressed = '1'; setTimeout(() => { b.disabled = true; }, 0); });
      showBusy(150);
      setTimeout(() => { delete form.dataset.sent; }, 8000);
    });
    document.addEventListener('click', (e) => {
      const a = e.target.closest('a[href]');
      if (!a || a.target || a.hasAttribute('download') || e.defaultPrevented || e.metaKey || e.ctrlKey) return;
      try { if (new URL(a.href, location.href).origin !== location.origin) return; } catch { return; }
      showBusy(250);
    });

    /* ---------------------------------------------------------- Camera scanning */
    const scanner = $('.d-scanner');
    const canScan = 'BarcodeDetector' in window && !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    let stream = null;
    let loop = null;

    function stopScan() {
      if (loop) cancelAnimationFrame(loop);
      loop = null;
      if (stream) stream.getTracks().forEach((t) => t.stop());
      stream = null;
      if (scanner) scanner.hidden = true;
    }

    async function startScan(input) {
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
              stopScan();
              buzz(60);
              input.value = codes[0].rawValue;
              const form = input.form;
              if (form) (form.requestSubmit ? form.requestSubmit() : form.submit());
              return;
            }
          } catch { /* keep looking */ }
          loop = requestAnimationFrame(tick);
        };
        tick();
      } catch {
        stopScan();
        toast(msgs.msgCamera || '');
        input.focus();
      }
    }

    $$('[data-scan]').forEach((btn) => {
      if (canScan) btn.hidden = false;
      btn.addEventListener('click', () => {
        const input = $(btn.dataset.scan);
        if (input) startScan(input);
      });
    });
    $$('[data-scan-close]').forEach((b) => b.addEventListener('click', stopScan));

    /* ---------------------------------------------------------- Voice search */
    const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    $$('[data-voice]').forEach((btn) => {
      if (!Speech) return;
      btn.hidden = false;
      const label = $('span', btn);
      const idle = label ? label.textContent : '';
      btn.addEventListener('click', () => {
        const input = $(btn.dataset.voice);
        if (!input) return;
        let rec;
        try { rec = new Speech(); } catch { toast(msgs.msgVoice || ''); return; }
        rec.lang = root.lang === 'ta' ? 'ta-IN' : 'en-IN';
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        const done = () => { btn.classList.remove('is-listening'); if (label) label.textContent = idle; };
        rec.onresult = (ev) => {
          const said = (ev.results[0] && ev.results[0][0] && ev.results[0][0].transcript) || '';
          done();
          if (said.trim() === '') return;
          input.value = said.trim();
          const form = input.form;
          if (form) (form.requestSubmit ? form.requestSubmit() : form.submit());
        };
        rec.onerror = () => { done(); toast(msgs.msgVoice || ''); };
        rec.onend = done;
        btn.classList.add('is-listening');
        if (label) label.textContent = btn.dataset.listening || idle;
        try { rec.start(); } catch { done(); toast(msgs.msgVoice || ''); }
      });
    });

    /* ---------------------------------------------------------- Print and text size */
    $$('[data-print]').forEach((btn) => {
      if (typeof window.print !== 'function') return;
      btn.hidden = false;
      btn.addEventListener('click', () => window.print());
    });

    const sizeBtns = $$('[data-text-size]');
    const markSize = () => {
      const big = root.classList.contains('d-text-big');
      sizeBtns.forEach((b) => {
        const on = (b.dataset.textSize === 'big') === big;
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('d-btn-navy', on);
        b.classList.toggle('d-btn-outline', !on);
      });
    };
    sizeBtns.forEach((b) => b.addEventListener('click', () => {
      const big = b.dataset.textSize === 'big';
      root.classList.toggle('d-text-big', big);
      store.set(TEXT_KEY, big ? 'big' : 'normal');
      markSize();
    }));
    markSize();

    // A short buzz when a job is done (Android phones; iPhones ignore it).
    if ($('.d-result.is-ok')) buzz([40, 60, 40]);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
})();
