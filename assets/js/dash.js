/* ==========================================================================
   Island Loop · dashboard helpers
   - password show/hide, styled confirm dialogs for [data-confirm] forms,
     flash toast auto-hide, tab scroll-spy
   ========================================================================== */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));

  /* ---------- show / hide password ---------- */
  $$('[data-toggle-pw]').forEach(btn => {
    btn.addEventListener('click', () => {
      const inp = document.getElementById(btn.dataset.togglePw);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      const card = btn.closest('.field');
      if (card) btn.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
      inp.focus({ preventScroll: true });
    });
  });

  /* ---------- confirm dialog for destructive forms ---------- */
  function askConfirm(message, okLabel, danger) {
    return new Promise(resolve => {
      const d = document.createElement('dialog');
      d.className = 'dlg confirm-dlg';
      d.innerHTML = `<div class="dlg-scroll">
          <h3>Are you sure?</h3>
          <p class="muted" style="margin:.45rem 0 1.15rem">${message}</p>
          <div class="modal-actions">
            <button class="btn ghost" type="button" data-no>Keep it</button>
            <button class="btn ${danger ? 'danger' : ''}" type="button" data-yes>${okLabel}</button>
          </div>
        </div>`;
      document.body.appendChild(d);
      let done = false;
      const finish = v => {
        if (done) return;
        done = true;
        resolve(v);
        if (d.open) d.close();
        d.remove();
      };
      d.addEventListener('click', e => { if (e.target === d) finish(false); });
      d.addEventListener('cancel', e => { e.preventDefault(); finish(false); });
      $('[data-no]', d).addEventListener('click', () => finish(false));
      $('[data-yes]', d).addEventListener('click', () => finish(true));
      d.showModal();
    });
  }
  const escapeHtml = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  document.addEventListener('submit', async e => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
    if (form.dataset.confirmed === '1') return;
    e.preventDefault();
    const ok = await askConfirm(
      escapeHtml(form.dataset.confirm),
      escapeHtml(form.dataset.confirmOk || 'Confirm'),
      form.dataset.danger === '1'
    );
    if (ok) {
      form.dataset.confirmed = '1';
      form.submit();
    }
  }, true);

  /* ---------- flash toast ---------- */
  const toast = $('#flashToast');
  if (toast && toast.classList.contains('on')) {
    setTimeout(() => toast.classList.remove('on'), 4600);
    toast.addEventListener('click', () => toast.classList.remove('on'));
  }

  /* ---------- tab scroll-spy ---------- */
  const tabsBar = $('#dashTabs');
  if (tabsBar) {
    const links = $$('a[href^="#"]', tabsBar);
    const secs = links.map(a => document.getElementById(a.getAttribute('href').slice(1))).filter(Boolean);
    const setActive = id => links.forEach(a => a.classList.toggle('on', a.getAttribute('href') === '#' + id));
    if ('IntersectionObserver' in window && secs.length) {
      const io = new IntersectionObserver(entries => {
        entries.forEach(en => { if (en.isIntersecting) setActive(en.target.id); });
      }, { rootMargin: '-30% 0px -60% 0px', threshold: 0 });
      secs.forEach(s => io.observe(s));
    }
    links.forEach(a => a.addEventListener('click', () => setActive(a.getAttribute('href').slice(1))));
    if (location.hash) {
      const id = location.hash.slice(1);
      if (links.some(a => a.getAttribute('href') === '#' + id)) setActive(id);
    }
  }
})();
