/* ==========================================================================
   Island Loop · admin panel helpers
   - mobile sidebar drawer
   - live destination preview + colour picker sync
   - rating bars reveal, auto-hiding notices
   ========================================================================== */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));

  /* ---------- sidebar drawer (mobile) ---------- */
  const burger = $('#adminBurger');
  const scrim = $('#adminScrim');
  const side = $('#adminSide');
  const setOpen = open => {
    if (!side || !burger) return;
    document.body.classList.toggle('admin-nav-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  if (burger) burger.addEventListener('click', () => setOpen(!document.body.classList.contains('admin-nav-open')));
  if (scrim) scrim.addEventListener('click', () => setOpen(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
  $$('#adminSide a').forEach(a => a.addEventListener('click', () => setOpen(false)));

  /* ---------- destination form live preview ---------- */
  const nameIn = $('#dName');
  const typeIn = $('#dType');
  const iconIn = $('#dIcon');
  const monthsIn = $('#dMonths');
  const colorText = $('[data-color-text]');
  const colorPick = $('[data-color-pick]');
  const pvIcon = $('[data-preview-icon]');
  const pvName = $('[data-preview-name]');
  const pvType = $('[data-preview-type]');

  function paintPreview() {
    if (pvIcon && iconIn) pvIcon.textContent = iconIn.value.trim() || '🏝️';
    if (pvName && nameIn) pvName.textContent = nameIn.value.trim() || 'New place';
    if (pvType && typeIn) pvType.textContent = (typeIn.value || '') + (monthsIn && monthsIn.value.trim() ? ' · ' + monthsIn.value.trim() : '');
    const hex = colorText && /^#[0-9a-fA-F]{6}$/.test(colorText.value.trim()) ? colorText.value.trim() : '#2ee6c0';
    if (pvIcon) pvIcon.style.setProperty('--tone', hex);
    if (colorPick && /^#[0-9a-fA-F]{6}$/.test(colorText ? colorText.value.trim() : '')) {
      colorPick.value = hex.toLowerCase();
    }
  }
  [nameIn, typeIn, iconIn, monthsIn, colorText].forEach(el => {
    if (!el) return;
    el.addEventListener('input', paintPreview);
    el.addEventListener('change', paintPreview);
  });
  if (colorPick && colorText) {
    colorPick.addEventListener('input', () => { colorText.value = colorPick.value.toLowerCase(); paintPreview(); });
    colorText.addEventListener('input', () => {
      const v = colorText.value.trim();
      if (/^#[0-9a-fA-F]{6}$/.test(v)) { colorPick.value = v.toLowerCase(); paintPreview(); }
    });
  }

  /* ---------- pagination filter memory: keep scroll position at panel ---------- */
  $$('.pager a.btn').forEach(a => a.addEventListener('click', () => {
    try { sessionStorage.setItem('il_admin_scroll', '1'); } catch (e) { /* ignore */ }
  }));
  try {
    if (sessionStorage.getItem('il_admin_scroll') === '1') {
      sessionStorage.removeItem('il_admin_scroll');
      const target = $('.admin-content .apanel:last-of-type') || $('.admin-content');
      if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  } catch (e) { /* ignore */ }

  /* ---------- animate bars on first paint ---------- */
  const bars = $$('.bar-col .bar');
  if (bars.length) {
    bars.forEach((b, i) => {
      const h = b.style.getPropertyValue('--h') || '4%';
      b.style.height = '0%';
      b.style.setProperty('--target', h);
      requestAnimationFrame(() => {
        b.style.transition = 'height .7s cubic-bezier(.2,.8,.2,1) ' + (i * 70 + 80) + 'ms';
        b.style.height = h;
      });
    });
  }
})();
