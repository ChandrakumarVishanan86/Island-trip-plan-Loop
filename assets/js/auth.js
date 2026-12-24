/* ==========================================================================
   Island Loop · auth pages (sign in / create account)
   - show/hide password, demo one-click fill, client validation, strength meter,
     lockout countdown and a small pointer-driven 3D orbit tilt
   ========================================================================== */
(function () {
  'use strict';

  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- show / hide password ---------- */
  $$('[data-toggle-pw]').forEach(btn => {
    btn.addEventListener('click', () => {
      const inp = document.getElementById(btn.dataset.togglePw);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      inp.focus({ preventScroll: true });
    });
  });

  /* ---------- clear a field's error as the user types ---------- */
  function clearErr(input, key) {
    if (!input) return;
    input.addEventListener('input', () => {
      input.classList.remove('invalid');
      const e = document.getElementById('e-' + (key || input.id));
      if (e) e.textContent = '';
    });
  }

  /* ---------- demo credential fill (login) ---------- */
  $$('[data-demo-email]').forEach(btn => {
    btn.addEventListener('click', () => {
      const email = $('#email');
      const pass = $('#password');
      if (!email || !pass) return;
      email.value = btn.dataset.demoEmail || '';
      pass.value = btn.dataset.demoPass || '';
      [email, pass].forEach(i => i.classList.remove('invalid'));
      $$('.err').forEach(e => { e.textContent = ''; });
      $$('.demo-btn').forEach(b => b.classList.toggle('on', b === btn));
      email.classList.remove('flash-fill');
      void email.offsetWidth;
      email.classList.add('flash-fill');
      const go = $('#loginSubmit');
      if (go && !go.disabled) {
        go.classList.add('pulse');
        setTimeout(() => go.classList.remove('pulse'), 1400);
        go.focus({ preventScroll: true });
      }
    });
  });

  /* ---------- lockout countdown ---------- */
  const lockEl = $('#formError[data-lock]');
  if (lockEl) {
    let left = parseInt(lockEl.dataset.lock, 10) || 0;
    const btn = $('#loginSubmit');
    if (btn) btn.disabled = true;
    const tick = () => {
      if (left <= 0) {
        lockEl.textContent = 'You can try signing in again now.';
        lockEl.classList.remove('bad');
        lockEl.classList.add('ok');
        if (btn) btn.disabled = false;
        return;
      }
      lockEl.textContent = 'Too many attempts. Please try again in ' + left + ' second' + (left === 1 ? '' : 's') + '.';
      left--;
      setTimeout(tick, 1000);
    };
    tick();
  }

  /* ---------- client validation: login ---------- */
  const loginForm = $('#loginForm');
  if (loginForm) {
    const email = $('#email');
    const pass = $('#password');
    clearErr(email, 'email');
    clearErr(pass, 'password');
    loginForm.addEventListener('submit', e => {
      let ok = true;
      $$('.err', loginForm).forEach(el => { el.textContent = ''; });
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.value.trim())) {
        $('#e-email').textContent = 'Enter a valid email address.';
        email.classList.add('invalid');
        ok = false;
      }
      if (!pass.value) {
        $('#e-password').textContent = 'Enter your password.';
        pass.classList.add('invalid');
        ok = false;
      }
      if (!ok) {
        e.preventDefault();
        (email.classList.contains('invalid') ? email : pass).focus();
        return;
      }
      const btn = $('#loginSubmit');
      if (btn) { btn.classList.add('is-busy'); btn.disabled = true; }
    });
  }

  /* ---------- client validation + strength meter: register ---------- */
  const regForm = $('#registerForm');
  if (regForm) {
    const name = $('#name');
    const email = $('#email');
    const pass = $('#password');
    const confirm = $('#confirm');
    const meter = $('#pwMeter');
    const hint = $('#pwHint');

    [name, email, pass, confirm].forEach(i => clearErr(i));

    const scoreOf = v => {
      if (!v) return 0;
      let s = 0;
      if (v.length >= 8) s++;
      if (v.length >= 12) s++;
      if (/[A-Za-z]/.test(v) && /\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v) || (/[a-z]/.test(v) && /[A-Z]/.test(v))) s++;
      return Math.min(4, s);
    };
    const labels = ['Too short — aim for 8+ characters', 'Weak — add a few more characters', 'Okay — add numbers or symbols', 'Good password', 'Strong password'];
    const paint = () => {
      const v = pass.value;
      const s = scoreOf(v);
      if (meter) {
        meter.dataset.score = String(s);
        $$('span', meter).forEach((b, i) => b.classList.toggle('on', i < s));
      }
      if (hint) hint.textContent = v ? labels[s] : 'Use 8+ characters with a letter and a number.';
    };
    pass.addEventListener('input', paint);
    paint();

    regForm.addEventListener('submit', e => {
      let ok = true;
      $$('.err', regForm).forEach(el => { el.textContent = ''; });
      [name, email, pass, confirm].forEach(i => i.classList.remove('invalid'));
      const fail = (input, key, msg) => {
        const el = $('#e-' + key);
        if (el) el.textContent = msg;
        input.classList.add('invalid');
        if (ok) input.focus();
        ok = false;
      };
      if (name.value.trim().length < 2) fail(name, 'name', 'Tell us your name (at least 2 characters).');
      else if (name.value.trim().length > 80) fail(name, 'name', 'Keep your name under 80 characters.');
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.value.trim())) fail(email, 'email', 'Enter a valid email address.');
      if (pass.value.length < 8) fail(pass, 'password', 'Use at least 8 characters for your password.');
      else if (!/[A-Za-z]/.test(pass.value) || !/\d/.test(pass.value)) fail(pass, 'password', 'Include at least one letter and one number.');
      if (!confirm.value) fail(confirm, 'confirm', 'Type your password again to confirm it.');
      else if (pass.value !== confirm.value) fail(confirm, 'confirm', 'The two passwords do not match.');
      if (!ok) {
        e.preventDefault();
        return;
      }
      const btn = $('#registerSubmit');
      if (btn) { btn.classList.add('is-busy'); btn.disabled = true; }
    });
  }

  /* ---------- 3D pointer tilt on the auth art ---------- */
  const art = $('#authArt');
  const scene = $('#orbScene');
  if (art && scene && !REDUCED && window.matchMedia('(hover: hover)').matches) {
    let raf = 0, tx = 0, ty = 0;
    const apply = () => {
      raf = 0;
      art.style.setProperty('--ry', tx.toFixed(2) + 'deg');
      art.style.setProperty('--rx', ty.toFixed(2) + 'deg');
    };
    art.addEventListener('pointermove', e => {
      const r = art.getBoundingClientRect();
      const px = (e.clientX - r.left) / r.width;
      const py = (e.clientY - r.top) / r.height;
      tx = (px - 0.5) * 16;
      ty = (0.5 - py) * 12;
      if (!raf) raf = requestAnimationFrame(apply);
    });
    art.addEventListener('pointerleave', () => {
      tx = 0; ty = 0;
      if (!raf) raf = requestAnimationFrame(apply);
    });
  }
})();
