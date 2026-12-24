/* ==========================================================================
   Island Loop · front-end application (vanilla JS, no build step)
   - Guest planner in localStorage, signed-in planner synced via api/trips.php
   - Pricing mirror of includes/pricing.php (computeEstimate / buildItinerary)
   - Places search/filter/sort, 3D tilt cards, favourites, destination modal
     with live weather + reviews, 3D highlights wheel, My Trips modal, booking
   ========================================================================== */
(function () {
  'use strict';

  const BOOT = window.__IL__ || {};
  const CONFIG = BOOT.config || {};
  const USER = BOOT.user || null;
  const BASE = BOOT.base || '/';
  const API_URL = BOOT.api || (BASE + 'api');
  const MAX_T = CONFIG.maxTravellers || 12;
  const MAX_STOPS = CONFIG.maxStops || 12;
  const MAX_TRIPS = CONFIG.maxTrips || 20;
  const REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const TODAY = BOOT.today || new Date().toISOString().slice(0, 10);

  const LS_GUEST = 'islandloop_guest_v1';
  const LS_ACTIVE = USER ? 'islandloop_active_u' + USER.id : 'islandloop_active_guest';
  const LS_CONTACT = USER ? 'islandloop_contact_u' + USER.id : 'islandloop_contact_guest';

  const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  /* ==========================================================================
     Tiny helpers
     ========================================================================== */
  const $ = (sel, root) => (root || document).querySelector(sel);
  const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = name => `<svg class="ic" aria-hidden="true"><use href="#i-${name}"/></svg>`;
  const rs = n => 'Rs. ' + Math.round(Number(n) || 0).toLocaleString('en-US');
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const pad2 = n => (n < 10 ? '0' : '') + n;
  const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
  const ymdLocal = d => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
  const parseYmd = s => { const [y, m, d] = String(s).split('-').map(Number); return new Date(y, (m || 1) - 1, d || 1); };
  const fmtNice = s => { if (!s) return ''; const d = parseYmd(s); return `${d.getDate()} ${MON[d.getMonth()]} ${d.getFullYear()}`; };
  const fmtFull = d => `${DOW[d.getDay()]}, ${d.getDate()} ${MON[d.getMonth()]} ${d.getFullYear()}`;
  const addDays = (ymd, offset) => { const d = parseYmd(ymd); d.setDate(d.getDate() + offset); return fmtFull(d); };
  const addYearsYmd = (ymd, n) => { const d = parseYmd(ymd); d.setFullYear(d.getFullYear() + n); return ymdLocal(d); };
  const sqlMonthYear = s => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
    if (!m) return '';
    return `${MON[Number(m[2]) - 1]} ${m[3]}`; // "02 Jan"
  };
  const sqlMonthYearFmt = s => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
    if (!m) return '';
    return `${Number(m[3])} ${MON[Number(m[2]) - 1]} ${m[1]}`;
  };

  function starsInner(rating) {
    const full = Math.round(clamp(Number(rating) || 0, 0, 5));
    let out = '';
    for (let i = 1; i <= 5; i++) out += `<svg class="star${i <= full ? ' on' : ''}" aria-hidden="true"><use href="#i-star"/></svg>`;
    return out;
  }
  function starsHtml(rating) {
    return `<span class="stars" aria-hidden="true">${starsInner(rating)}</span>`;
  }
  function statusMeta(status) {
    switch (status) {
      case 'confirmed': return ['Confirmed', 'ok'];
      case 'completed': return ['Completed', 'info'];
      case 'cancelled': return ['Cancelled', 'bad'];
      default: return ['Pending', 'warn'];
    }
  }

  /* ==========================================================================
     API client (JSON + CSRF header)
     ========================================================================== */
  async function api(path, opts) {
    opts = opts || {};
    const headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
    let body = opts.body;
    if (body !== undefined && body !== null) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }
    const method = (opts.method || 'GET').toUpperCase();
    if (method !== 'GET' && BOOT.csrf) headers['X-CSRF-Token'] = BOOT.csrf;
    let res;
    try {
      res = await fetch(API_URL + '/' + path, { method, headers, body, credentials: 'same-origin' });
    } catch (e) {
      const err = new Error('Network error — check your connection and try again.');
      err.network = true;
      throw err;
    }
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    if (!res.ok || !data || data.ok === false) {
      const err = new Error((data && data.error) || ('Request failed (' + res.status + ').'));
      err.status = res.status;
      err.fields = (data && data.fields) || {};
      throw err;
    }
    return data;
  }

  /* ==========================================================================
     Pricing + itinerary mirror (includes/pricing.php)
     ========================================================================== */
  function computeEstimate(stops, travellers, style, addons) {
    const styles = CONFIG.stayStyles || {};
    const addonCfg = CONFIG.addons || {};
    travellers = clamp(parseInt(travellers, 10) || 1, 1, MAX_T);
    if (!styles[style]) style = 'comfort';
    const chosen = Object.keys(addonCfg).filter(k => Array.isArray(addons) && addons.indexOf(k) !== -1);
    let nights = 0, activities = 0, distance = 0, prev = null;
    for (const d of stops) {
      nights += d.nights;
      activities += d.cost * travellers;
      if (prev) distance += Math.hypot((prev.lon - d.lon) * 110, (prev.lat - d.lat) * 111) * 1.35;
      prev = d;
    }
    const rooms = Math.ceil(travellers / 2);
    const vehicles = Math.ceil(travellers / 4);
    const stay = nights * styles[style].rate * rooms;
    const transport = Math.round(distance * (CONFIG.transportRate || 110) * vehicles);
    const days = nights > 0 ? nights + 1 : 0;
    let addonsTotal = 0;
    const lines = chosen.map(key => {
      const a = addonCfg[key];
      const qty = a.per === 'booking' ? 1 : (a.per === 'traveller' ? travellers : days);
      const amount = a.price * qty;
      addonsTotal += amount;
      return { key, label: a.label, qty, unit: a.price, amount };
    });
    const subtotal = stay + activities + transport + addonsTotal;
    const serviceFee = Math.round(subtotal * (CONFIG.serviceFeeRate || 0.03) / 10) * 10;
    const total = subtotal + serviceFee;
    return {
      stops: stops.length, travellers, style, style_label: styles[style].label,
      nights, days, distance_km: Math.round(distance), rooms, vehicles,
      stay_cost: stay, activities_cost: activities, transport_cost: transport,
      addons_cost: addonsTotal, addon_lines: lines, subtotal, service_fee: serviceFee, total,
      per_person: travellers > 0 ? Math.round(total / travellers) : 0
    };
  }

  function buildItinerary(stops, startDate) {
    const days = [];
    let dayNo = 1;
    const dateFor = offset => (startDate ? addDays(startDate, offset) : null);
    for (const stop of stops) {
      const n = Math.max(1, parseInt(stop.nights, 10) || 1);
      const hl = Array.isArray(stop.highlights) ? stop.highlights : [];
      for (let i = 0; i < n; i++) {
        const title = i === 0 ? 'Arrive in ' + stop.name : 'Explore ' + stop.name;
        const note = i === 0 ? stop.short_desc : 'Slow day around ' + stop.name + ' — pick two or three things you love.';
        const picks = [];
        for (let k = 0; k < Math.min(3, hl.length); k++) picks.push(hl[(i * 2 + k) % hl.length]);
        days.push({ day: dayNo, date: dateFor(dayNo - 1), stop: stop.name, icon: stop.icon || '📍', title, note, highlights: picks, night: true });
        dayNo++;
      }
    }
    if (stops.length) {
      const last = stops[stops.length - 1];
      days.push({ day: dayNo, date: dateFor(dayNo - 1), stop: 'Departure', icon: '✈️', title: 'Depart from ' + last.name, note: 'Check out after breakfast and head to the airport or your next stop.', highlights: [], night: false });
    }
    return days;
  }

  /* ==========================================================================
     State
     ========================================================================== */
  const state = {
    user: USER,
    dests: (BOOT.destinations || []).slice(),
    destById: new Map((BOOT.destinations || []).map(d => [Number(d.id), d])),
    favIds: new Set((BOOT.destinations || []).filter(d => d.fav).map(d => Number(d.id))),
    trips: [],
    draft: null,
    activeId: null,
    rev: 0,
    save: { timer: null, saving: false, again: false, savedRev: 0, promise: null },
    guestTimer: null,
    filter: { q: '', type: 'All', sort: 'recommended', favOnly: false },
    wheel: { index: 0, timer: null, hover: false },
    modalToken: 0,
    lastTotal: null
  };

  function blankTrip() {
    return { id: null, title: '', stops: [], start_date: '', travellers: 2, style: 'comfort', addons: [], booking: null };
  }
  state.draft = blankTrip();

  function cleanTrip(raw) {
    raw = raw || {};
    const styles = CONFIG.stayStyles || {};
    const addonCfg = CONFIG.addons || {};
    const validStops = Array.isArray(raw.stops) ? raw.stops.map(Number).filter(id => state.destById.has(id)) : [];
    const stops = [];
    for (const id of validStops) if (stops.indexOf(id) === -1) stops.push(id);
    return {
      id: raw.id === undefined ? null : raw.id,
      title: typeof raw.title === 'string' ? raw.title : '',
      stops: stops.slice(0, MAX_STOPS),
      start_date: raw.start_date ? String(raw.start_date) : '',
      travellers: clamp(parseInt(raw.travellers, 10) || 2, 1, MAX_T),
      style: styles[raw.style] ? raw.style : 'comfort',
      addons: Array.isArray(raw.addons) ? raw.addons.filter(a => addonCfg[a]) : [],
      booking: raw.booking || null
    };
  }
  const newLocalId = () => 'g-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);

  const sameId = (a, b) => a !== null && a !== undefined && b !== null && b !== undefined && String(a) === String(b);
  function current() {
    if (state.activeId === null || state.activeId === undefined) return state.user ? state.draft : (state.trips[0] || state.draft);
    const t = state.trips.find(x => sameId(x.id, state.activeId));
    return t || (state.user ? state.draft : (state.trips[0] || null));
  }
  const currentHas = id => { const t = current(); return !!(t && t.stops.indexOf(Number(id)) !== -1); };
  function tripStops(t) {
    const out = [];
    if (!t) return out;
    for (const id of t.stops) { const d = state.destById.get(Number(id)); if (d) out.push(d); }
    return out;
  }

  /* ---------- localStorage ---------- */
  function readGuestStore() {
    try {
      const raw = JSON.parse(localStorage.getItem(LS_GUEST) || 'null');
      if (raw && Array.isArray(raw.trips)) return raw;
    } catch (e) { /* ignore */ }
    return null;
  }
  function saveGuestStore() {
    if (state.user) return;
    try {
      const trips = state.trips.filter(t => t && t.id !== null && t.id !== undefined);
      localStorage.setItem(LS_GUEST, JSON.stringify({ trips, activeId: state.activeId, savedAt: Date.now() }));
    } catch (e) { /* storage may be unavailable */ }
  }
  function queueGuestSave() {
    clearTimeout(state.guestTimer);
    state.guestTimer = setTimeout(saveGuestStore, 120);
  }
  function writeActive() {
    try { localStorage.setItem(LS_ACTIVE, state.activeId === null || state.activeId === undefined ? '' : String(state.activeId)); } catch (e) { /* ignore */ }
  }
  function readActive() {
    try { return localStorage.getItem(LS_ACTIVE) || ''; } catch (e) { return ''; }
  }

  /* ==========================================================================
     Saving (guests → localStorage, users → api/trips.php)
     ========================================================================== */
  let els = {};

  function setSaveBadge(kind) {
    if (!els.saveState) return;
    const map = {
      saved: state.user ? 'Saved' : 'Saved on this device',
      saving: 'Saving…',
      draft: 'Unsaved draft',
      error: 'Save failed — retrying'
    };
    els.saveState.textContent = map[kind] || 'Saved';
    els.saveState.className = 'badge ' + (kind === 'error' ? 'bad' : 'soft');
  }

  function currentPayload(t) {
    return {
      title: t.title || '',
      stops: t.stops.slice(),
      travellers: t.travellers,
      style: t.style,
      addons: t.addons.slice(),
      start_date: (t.start_date && t.start_date >= TODAY) ? t.start_date : null
    };
  }

  function markDirty(schedule) {
    state.rev++;
    if (!state.user) {
      queueGuestSave();
      setSaveBadge('saved');
      return;
    }
    if (schedule === false) return;
    scheduleSave();
  }

  function scheduleSave() {
    if (!state.user) return;
    const t = current();
    if (!t) return;
    if (t.id === null && t.stops.length === 0) { setSaveBadge('draft'); return; }
    setSaveBadge('saving');
    clearTimeout(state.save.timer);
    state.save.timer = setTimeout(() => {
      if (!state.user) return;
      const cur = current();
      if (cur && cur.id !== null && state.save.savedRev === state.rev && !state.save.saving) { setSaveBadge('saved'); return; }
      doSave();
    }, 650);
  }

  function applyTripsFromServer(list, keepId) {
    if (!Array.isArray(list)) return;
    const localActive = keepId !== undefined ? current() : null;
    state.trips = list.map(cleanTrip);
    if (localActive && keepId !== null && keepId !== undefined) {
      const srv = state.trips.find(x => sameId(x.id, keepId));
      if (srv) {
        srv.title = localActive.title;
        srv.stops = localActive.stops.slice();
        srv.start_date = localActive.start_date;
        srv.travellers = localActive.travellers;
        srv.style = localActive.style;
        srv.addons = localActive.addons.slice();
      }
    }
    if (state.activeId !== null && state.activeId !== undefined && !state.trips.some(x => sameId(x.id, state.activeId))) {
      state.activeId = state.trips.length ? state.trips[0].id : null;
    }
    renderTripSelect();
    renderTripCount();
  }

  async function doSave() {
    if (!state.user) return;
    if (state.save.saving) { state.save.again = true; return state.save.promise || Promise.resolve(); }
    const t = current();
    if (!t) return;
    if (t.id === null && t.stops.length === 0) { setSaveBadge(current() === state.draft && state.draft.title ? 'draft' : 'draft'); return; }
    const revAtStart = state.rev;
    const wasNew = t.id === null;
    state.save.saving = true;
    setSaveBadge('saving');
    state.save.promise = (async () => {
      try {
        let res;
        if (wasNew) {
          res = await api('trips.php', { method: 'POST', body: currentPayload(t) });
          const srv = cleanTrip(res.trip);
          if (!t.title) t.title = srv.title;
          t.id = srv.id;
          state.draft = blankTrip();
          if (!state.trips.some(x => sameId(x.id, t.id))) state.trips.unshift(t);
          state.activeId = t.id;
          writeActive();
        } else {
          res = await api('trips.php', { method: 'PATCH', body: Object.assign({ id: t.id }, currentPayload(t)) });
        }
        state.save.savedRev = revAtStart;
        applyTripsFromServer(res.trips, t.id);
        const still = current();
        if (still && still.title && els.tripTitle && !els.tripTitle.value.trim()) els.tripTitle.value = still.title;
        if (still && wasNew) els.tripTitle.placeholder = 'Name this trip';
        if (state.rev === state.save.savedRev) setSaveBadge('saved'); else setSaveBadge('saving');
      } catch (e) {
        if (e.status === 401) {
          toast('Your session expired — sign in again to keep saving.', 'err');
        } else {
          toast(e.message || 'Could not save your trip. We will retry.', 'err');
        }
        setSaveBadge('error');
      } finally {
        state.save.saving = false;
        const again = state.save.again || state.rev !== revAtStart;
        state.save.again = false;
        if (again && state.user) scheduleSave();
      }
    })();
    return state.save.promise;
  }

  async function flushSave() {
    if (!state.user) { saveGuestStore(); return; }
    clearTimeout(state.save.timer);
    while (state.save.saving) await sleep(25);
    const t = current();
    if (!t) return;
    if (t.id === null && t.stops.length === 0) return;
    if (t.id === null || state.save.savedRev !== state.rev) {
      await doSave();
      while (state.save.saving) await sleep(25);
    }
  }

  /* ==========================================================================
     Toast + dialog plumbing
     ========================================================================== */
  let toastTimer = null;
  function toast(msg, type, ms) {
    const el = els.toast;
    if (!el) return;
    el.textContent = msg;
    el.className = 'on' + (type ? ' ' + type : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.className = ''; }, ms || (type === 'err' ? 4200 : 3000));
  }
  const scrollToPlan = () => {
    const plan = document.getElementById('plan');
    if (plan) plan.scrollIntoView({ behavior: REDUCED ? 'auto' : 'smooth', block: 'start' });
  };

  function openDlg(html) {
    if (!els.dlg) return;
    els.dbody.innerHTML = html;
    if (!els.dlg.open) {
      els.dlg.showModal();
      document.body.classList.add('lock');
    }
    const sc = els.dlg.querySelector('.dlg-scroll');
    if (sc) sc.scrollTop = 0;
  }
  function closeDlg() {
    if (els.dlg && els.dlg.open) els.dlg.close();
  }

  /** Small stacked confirm dialog (uses a throw-away <dialog> so it can sit on top of the main modal). */
  function confirmDlg(message, opts) {
    opts = opts || {};
    return new Promise(resolve => {
      const d = document.createElement('dialog');
      d.className = 'dlg confirm-dlg';
      d.innerHTML = `<div class="dlg-scroll">
        <h3>${esc(opts.title || 'Are you sure?')}</h3>
        <p class="muted" style="margin:.45rem 0 1.15rem">${esc(message)}</p>
        <div class="modal-actions">
          <button class="btn ghost" type="button" data-no>${esc(opts.cancel || 'Cancel')}</button>
          <button class="btn ${opts.danger ? 'danger' : ''}" type="button" data-yes>${esc(opts.ok || 'Confirm')}</button>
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
      d.querySelector('[data-no]').addEventListener('click', () => finish(false));
      d.querySelector('[data-yes]').addEventListener('click', () => finish(true));
      d.showModal();
    });
  }

  /* ==========================================================================
     Places: filter chips, cards, add/fav syncing
     ========================================================================== */
  function renderChips() {
    if (!els.chips) return;
    const types = ['All'];
    for (const d of state.dests) if (types.indexOf(d.type) === -1) types.push(d.type);
    if (state.filter.type !== 'All' && types.indexOf(state.filter.type) === -1) state.filter.type = 'All';
    els.chips.innerHTML = types.map(t => `<button class="chip${state.filter.type === t ? ' on' : ''}" type="button" data-type="${esc(t)}" aria-pressed="${state.filter.type === t}">${t === 'All' ? 'All places' : esc(t)}</button>`).join('');
  }

  function filteredDests() {
    const f = state.filter;
    const q = f.q.trim().toLowerCase();
    let list = state.dests.filter(d => {
      if (f.type !== 'All' && d.type !== f.type) return false;
      if (f.favOnly && !d.fav) return false;
      if (!q) return true;
      const hay = [d.name, d.type, d.short_desc, d.description || '', d.best_months || '', (d.highlights || []).join(' ')].join(' ').toLowerCase();
      return q.split(/\s+/).every(w => hay.indexOf(w) !== -1);
    });
    const order = new Map(state.dests.map((d, i) => [d.id, i]));
    const sorters = {
      recommended: (a, b) => (order.get(a.id) - order.get(b.id)),
      rating: (a, b) => (b.rating - a.rating) || (b.review_count - a.review_count) || (order.get(a.id) - order.get(b.id)),
      'cost-asc': (a, b) => (a.cost - b.cost) || (order.get(a.id) - order.get(b.id)),
      'nights-desc': (a, b) => (b.nights - a.nights) || (b.rating - a.rating) || (order.get(a.id) - order.get(b.id)),
      name: (a, b) => a.name.localeCompare(b.name)
    };
    list = list.slice().sort(sorters[f.sort] || sorters.recommended);
    return list;
  }

  function cardHtml(d, idx) {
    const on = currentHas(d.id);
    const rating = Number(d.rating) || 0;
    return `<article class="card" data-id="${d.id}" style="--tone:${esc(d.color)};--idx:${Math.min(idx, 12)}" tabindex="0" role="button" aria-label="${esc(d.name)} — open details">
      <span class="card-glow" aria-hidden="true"></span>
      <div class="place-top">
        <span class="place-icon" aria-hidden="true">${d.icon}</span>
        <button class="fav-btn${d.fav ? ' on' : ''}" type="button" data-fav="${d.id}" aria-pressed="${d.fav ? 'true' : 'false'}" aria-label="${d.fav ? 'Remove' : 'Add'} ${esc(d.name)} ${d.fav ? 'from' : 'to'} favourites">${icon('heart')}</button>
      </div>
      <div class="place-meta">
        <span class="badge">${esc(d.type)}</span>
        <span class="rating">${starsHtml(rating)}<b>${rating ? rating.toFixed(1) : 'New'}</b><small>(${d.review_count})</small></span>
      </div>
      <h3>${esc(d.name)}</h3>
      <p>${esc(d.short_desc)}</p>
      <div class="place-info">
        <span>🌙 ${d.nights} ${d.nights === 1 ? 'night' : 'nights'} suggested</span>
        <span>🎟️ ${rs(d.cost)} activities</span>
        <span>📅 ${esc(d.best_months)}</span>
      </div>
      <div class="card-actions">
        <button class="btn sm${on ? ' added' : ''}" type="button" data-add="${d.id}">${on ? icon('check') + 'Added' : '+ Add to trip'}</button>
        <button class="btn ghost sm" type="button" data-details="${d.id}">Details</button>
      </div>
    </article>`;
  }

  function renderCards() {
    if (!els.grid) return;
    const list = filteredDests();
    els.grid.innerHTML = list.map(cardHtml).join('');
    if (els.gridEmpty) els.gridEmpty.hidden = list.length > 0;
  }

  function syncAddButtons() {
    const t = current();
    const set = new Set(t ? t.stops : []);
    $$('[data-add]').forEach(btn => {
      const on = set.has(Number(btn.dataset.add));
      btn.classList.toggle('added', on);
      btn.innerHTML = on ? icon('check') + 'Added' : '+ Add to trip';
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  function syncFavButtons() {
    if (state.favIds.size === 0) {
      els.favToggleWrap.hidden = true;
      if (state.filter.favOnly) {
        state.filter.favOnly = false;
        if (els.favOnly) els.favOnly.checked = false;
      }
    } else {
      els.favToggleWrap.hidden = false;
    }
    $$('[data-fav]').forEach(btn => {
      const d = state.destById.get(Number(btn.dataset.fav));
      if (!d) return;
      const on = !!d.fav;
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (btn.classList.contains('fav-btn')) {
        btn.classList.toggle('on', on);
        btn.setAttribute('aria-label', `${on ? 'Remove' : 'Add'} ${d.name} ${on ? 'from' : 'to'} favourites`);
      } else {
        btn.classList.toggle('added', on);
        const sp = btn.querySelector('span');
        if (sp) sp.textContent = on ? 'Saved to wishlist' : 'Save to wishlist';
      }
    });
  }

  /* ==========================================================================
     Add / remove stops + favourites
     ========================================================================== */
  function addStop(id, opts) {
    opts = opts || {};
    id = Number(id);
    const d = state.destById.get(id);
    const t = current();
    if (!d || !t) return;
    const idx = t.stops.indexOf(id);
    if (idx !== -1) {
      if (opts.openIfPresent) { openDestModal(id); return; }
      t.stops.splice(idx, 1);
      markDirty();
      refreshPlanner();
      toast(`Removed ${d.name} from your route`, 'info');
      return;
    }
    if (t.stops.length >= MAX_STOPS) { toast(`A trip can have up to ${MAX_STOPS} stops.`, 'err'); return; }
    t.stops.push(id);
    markDirty();
    refreshPlanner();
    toast(`${d.icon} ${d.name} added to your route`);
  }

  async function toggleFav(id, btn) {
    id = Number(id);
    const d = state.destById.get(id);
    if (!d) return;
    if (!state.user) {
      toast('Sign in to save favourites to your wishlist.', 'info');
      return;
    }
    const prev = !!d.fav;
    if (btn && btn.classList.contains('fav-btn')) {
      btn.classList.add('pop');
      setTimeout(() => btn.classList.remove('pop'), 420);
    }
    d.fav = !prev;
    if (d.fav) state.favIds.add(id); else state.favIds.delete(id);
    syncFavButtons();
    if (state.filter.favOnly) renderCards();
    try {
      const res = await api('favorites.php', { method: 'POST', body: { destination_id: id } });
      const now = !!res.favorited;
      if (now !== d.fav) {
        d.fav = now;
        if (now) state.favIds.add(id); else state.favIds.delete(id);
        syncFavButtons();
        if (state.filter.favOnly) renderCards();
      }
      toast(now ? `${d.icon} ${d.name} saved to your wishlist` : `${d.name} removed from your wishlist`, now ? '' : 'info');
    } catch (e) {
      d.fav = prev;
      if (prev) state.favIds.add(id); else state.favIds.delete(id);
      syncFavButtons();
      if (state.filter.favOnly) renderCards();
      if (e.status === 401) toast('Please sign in again to update favourites.', 'err');
      else toast(e.message || 'Could not update favourites.', 'err');
    }
  }

  /* ==========================================================================
     Destination modal: details + live weather + reviews
     ========================================================================== */
  function reviewListHtml(reviews, user) {
    if (!reviews || !reviews.length) return '<p class="reviews-empty">No reviews yet — be the first to share your experience.</p>';
    return reviews.map(r => {
      const mine = user && Number(r.user_id) === Number(user.id);
      return `<div class="review-item${mine ? ' mine' : ''}">
        <div class="review-item-top">
          <span class="avatar sm" aria-hidden="true">${esc(r.initials || '')}</span>
          <span><b>${esc(r.name)}${mine ? '<span class="mine-tag">You</span>' : ''}</b><small>${esc(sqlMonthYearFmt(r.created_at))}</small></span>
          ${starsHtml(r.rating)}
        </div>
        ${r.title ? `<h5>${esc(r.title)}</h5>` : ''}
        <p>${esc(r.body)}</p>
      </div>`;
    }).join('');
  }

  function destModalHtml(d) {
    const on = currentHas(d.id);
    const rating = Number(d.rating) || 0;
    return `<div class="dest-head">
        <div class="dest-icon" style="--tone:${esc(d.color)}" aria-hidden="true">${d.icon}</div>
        <div>
          <span class="badge">${esc(d.type)}</span>
          <h2 id="dlgTitle">${esc(d.name)}</h2>
          <div class="dest-tags">
            <span class="rating">${starsHtml(rating)}<b>${rating ? rating.toFixed(1) : 'New'}</b><small>(${d.review_count} review${d.review_count === 1 ? '' : 's'})</small></span>
            <span>·</span><span>Best time: ${esc(d.best_months)}</span>
          </div>
        </div>
      </div>
      <p class="dest-desc">${esc(d.description)}</p>
      <div class="dest-actions">
        <button class="btn${on ? ' added' : ''}" type="button" data-add="${d.id}">${on ? icon('check') + 'Added' : '+ Add to trip'}</button>
        <button class="btn ghost${d.fav ? ' added' : ''}" type="button" data-fav="${d.id}" aria-pressed="${d.fav ? 'true' : 'false'}">${icon('heart')} <span>${d.fav ? 'Saved to wishlist' : 'Save to wishlist'}</span></button>
      </div>
      <div class="info-tiles">
        <div class="info-tile"><small>Suggested stay</small><b>${d.nights} ${d.nights === 1 ? 'night' : 'nights'}</b><span>${d.nights + 1} days incl. departure</span></div>
        <div class="info-tile"><small>Activities</small><b>${rs(d.cost)}</b><span>per person</span></div>
        <div class="info-tile"><small>Best months</small><b>${esc(d.best_months)}</b><span>shoulder seasons are quieter</span></div>
        <div class="info-tile wx-tile" id="wxTile"><small>Live weather</small><div class="wx-main"><em>⏳</em><b>Loading…</b></div><span>Open-Meteo</span></div>
      </div>
      <div class="hl-chips">${(d.highlights || []).map(h => `<span>✦ ${esc(h)}</span>`).join('')}</div>
      <div class="reviews-wrap" id="reviewsWrap">
        <div class="reviews-head"><h3>Traveller reviews</h3><span class="muted small">Loading reviews…</span></div>
        <div id="reviewFormWrap"></div>
        <div class="review-list" id="reviewList"></div>
      </div>`;
  }

  async function openDestModal(id) {
    id = Number(id);
    const d = state.destById.get(id);
    if (!d) return;
    const token = ++state.modalToken;
    openDlg(destModalHtml(d));

    // Live weather (async, non-blocking)
    api(`weather.php?lat=${encodeURIComponent(d.lat)}&lon=${encodeURIComponent(d.lon)}`).then(res => {
      if (token !== state.modalToken) return;
      const tile = document.getElementById('wxTile');
      const w = res.weather;
      if (!tile || !w) return;
      tile.innerHTML = `<small>Live weather now</small><div class="wx-main"><em>${w.icon || '🌤️'}</em><b>${Math.round(w.temp)}°C</b></div><span>${esc(w.label || 'Fair')}${w.humidity != null ? ' · ' + w.humidity + '% humidity' : ''}</span>`;
    }).catch(() => {
      if (token !== state.modalToken) return;
      const tile = document.getElementById('wxTile');
      if (tile) tile.innerHTML = `<small>Live weather</small><div class="wx-main"><em>🛰️</em><b>Offline</b></div><span>Unavailable right now</span>`;
    });

    // Reviews
    try {
      const res = await api(`reviews.php?destination_id=${id}`);
      if (token !== state.modalToken) return;
      renderReviews(res, d);
    } catch (e) {
      if (token !== state.modalToken) return;
      const wrap = document.getElementById('reviewsWrap');
      if (wrap) wrap.innerHTML = `<div class="reviews-head"><h3>Traveller reviews</h3></div><p class="reviews-empty">${esc(e.message || 'Could not load reviews.')}</p>`;
    }
  }

  function applySummary(d, summary) {
    if (!d || !summary) return;
    d.rating = Number(summary.avg) || 0;
    d.review_count = Number(summary.count) || 0;
  }

  function renderReviews(res, d) {
    const wrap = document.getElementById('reviewsWrap');
    if (!wrap) return;
    const sum = res.summary || { count: 0, avg: 0 };
    const mine = res.my_review || null;
    wrap.innerHTML = `
      <div class="reviews-head">
        <h3>Traveller reviews</h3>
        ${sum.count
          ? `<div class="review-score"><b>${Number(sum.avg).toFixed(1)}</b><div><span class="stars" aria-hidden="true">${starsInner(sum.avg)}</span><small>${sum.count} review${sum.count === 1 ? '' : 's'}</small></div></div>`
          : `<small class="muted">No reviews yet — be the first!</small>`}
      </div>
      <div id="reviewFormWrap"></div>
      <div class="review-list" id="reviewList">${reviewListHtml(res.reviews, state.user)}</div>`;

    const fw = document.getElementById('reviewFormWrap');
    if (!fw) return;
    if (!state.user) {
      const next = encodeURIComponent('index.php');
      fw.innerHTML = `<div class="guest-review-note">Been to ${esc(d.name)}? <a href="${esc(BASE)}login.php?next=${next}">Sign in</a> or <a href="${esc(BASE)}register.php?next=${next}">create a free account</a> to leave a review. Your draft trip in this browser comes with you.</div>`;
      return;
    }
    const r = mine || { rating: 5, title: '', body: '' };
    const starBits = [5, 4, 3, 2, 1].map(n =>
      `<input type="radio" id="rv-star-${n}" name="rvRating" value="${n}"${Number(r.rating) === n ? ' checked' : ''}><label for="rv-star-${n}" title="${n} star${n === 1 ? '' : 's'}"><svg class="star" aria-hidden="true"><use href="#i-star"/></svg></label>`
    ).join('');
    fw.innerHTML = `<form class="review-form" id="reviewForm" novalidate>
      <h4>${mine ? 'Update your review of ' + esc(d.name) : 'Write a review of ' + esc(d.name)}</h4>
      <div class="star-input" role="radiogroup" aria-label="Your rating">${starBits}</div>
      <div class="field"><input id="rvTitle" maxlength="90" placeholder="Headline (optional)" value="${esc(r.title || '')}" aria-label="Review headline"></div>
      <div class="field" style="margin-top:.55rem"><textarea id="rvBody" maxlength="700" rows="3" placeholder="What did you love? Tips for fellow travellers…" aria-label="Your review">${esc(r.body || '')}</textarea></div>
      <small class="err" id="rvErr"></small>
      <div class="row gap wrap" style="margin-top:.7rem">
        <button class="btn sm teal" type="submit" id="rvSubmit">${mine ? 'Update review' : 'Post review'}</button>
        <span class="rv-msg" id="rvMsg" role="status"></span>
      </div>
    </form>`;

    const form = document.getElementById('reviewForm');
    if (!form) return;
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const errEl = document.getElementById('rvErr');
      const msgEl = document.getElementById('rvMsg');
      const btn = document.getElementById('rvSubmit');
      errEl.textContent = '';
      msgEl.textContent = '';
      msgEl.className = 'rv-msg';
      const picked = form.querySelector('input[name="rvRating"]:checked');
      const rating = picked ? Number(picked.value) : 0;
      const title = document.getElementById('rvTitle').value.trim();
      const body = document.getElementById('rvBody').value.trim();
      if (!rating) { errEl.textContent = 'Pick a rating from 1 to 5 stars.'; return; }
      if (body.length < 10) { errEl.textContent = 'Tell fellow travellers a little more (at least 10 characters).'; return; }
      if (body.length > 700) { errEl.textContent = 'Keep your review under 700 characters.'; return; }
      btn.disabled = true;
      btn.classList.add('is-busy');
      const oldLabel = btn.textContent;
      btn.textContent = 'Posting…';
      const token = state.modalToken;
      try {
        const out = await api('reviews.php', { method: 'POST', body: { destination_id: d.id, rating, title, body } });
        if (token !== state.modalToken) return;
        applySummary(d, out.summary);
        renderReviews(out, d);
        renderCards();
        refreshStories();
        toast(out.message || 'Thanks for sharing your review!');
      } catch (err) {
        if (token !== state.modalToken) return;
        if (err.status === 401) { msgEl.textContent = 'Please sign in again to post your review.'; msgEl.className = 'rv-msg bad'; }
        else if (err.fields && Object.keys(err.fields).length) { errEl.textContent = Object.values(err.fields)[0]; }
        else { msgEl.textContent = err.message || 'Could not post your review.'; msgEl.className = 'rv-msg bad'; }
        btn.disabled = false;
        btn.classList.remove('is-busy');
        btn.textContent = oldLabel;
      }
    });
  }

  function storyHtml(r, i) {
    return `<article class="story rv in" style="--d:${Math.min(i * 60, 300)}ms">
      ${starsHtml(r.rating)}
      <h3>“${esc(r.title || 'Traveller note')}”</h3>
      <p>${esc(r.body)}</p>
      <footer>
        <span class="avatar sm" aria-hidden="true">${esc(r.initials || '')}</span>
        <span><b>${esc(r.name)}</b><small>${r.destination_icon || '📍'} ${esc(r.destination_name || '')} · ${esc(sqlMonthYearFmt(r.created_at))}</small></span>
      </footer>
    </article>`;
  }

  async function refreshStories() {
    const grid = document.getElementById('storiesGrid');
    if (!grid) return;
    try {
      const res = await api('reviews.php?latest=1&limit=6');
      if (Array.isArray(res.reviews) && res.reviews.length) {
        grid.innerHTML = res.reviews.map(storyHtml).join('');
      }
    } catch (e) { /* keep the server-rendered stories */ }
  }

  /* ==========================================================================
     Planner rendering
     ========================================================================== */
  function buildAddons() {
    if (!els.addonList) return;
    const addonCfg = CONFIG.addons || {};
    els.addonList.innerHTML = Object.keys(addonCfg).map(key => {
      const a = addonCfg[key];
      return `<label class="addon">
        <input type="checkbox" value="${esc(key)}"><span class="tick" aria-hidden="true"></span>
        <span class="addon-text"><b>${esc(a.label)}</b><small>${esc(a.blurb || '')}</small></span>
        <span class="addon-price">${rs(a.price)}<small>per ${esc(a.per)}</small></span>
      </label>`;
    }).join('');
  }

  function syncPlannerForm() {
    const t = current();
    if (!t) return;
    if (els.tripTitle && document.activeElement !== els.tripTitle) els.tripTitle.value = t.title || '';
    if (els.travellers && document.activeElement !== els.travellers) els.travellers.value = t.travellers;
    if (els.style) els.style.value = t.style;
    if (els.date && document.activeElement !== els.date) { els.date.value = t.start_date || ''; els.date.min = TODAY; }
    $$('#addonList input').forEach(inp => {
      const on = t.addons.indexOf(inp.value) !== -1;
      inp.checked = on;
      if (inp.closest('.addon')) inp.closest('.addon').classList.toggle('on', on);
    });
  }

  function renderTripSelect() {
    const sel = els.tripSelect;
    if (!sel) return;
    const t = current();
    const opts = [];
    if (state.user) {
      if (state.activeId === null) {
        const n = t ? t.stops.length : 0;
        opts.push(`<option value="">Draft${n ? ' · ' + n + ' stop' + (n === 1 ? '' : 's') : ''}</option>`);
      }
      state.trips.forEach(tr => {
        const n = tr.stops.length;
        opts.push(`<option value="${esc(String(tr.id))}">${esc(tr.title || 'Untitled trip')} · ${n} stop${n === 1 ? '' : 's'}</option>`);
      });
      sel.innerHTML = opts.join('');
      sel.hidden = !(opts.length > 1 || (state.activeId === null && state.trips.length > 0));
      sel.value = state.activeId === null ? '' : String(state.activeId);
    } else {
      state.trips.forEach(tr => {
        const n = tr.stops.length;
        opts.push(`<option value="${esc(String(tr.id))}">${esc(tr.title || 'Untitled trip')} · ${n} stop${n === 1 ? '' : 's'}</option>`);
      });
      sel.innerHTML = opts.join('');
      sel.hidden = state.trips.length <= 1;
      sel.value = state.activeId === null ? '' : String(state.activeId);
    }
  }

  function renderTripCount() {
    if (!els.tripCount) return;
    const n = state.trips.length + (state.user && state.activeId === null && state.draft.stops.length ? 1 : 0);
    els.tripCount.textContent = String(n);
  }

  function renderStops() {
    if (!els.stops) return;
    const t = current();
    const stops = t ? t.stops : [];
    if (!stops.length) {
      els.stops.innerHTML = `<div class="stop-empty"><b>Your route is empty</b>Tap a glowing pin on the 3D map, or open a place below and hit “Add to trip”.</div>`;
      return;
    }
    els.stops.innerHTML = stops.map((id, i) => {
      const d = state.destById.get(Number(id));
      if (!d) return '';
      return `<div class="stop" data-stop="${d.id}" style="animation-delay:${Math.min(i * 35, 220)}ms">
        <span class="stop-day" aria-hidden="true">${i + 1}</span>
        <div class="stop-main">
          <span class="stop-name"><em>${d.icon}</em> ${esc(d.name)} <span class="badge">${esc(d.type)}</span></span>
          <span class="stop-meta">${d.nights} ${d.nights === 1 ? 'night' : 'nights'} · ${rs(d.cost)} activities/person · best ${esc(d.best_months)}</span>
        </div>
        <div class="stop-actions">
          <button class="icon-btn" type="button" data-move="-1" data-id="${d.id}" aria-label="Move ${esc(d.name)} earlier"${i === 0 ? ' disabled' : ''}>↑</button>
          <button class="icon-btn" type="button" data-move="1" data-id="${d.id}" aria-label="Move ${esc(d.name)} later"${i === stops.length - 1 ? ' disabled' : ''}>↓</button>
          <button class="icon-btn rm" type="button" data-remove="${d.id}" aria-label="Remove ${esc(d.name)} from trip">${icon('x')}</button>
        </div>
      </div>`;
    }).join('');
  }

  function renderEstimate() {
    const t = current();
    if (!t || !els.estTotal) return;
    const stops = tripStops(t);
    const est = computeEstimate(stops, t.travellers, t.style, t.addons);
    const has = stops.length > 0;
    els.estTotal.textContent = rs(est.total);
    els.estPer.textContent = has ? `${rs(est.per_person)} per person · ${est.style_label}` : 'Add stops to see your estimate';
    els.estStops.textContent = String(est.stops);
    els.estNights.textContent = String(est.nights);
    els.estKm.textContent = String(est.distance_km);
    els.estDays.textContent = String(est.days);
    els.brkStay.textContent = rs(est.stay_cost);
    els.brkStayMeta.textContent = has ? `(${est.nights} night${est.nights === 1 ? '' : 's'} × ${est.rooms} room${est.rooms === 1 ? '' : 's'})` : '';
    els.brkAct.textContent = rs(est.activities_cost);
    els.brkTrans.textContent = rs(est.transport_cost);
    els.brkKmMeta.textContent = has ? `(${est.distance_km} km · ${est.vehicles} vehicle${est.vehicles === 1 ? '' : 's'})` : '';
    els.brkAddons.textContent = rs(est.addons_cost);
    els.brkFee.textContent = rs(est.service_fee);
    els.brkTotal.textContent = rs(est.total);
    if (state.lastTotal !== null && state.lastTotal !== est.total && els.flipCard) els.flipCard.classList.remove('flipped');
    state.lastTotal = est.total;
  }

  function renderItineraryPreview() {
    if (!els.itinPreview) return;
    const t = current();
    const stops = tripStops(t);
    if (!stops.length) {
      els.itinPreview.hidden = true;
      els.itinList.innerHTML = '';
      return;
    }
    els.itinPreview.hidden = false;
    const days = buildItinerary(stops, (t.start_date && t.start_date >= TODAY) ? t.start_date : null);
    els.itinList.innerHTML = days.map(dn => `<div class="itin-day">
      <span class="d">Day ${dn.day}</span>
      <span class="t"><em>${dn.icon}</em>${esc(dn.title)}</span>
      ${dn.date ? `<span class="dt">${esc(dn.date)}</span>` : ''}
    </div>`).join('');
  }

  function renderHero() {
    const t = current();
    const stops = tripStops(t);
    const est = computeEstimate(stops, t ? t.travellers : 2, t ? t.style : 'comfort', t ? t.addons : []);
    if (els.heroRoute) {
      const text = stops.length ? stops.map(d => d.name).join(' → ') : 'Tap a pin to start your loop';
      els.heroRoute.textContent = text;
      els.heroRoute.title = text;
    }
    if (els.heroMeta) els.heroMeta.textContent = `${stops.length} stop${stops.length === 1 ? '' : 's'} · ${est.nights} night${est.nights === 1 ? '' : 's'}`;
    if (els.heroTotal) els.heroTotal.textContent = rs(est.total);
    if (els.routeFacts) {
      els.routeFacts.innerHTML = stops.length
        ? `<b>${stops.length}</b> stop${stops.length === 1 ? '' : 's'} · <b>${est.nights}</b> night${est.nights === 1 ? '' : 's'} · ~<b>${est.distance_km}</b> km`
        : 'No stops yet';
    }
    const ids = t ? t.stops.slice() : [];
    window.__ISLAND_ROUTE__ = ids;
    if (window.Island3D && typeof window.Island3D.setRoute === 'function') window.Island3D.setRoute(ids);
  }

  function refreshPlanner(syncForm) {
    if (syncForm) syncPlannerForm();
    renderTripSelect();
    renderTripCount();
    renderStops();
    renderEstimate();
    renderItineraryPreview();
    renderHero();
    syncAddButtons();
  }

  /* ==========================================================================
     Planner interactions
     ========================================================================== */
  function reorderStop(id, dir) {
    const t = current();
    if (!t) return;
    const i = t.stops.indexOf(Number(id));
    const j = i + dir;
    if (i < 0 || j < 0 || j >= t.stops.length) return;
    const tmp = t.stops[i];
    t.stops[i] = t.stops[j];
    t.stops[j] = tmp;
    markDirty();
    refreshPlanner();
  }

  function removeStop(id) {
    const t = current();
    const d = state.destById.get(Number(id));
    if (!t) return;
    const i = t.stops.indexOf(Number(id));
    if (i < 0) return;
    t.stops.splice(i, 1);
    markDirty();
    refreshPlanner();
    if (d) toast(`Removed ${d.name} from your route`, 'info');
  }

  function readAddonsFromForm() {
    return $$('#addonList input').filter(inp => inp.checked).map(inp => inp.value);
  }

  function clearFormErrors() {
    $$('#bookForm .err').forEach(el => { el.textContent = ''; });
    $$('#bookForm .invalid').forEach(el => el.classList.remove('invalid'));
  }

  function showFormErrors(fields) {
    const map = { travellers: 'travellers', start_date: 'date', date: 'date', name: 'name', email: 'email', phone: 'phone', notes: 'notes' };
    const inputs = { travellers: 'travellers', date: 'date', name: 'bname', email: 'bemail', phone: 'bphone', notes: 'bnotes' };
    for (const key of Object.keys(fields || {})) {
      const k = map[key] || key;
      const err = document.getElementById('e-' + k);
      if (err) err.textContent = fields[key];
      const inp = inputs[k] ? document.getElementById(inputs[k]) : null;
      if (inp) inp.classList.add('invalid');
    }
    const firstInp = $('#bookForm .invalid');
    if (firstInp && typeof firstInp.focus === 'function') firstInp.focus({ preventScroll: false });
  }

  function bindPlanner() {
    if (!els.tripTitle) return;

    els.tripTitle.addEventListener('input', () => {
      const t = current();
      if (!t) return;
      t.title = els.tripTitle.value;
      markDirty();
      renderTripSelect();
    });

    if (els.tripSelect) els.tripSelect.addEventListener('change', async () => {
      const v = els.tripSelect.value;
      const id = v === '' ? null : (state.user ? Number(v) : v);
      await switchTrip(id);
    });

    if (els.newTripBtn) els.newTripBtn.addEventListener('click', async () => {
      await newTrip();
      if (els.dlg && els.dlg.open && els.dlg.dataset.mode === 'trips') renderTripsModal();
    });

    if (els.browseBtn) els.browseBtn.addEventListener('click', () => {
      const places = document.getElementById('places');
      if (places) places.scrollIntoView({ behavior: REDUCED ? 'auto' : 'smooth', block: 'start' });
    });

    if (els.shareTripBtn) els.shareTripBtn.addEventListener('click', () => shareStops(current() ? current().stops : []));

    // Stops list (reorder / remove)
    els.stops.addEventListener('click', e => {
      const rm = e.target.closest('[data-remove]');
      if (rm) { removeStop(rm.dataset.remove); return; }
      const mv = e.target.closest('[data-move]');
      if (mv) { reorderStop(mv.dataset.id, Number(mv.dataset.move)); }
    });

    // Travellers
    els.travellers.addEventListener('input', () => {
      const v = parseInt(els.travellers.value, 10);
      if (!Number.isFinite(v) || v < 1 || v > MAX_T) return;
      const t = current();
      if (!t || t.travellers === v) return;
      t.travellers = v;
      markDirty();
      renderEstimate();
      renderItineraryPreview();
      renderHero();
    });
    els.travellers.addEventListener('change', () => {
      const t = current();
      if (!t) return;
      let v = parseInt(els.travellers.value, 10);
      if (!Number.isFinite(v)) v = t.travellers;
      v = clamp(v, 1, MAX_T);
      els.travellers.value = String(v);
      if (t.travellers !== v) { t.travellers = v; markDirty(); }
      renderEstimate();
      renderItineraryPreview();
      renderHero();
    });

    // Stay style
    els.style.addEventListener('change', () => {
      const t = current();
      if (!t) return;
      t.style = CONFIG.stayStyles && CONFIG.stayStyles[els.style.value] ? els.style.value : 'comfort';
      markDirty();
      renderEstimate();
    });

    // Start date
    els.date.addEventListener('change', () => {
      const t = current();
      if (!t) return;
      const v = els.date.value;
      const errEl = document.getElementById('e-date');
      if (errEl) errEl.textContent = '';
      if (v && v < TODAY) {
        if (errEl) errEl.textContent = 'Start date cannot be in the past.';
        els.date.classList.add('invalid');
        return;
      }
      els.date.classList.remove('invalid');
      t.start_date = v || '';
      markDirty();
      renderItineraryPreview();
    });
    els.date.addEventListener('input', () => {
      els.date.classList.remove('invalid');
      const errEl = document.getElementById('e-date');
      if (errEl) errEl.textContent = '';
    });

    // Add-ons
    els.addonList.addEventListener('change', e => {
      const inp = e.target.closest('input[type="checkbox"]');
      if (!inp) return;
      const t = current();
      if (!t) return;
      t.addons = readAddonsFromForm();
      if (inp.closest('.addon')) inp.closest('.addon').classList.toggle('on', inp.checked);
      markDirty();
      renderEstimate();
    });

    // Flip estimate card
    if (els.flipCard) {
      const flip = () => {
        const on = els.flipCard.classList.toggle('flipped');
        els.flipCard.setAttribute('aria-pressed', on ? 'true' : 'false');
      };
      els.flipCard.addEventListener('click', flip);
      els.flipCard.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); flip(); }
      });
    }

    // Contact inputs: clear errors as the user types
    [['bname', 'name'], ['bemail', 'email'], ['bphone', 'phone'], ['bnotes', 'notes']].forEach(([id, key]) => {
      const inp = document.getElementById(id);
      if (!inp) return;
      inp.addEventListener('input', () => {
        inp.classList.remove('invalid');
        const err = document.getElementById('e-' + key);
        if (err) err.textContent = '';
      });
    });

    // Contact details remembered locally
    ['bname', 'bemail', 'bphone', 'bnotes'].forEach(id => {
      const inp = document.getElementById(id);
      if (inp) inp.addEventListener('change', rememberContact);
    });

    els.bookForm.addEventListener('submit', onBookSubmit);
  }

  function rememberContact() {
    try {
      localStorage.setItem(LS_CONTACT, JSON.stringify({
        phone: els.bphone ? els.bphone.value.trim() : '',
        notes: els.bnotes ? els.bnotes.value.trim() : ''
      }));
    } catch (e) { /* ignore */ }
  }
  function restoreContact() {
    try {
      const c = JSON.parse(localStorage.getItem(LS_CONTACT) || 'null');
      if (!c) return;
      if (els.bphone && !els.bphone.value) els.bphone.value = c.phone || '';
      if (els.bnotes && !els.bnotes.value) els.bnotes.value = c.notes || '';
    } catch (e) { /* ignore */ }
  }

  async function onBookSubmit(e) {
    e.preventDefault();
    clearFormErrors();
    const t = current();
    if (!t) return;
    const stops = tripStops(t);
    if (!stops.length) {
      toast('Add at least one place to your trip first.', 'err');
      scrollToPlan();
      return;
    }
    const vals = {
      name: els.bname.value.trim(),
      email: els.bemail.value.trim(),
      phone: els.bphone.value.trim(),
      notes: els.bnotes.value.trim(),
      start_date: els.date.value.trim(),
      travellers: clamp(parseInt(els.travellers.value, 10) || t.travellers, 1, MAX_T),
      style: (CONFIG.stayStyles && CONFIG.stayStyles[els.style.value]) ? els.style.value : t.style,
      addons: readAddonsFromForm()
    };
    const errs = {};
    if (!vals.start_date) errs.start_date = 'Pick a start date for your trip.';
    else if (vals.start_date < TODAY) errs.start_date = 'Start date cannot be in the past.';
    else if (vals.start_date > addYearsYmd(TODAY, 1)) errs.start_date = 'Bookings open up to 12 months ahead.';
    if (vals.name.length < 2) errs.name = 'Enter your full name.';
    if (vals.name.length > 80) errs.name = 'Name is too long.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(vals.email) || vals.email.length > 160) errs.email = 'Enter a valid email address.';
    if (vals.phone && !/^[0-9+\-\s()]{7,20}$/.test(vals.phone)) errs.phone = 'Enter a valid phone number (digits, spaces, + and - only).';
    if (vals.notes.length > 500) errs.notes = 'Keep notes under 500 characters.';
    if (Object.keys(errs).length) {
      showFormErrors(errs);
      const firstKey = Object.keys(errs)[0];
      const el = document.getElementById('e-' + (firstKey === 'start_date' ? 'date' : firstKey));
      if (el) el.scrollIntoView({ behavior: REDUCED ? 'auto' : 'smooth', block: 'center' });
      return;
    }

    // Guests: keep the draft, then sign in to book
    if (!state.user) {
      saveGuestStore();
      rememberContact();
      toast('Create a free account or sign in to send your trip request…', 'info', 2200);
      const next = encodeURIComponent('index.php?book=1#plan');
      setTimeout(() => { window.location.href = BASE + 'login.php?next=' + next; }, 650);
      return;
    }

    const btn = els.bookSubmit;
    const lbl = els.bookSubmitLabel;
    btn.classList.add('is-busy');
    btn.disabled = true;
    lbl.textContent = 'Sending request…';
    try {
      // Sync the planner values into the saved trip first
      t.travellers = vals.travellers;
      t.style = vals.style;
      t.start_date = vals.start_date;
      t.addons = vals.addons.slice();
      els.style.value = t.style;
      markDirty(false);
      await flushSave();
      const live = current();
      const res = await api('bookings.php', {
        method: 'POST',
        body: {
          trip_id: live.id,
          start_date: vals.start_date,
          name: vals.name,
          email: vals.email,
          phone: vals.phone,
          notes: vals.notes,
          travellers: vals.travellers,
          style: vals.style,
          addons: vals.addons
        }
      });
      live.booking = { ref: res.booking.ref, status: res.booking.status || 'pending' };
      if (res.trip) {
        live.start_date = res.trip.start_date || live.start_date;
        live.travellers = res.trip.travellers;
        live.style = res.trip.style;
        live.addons = (res.trip.addons || live.addons).slice();
      }
      rememberContact();
      renderTripSelect();
      showBookingSuccess(res.booking, vals.name);
    } catch (err) {
      if (err.status === 401) {
        saveGuestStore();
        window.location.href = BASE + 'login.php?next=' + encodeURIComponent('index.php?book=1#plan');
        return;
      }
      if (err.fields && Object.keys(err.fields).length) {
        showFormErrors(err.fields);
        const generic = ['stops', 'style', 'addons', 'trip'].map(k => err.fields[k]).filter(Boolean);
        if (generic.length) toast(generic[0], 'err');
      } else {
        toast(err.message || 'Could not send the request. Please try again.', 'err');
      }
    } finally {
      btn.classList.remove('is-busy');
      btn.disabled = false;
      lbl.textContent = 'Save & request trip';
    }
  }

  function showBookingSuccess(b, name) {
    const itinUrl = BASE + 'itinerary.php?token=' + encodeURIComponent(b.share_token || '');
    const lines = `<p class="success-lines">Thanks${name ? ', ' + esc(name.split(/\s+/)[0]) : ''} — your route is with us. We check availability and confirm by email within 24 hours. No payment is taken online.</p>
      <p class="success-lines"><b>${rs(b.total)}</b> estimate · ${b.travellers} traveller${b.travellers === 1 ? '' : 's'} · ${b.nights} night${b.nights === 1 ? '' : 's'} · starts ${esc(fmtNice(b.start_date))}</p>`;
    openDlg(`<div class="success-card">
      <div class="success-check" aria-hidden="true">${icon('check')}</div>
      <h3 id="dlgTitle">Trip request sent!</h3>
      <span class="ref">Booking ref · ${esc(b.ref)}</span>
      ${lines}
      <div class="modal-actions">
        ${b.share_token ? `<a class="btn" href="${esc(itinUrl)}">View day-by-day itinerary</a>` : ''}
        <a class="btn ghost" href="${esc(BASE)}dashboard.php">Go to dashboard</a>
        <button class="btn ghost" type="button" data-close-dlg>Keep planning</button>
      </div>
    </div>`);
  }

  /* ==========================================================================
     Trip switching, new / delete, sharing, My Trips modal
     ========================================================================== */
  function copyText(text) {
    const fallback = () => {
      try {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        const ok = document.execCommand('copy');
        ta.remove();
        return ok;
      } catch (e) { return false; }
    };
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text).then(() => true).catch(fallback);
    }
    return Promise.resolve(fallback());
  }

  function shareStops(stops) {
    const ids = (stops || []).filter(id => state.destById.has(Number(id)));
    if (!ids.length) { toast('Add a stop before sharing your route.', 'info'); return; }
    const url = location.origin + BASE + 'index.php?stops=' + ids.join(',') + '#plan';
    copyText(url).then(ok => {
      if (ok) toast('Share link copied — send it to your travel buddy!');
      else toast(url, 'info', 6000);
    });
  }

  async function switchTrip(id) {
    await flushSave();
    if (state.user) {
      if (id === null || id === '' || id === undefined) {
        state.activeId = null;
        state.draft = blankTrip();
      } else {
        const found = state.trips.find(t => sameId(t.id, id));
        state.activeId = found ? found.id : (state.trips.length ? state.trips[0].id : null);
      }
    } else {
      const found = state.trips.find(t => sameId(t.id, id));
      if (found) state.activeId = found.id;
    }
    state.save.savedRev = state.rev;
    writeActive();
    refreshPlanner(true);
    if (!state.user) saveGuestStore();
    setSaveBadge('saved');
  }

  async function newTrip() {
    await flushSave();
    const t = current();
    if (t && t.stops.length === 0 && !(t.title || '').trim()) {
      toast('Your current trip is still empty — add a place to begin.', 'info');
      scrollToPlan();
      return;
    }
    if (state.user) {
      state.draft = blankTrip();
      state.activeId = null;
      state.save.savedRev = state.rev;
      writeActive();
    } else {
      const nt = cleanTrip({ id: newLocalId(), title: '', stops: [], travellers: 2, style: 'comfort', addons: [], start_date: '' });
      state.trips.unshift(nt);
      state.activeId = nt.id;
      saveGuestStore();
      writeActive();
    }
    refreshPlanner(true);
    scrollToPlan();
    toast('New trip started — tap a pin or add places below.', 'info');
  }

  async function deleteTrip(id) {
    const tr = state.trips.find(x => sameId(x.id, id));
    if (!tr) return;
    const ok = await confirmDlg(
      `Delete “${tr.title || 'Untitled trip'}”? This cannot be undone.${tr.booking ? ' Its booking requests stay on your dashboard.' : ''}`,
      { title: 'Delete trip', ok: 'Delete trip', danger: true }
    );
    if (!ok) return;
    const wasActive = sameId(state.activeId, tr.id);
    if (state.user) {
      clearTimeout(state.save.timer);
      while (state.save.saving) await sleep(25);
      try {
        const res = await api('trips.php', { method: 'DELETE', body: { id: tr.id } });
        applyTripsFromServer(res.trips, wasActive ? null : state.activeId);
      } catch (e) {
        toast(e.message || 'Could not delete that trip.', 'err');
        return;
      }
      if (wasActive || (state.activeId !== null && !state.trips.some(x => sameId(x.id, state.activeId)))) {
        state.activeId = state.trips.length ? state.trips[0].id : null;
        if (state.activeId === null) state.draft = blankTrip();
        writeActive();
      }
      state.save.savedRev = state.rev;
      refreshPlanner(wasActive);
    } else {
      state.trips = state.trips.filter(x => !sameId(x.id, tr.id));
      if (!state.trips.length) state.trips.push(cleanTrip({ id: newLocalId() }));
      if (wasActive || !state.trips.some(x => sameId(x.id, state.activeId))) state.activeId = state.trips[0].id;
      saveGuestStore();
      writeActive();
      refreshPlanner(true);
    }
    renderTripsModal();
    toast('Trip deleted', 'info');
  }

  function tripRowHtml(tr) {
    const stops = tripStops(tr);
    const est = computeEstimate(stops, tr.travellers, tr.style, tr.addons);
    const active = sameId(tr.id, state.activeId);
    let bk = '';
    if (tr.booking && state.user) {
      const m = statusMeta(tr.booking.status);
      bk = `<span class="badge ${m[1]}">${m[0]}${tr.booking.ref ? ' · ' + esc(tr.booking.ref) : ''}</span>`;
    }
    const idStr = esc(String(tr.id));
    return `<div class="trip-row${active ? ' active' : ''}">
      <div class="trip-row-main">
        <b>${esc(tr.title || 'Untitled trip')}${active ? ' <span class="badge ok">Open now</span>' : ''}${bk ? ' ' + bk : ''}</b>
        <small>${stops.length ? esc(stops.map(s => s.name).join(' → ')) : 'No stops yet'}</small>
        <small>${stops.length
          ? `${est.stops} stop${est.stops === 1 ? '' : 's'} · ${est.nights} night${est.nights === 1 ? '' : 's'} · ${rs(est.total)}`
          : 'Add places to start'}${tr.start_date ? ' · starts ' + esc(fmtNice(tr.start_date)) : ''}</small>
      </div>
      <div class="trip-row-actions">
        <button class="btn sm${active ? ' teal' : ''}" type="button" data-trip-open="${idStr}">${active ? 'Continue' : 'Open'}</button>
        ${tr.booking && state.user ? `<a class="btn ghost sm" href="${esc(BASE)}itinerary.php?trip=${encodeURIComponent(tr.id)}">Itinerary</a>` : ''}
        <button class="btn ghost sm" type="button" data-trip-share="${idStr}">Share</button>
        <button class="btn ghost sm" type="button" data-trip-delete="${idStr}">Delete</button>
      </div>
    </div>`;
  }

  function tripsModalHtml() {
    const isGuest = !state.user;
    const rows = state.trips.slice().map(tripRowHtml).join('');
    return `<div class="modal-head row-between">
        <div>
          <h3 id="dlgTitle">My trips</h3>
          <p>${isGuest ? 'Saved in this browser. Sign in to keep them on your account and request bookings.' : 'Saved to your account. Open a trip in the planner, share its route or jump to its itinerary.'}</p>
        </div>
        <button class="btn sm" type="button" data-trip-new>+ New trip</button>
      </div>
      <div class="trip-list">${rows || '<p class="empty">No trips yet. Close this and tap a glowing pin on the 3D map to start one.</p>'}</div>
      ${isGuest ? `<div class="guest-review-note" style="margin-top:1rem">Planning as a guest — your trips live in this browser only. <a href="${esc(BASE)}login.php">Sign in</a> or <a href="${esc(BASE)}register.php">create a free account</a> to book and keep them forever.</div>` : ''}`;
  }

  function renderTripsModal() {
    if (!els.dlg || !els.dlg.open || els.dlg.dataset.mode !== 'trips') return;
    const sc = els.dlg.querySelector('.dlg-scroll');
    const top = sc ? sc.scrollTop : 0;
    openDlg(tripsModalHtml());
    els.dlg.dataset.mode = 'trips';
    const sc2 = els.dlg.querySelector('.dlg-scroll');
    if (sc2) sc2.scrollTop = top;
  }

  async function openTripsModal() {
    state.modalToken++;
    if (!state.user) {
      openDlg(tripsModalHtml());
      els.dlg.dataset.mode = 'trips';
      return;
    }
    openDlg(`<div class="modal-head"><h3 id="dlgTitle">My trips</h3><p>Loading your saved trips…</p></div>`);
    els.dlg.dataset.mode = 'trips';
    const token = state.modalToken;
    try {
      await flushSave();
      const res = await api('trips.php');
      if (token !== state.modalToken) return;
      applyTripsFromServer(res.trips, state.activeId === null ? null : state.activeId);
      renderTripsModal();
    } catch (e) {
      if (token !== state.modalToken) return;
      openDlg(`<div class="modal-head"><h3 id="dlgTitle">My trips</h3><p>${esc(e.message || 'Could not load your trips.')}</p></div>
        <div class="modal-actions"><button class="btn" type="button" data-open-trips>Try again</button></div>`);
      els.dlg.dataset.mode = 'trips';
    }
  }

  async function onDbodyClick(e) {
    if (!els.dlg || !els.dlg.open || els.dlg.dataset.mode !== 'trips') return;
    const openBtn = e.target.closest('[data-trip-open]');
    if (openBtn) {
      const v = openBtn.dataset.tripOpen;
      await switchTrip(state.user ? Number(v) : v);
      closeDlg();
      scrollToPlan();
      return;
    }
    const shareBtn = e.target.closest('[data-trip-share]');
    if (shareBtn) {
      const tr = state.trips.find(x => sameId(x.id, shareBtn.dataset.tripShare));
      if (tr) shareStops(tr.stops);
      return;
    }
    const delBtn = e.target.closest('[data-trip-delete]');
    if (delBtn) { await deleteTrip(delBtn.dataset.tripDelete); return; }
    if (e.target.closest('[data-trip-new]')) {
      closeDlg();
      await newTrip();
    }
  }

  /* ==========================================================================
     Guest draft import + boot flow (URL params, active trip)
     ========================================================================== */
  async function importGuestDraft() {
    const gs = readGuestStore();
    if (!gs || !Array.isArray(gs.trips)) return { count: 0, activeId: null };
    const list = gs.trips.map(cleanTrip).filter(t => t.stops.length > 0);
    if (!list.length) {
      try { localStorage.removeItem(LS_GUEST); } catch (e) { /* ignore */ }
      return { count: 0, activeId: null };
    }
    const activeGuestId = gs.activeId !== undefined && gs.activeId !== null ? String(gs.activeId) : '';
    const remaining = [];
    let count = 0, activeId = null;
    for (const g of list) {
      if (state.trips.length + count >= MAX_TRIPS) { remaining.push(g); continue; }
      try {
        const payload = { title: g.title || '', stops: g.stops, travellers: g.travellers, style: g.style, addons: g.addons };
        if (g.start_date && g.start_date >= TODAY) payload.start_date = g.start_date;
        const res = await api('trips.php', { method: 'POST', body: payload });
        const saved = cleanTrip(res.trip);
        if (!state.trips.some(x => sameId(x.id, saved.id))) state.trips.unshift(saved);
        count++;
        if (String(g.id) === activeGuestId) activeId = saved.id;
      } catch (e) {
        remaining.push(g);
        if (e.status === 401) break;
      }
    }
    try {
      if (remaining.length) localStorage.setItem(LS_GUEST, JSON.stringify({ trips: remaining, activeId: remaining[0].id }));
      else localStorage.removeItem(LS_GUEST);
    } catch (e) { /* ignore */ }
    return { count, activeId };
  }

  async function initTripsFlow() {
    const url = new URL(location.href);
    const params = url.searchParams;
    let bootMsg = null;
    let importInfo = { count: 0, activeId: null };

    if (state.user) {
      state.trips = (BOOT.trips || []).map(cleanTrip);
      importInfo = await importGuestDraft();
      try {
        const res = await api('trips.php');
        applyTripsFromServer(res.trips, null);
      } catch (e) { /* keep BOOT trips */ }
      let activeId = null;
      const tripParam = params.get('trip');
      if (tripParam && /^\d+$/.test(tripParam)) {
        const found = state.trips.find(x => sameId(x.id, Number(tripParam)));
        if (found) activeId = found.id;
      }
      if (activeId === null && importInfo.activeId !== null) activeId = importInfo.activeId;
      if (activeId === null) {
        const saved = readActive();
        if (saved && /^\d+$/.test(saved)) {
          const found = state.trips.find(x => sameId(x.id, Number(saved)));
          if (found) activeId = found.id;
        }
      }
      if (activeId === null && state.trips.length) activeId = state.trips[0].id;
      state.activeId = activeId;
      state.save.savedRev = state.rev;
    } else {
      const gs = readGuestStore();
      let trips = [];
      if (gs && Array.isArray(gs.trips)) {
        trips = gs.trips.map(raw => {
          const t = cleanTrip(raw);
          if (t.id === null || t.id === undefined || typeof t.id === 'number') t.id = newLocalId();
          t.id = String(t.id);
          return t;
        });
      }
      if (!trips.length) trips = [cleanTrip({ id: newLocalId() })];
      state.trips = trips;
      const saved = gs && gs.activeId !== undefined && gs.activeId !== null ? String(gs.activeId) : '';
      const savedTrip = state.trips.find(x => String(x.id) === saved);
      state.activeId = savedTrip ? savedTrip.id : state.trips[0].id;
      saveGuestStore();
      writeActive();
    }

    // Shared route link: ?stops=1,2,3
    if (params.has('stops')) {
      const ids = [];
      (params.get('stops') || '').split(',').forEach(part => {
        const id = parseInt(part, 10);
        if (state.destById.has(id) && ids.indexOf(id) === -1 && ids.length < MAX_STOPS) ids.push(id);
      });
      if (ids.length) {
        const title = 'Trip to ' + state.destById.get(ids[0]).name;
        if (state.user) {
          try {
            const res = await api('trips.php', { method: 'POST', body: { title, stops: ids, travellers: 2, style: 'comfort', addons: [] } });
            state.activeId = res.trip.id;
            applyTripsFromServer(res.trips, res.trip.id);
            state.save.savedRev = state.rev;
          } catch (e) {
            bootMsg = { msg: e.message || 'Could not import the shared route.', type: 'err' };
          }
        } else {
          const nt = cleanTrip({ id: newLocalId(), title, stops: ids, travellers: 2, style: 'comfort', addons: [], start_date: '' });
          state.trips.unshift(nt);
          state.activeId = nt.id;
          saveGuestStore();
        }
        if (!bootMsg) bootMsg = { msg: `Shared route loaded with ${ids.length} stop${ids.length === 1 ? '' : 's'} — make it yours!`, type: '' };
      } else {
        bootMsg = { msg: 'That share link did not contain any valid places.', type: 'err' };
      }
    }

    writeActive();
    refreshPlanner(true);
    state.lastTotal = null;
    setSaveBadge('saved');

    // Clean handled query params, keep the hash and any other params
    const hadBook = params.get('book') === '1';
    if (params.has('stops') || params.has('book') || params.has('trip')) {
      params.delete('stops');
      params.delete('book');
      params.delete('trip');
      const qs = params.toString();
      history.replaceState(null, '', url.pathname + (qs ? '?' + qs : '') + url.hash);
    }

    if (bootMsg) setTimeout(() => toast(bootMsg.msg, bootMsg.type), 650);
    if (importInfo.count > 0) setTimeout(() => toast(`Welcome back! ${importInfo.count} guest trip${importInfo.count === 1 ? '' : 's'} moved to your account.`), 950);
    if (hadBook) {
      setTimeout(() => {
        scrollToPlan();
        toast('Almost there — check your details and hit “Save & request trip”.', 'info', 4200);
      }, 500);
    }
  }

  /* ==========================================================================
     3D highlights wheel
     ========================================================================== */
  function initWheel() {
    const ringWrap = document.getElementById('ringWrap');
    const ring = document.getElementById('ring');
    if (!ringWrap || !ring) return;
    const slides = $$('.slide', ring);
    const n = slides.length;
    if (!n) return;
    slides.forEach((s, i) => s.style.setProperty('--i', String(i)));
    const dotsWrap = document.getElementById('ringDots');
    if (dotsWrap) {
      dotsWrap.innerHTML = '';
      slides.forEach((s, i) => {
        const h = s.querySelector('h3');
        const b = document.createElement('button');
        b.className = 'dot-btn';
        b.type = 'button';
        b.setAttribute('role', 'tab');
        b.setAttribute('aria-label', 'Show highlight ' + (i + 1) + (h ? ': ' + h.textContent : ''));
        b.addEventListener('click', () => go(i, true));
        dotsWrap.appendChild(b);
      });
    }
    const dots = dotsWrap ? $$('.dot-btn', dotsWrap) : [];
    let justDragged = false;

    function layout() {
      const stage = ringWrap.parentElement;
      const w = stage ? stage.getBoundingClientRect().width : 900;
      const cw = Math.round(clamp(w * 0.33, 196, 276));
      const ch = Math.round(cw * 1.3);
      const r = Math.round((cw / 2) / Math.tan(Math.PI / n) * 1.16);
      ringWrap.style.setProperty('--cw', cw + 'px');
      ringWrap.style.setProperty('--ch', ch + 'px');
      ringWrap.style.setProperty('--step', (360 / n) + 'deg');
      ringWrap.style.setProperty('--r', r + 'px');
    }
    function update() {
      const i = state.wheel.index;
      ringWrap.style.setProperty('--turn', String(i));
      slides.forEach((s, k) => {
        const front = k === i;
        s.classList.toggle('front', front);
        s.setAttribute('aria-current', front ? 'true' : 'false');
        s.tabIndex = front ? 0 : -1;
      });
      dots.forEach((d, k) => {
        d.classList.toggle('on', k === i);
        d.setAttribute('aria-selected', k === i ? 'true' : 'false');
      });
    }
    function go(i, user) {
      state.wheel.index = ((i % n) + n) % n;
      update();
      if (user) restart();
    }
    function restart() {
      clearTimeout(state.wheel.timer);
      if (REDUCED || n < 2) return;
      const tick = () => {
        state.wheel.timer = setTimeout(() => {
          if (!state.wheel.hover && !document.hidden && !(els.dlg && els.dlg.open)) go(state.wheel.index + 1, false);
          tick();
        }, 5200);
      };
      tick();
    }

    const prev = document.getElementById('prev');
    const next = document.getElementById('next');
    if (prev) prev.addEventListener('click', () => go(state.wheel.index - 1, true));
    if (next) next.addEventListener('click', () => go(state.wheel.index + 1, true));

    slides.forEach((s, i) => s.addEventListener('click', () => {
      if (justDragged) return;
      if (i === state.wheel.index) openDestModal(Number(s.dataset.view));
      else go(i, true);
    }));

    let drag = null;
    ringWrap.addEventListener('pointerdown', e => {
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      drag = { id: e.pointerId, x: e.clientX };
      state.wheel.hover = true;
      try { ringWrap.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
    });
    ringWrap.addEventListener('pointermove', e => {
      if (!drag || e.pointerId !== drag.id) return;
      const dx = e.clientX - drag.x;
      if (Math.abs(dx) > 8) ringWrap.style.cursor = 'grabbing';
    });
    const endDrag = e => {
      if (!drag || e.pointerId !== drag.id) return;
      const dx = e.clientX - drag.x;
      drag = null;
      state.wheel.hover = false;
      ringWrap.style.cursor = '';
      if (Math.abs(dx) > 42) {
        justDragged = true;
        setTimeout(() => { justDragged = false; }, 60);
        go(state.wheel.index + (dx < 0 ? 1 : -1), true);
      }
    };
    ringWrap.addEventListener('pointerup', endDrag);
    ringWrap.addEventListener('pointercancel', () => { drag = null; state.wheel.hover = false; ringWrap.style.cursor = ''; });

    ringWrap.addEventListener('mouseenter', () => { state.wheel.hover = true; });
    ringWrap.addEventListener('mouseleave', () => { state.wheel.hover = false; });
    ringWrap.addEventListener('focusin', () => { state.wheel.hover = true; });
    ringWrap.addEventListener('focusout', () => { state.wheel.hover = false; });
    ringWrap.addEventListener('keydown', e => {
      if (e.key === 'ArrowLeft') { e.preventDefault(); go(state.wheel.index - 1, true); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); go(state.wheel.index + 1, true); }
    });

    layout();
    update();
    restart();
    if (window.ResizeObserver) new ResizeObserver(layout).observe(ringWrap.parentElement);
    else window.addEventListener('resize', layout);
  }

  /* ==========================================================================
     Ticker, reveal on scroll, animated counters, preloader
     ========================================================================== */
  function initTicker() {
    if (!els.tickerTrack) return;
    const items = state.dests.map(d => `<span><em>${d.icon}</em> ${esc(d.name)} <i>•</i> ${esc(d.type)}</span>`).join('');
    els.tickerTrack.innerHTML = items + items;
  }

  function initReveal() {
    const items = $$('.rv');
    if (!('IntersectionObserver' in window) || REDUCED) {
      items.forEach(el => el.classList.add('in'));
      return;
    }
    const io = new IntersectionObserver(entries => {
      entries.forEach(en => {
        if (en.isIntersecting) {
          en.target.classList.add('in');
          io.unobserve(en.target);
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -36px 0px' });
    items.forEach(el => io.observe(el));
  }

  function initCounters() {
    const nodes = $$('.stat b[data-count]');
    if (!nodes.length) return;
    const run = el => {
      const target = parseFloat(el.dataset.count) || 0;
      const decimals = parseInt(el.dataset.decimals || '0', 10) || 0;
      const render = v => { el.textContent = decimals > 0 ? v.toFixed(decimals) : Math.round(v).toLocaleString('en-US'); };
      if (REDUCED) { render(target); return; }
      const dur = 1450;
      const t0 = performance.now();
      const step = now => {
        const k = clamp((now - t0) / dur, 0, 1);
        const e = 1 - Math.pow(1 - k, 3);
        render(target * e);
        if (k < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    };
    if (!('IntersectionObserver' in window)) { nodes.forEach(run); return; }
    const io = new IntersectionObserver(entries => {
      entries.forEach(en => {
        if (en.isIntersecting) { run(en.target); io.unobserve(en.target); }
      });
    }, { threshold: 0.4 });
    nodes.forEach(el => io.observe(el));
  }

  function hidePreloader() {
    const pre = els.preloader;
    if (!pre) return;
    const t0 = performance.now();
    let finished = false;
    const done = () => {
      if (finished) return;
      finished = true;
      pre.classList.add('done');
      setTimeout(() => { pre.hidden = true; }, 700);
    };
    if (REDUCED) { done(); return; }
    const schedule = () => setTimeout(done, Math.max(0, 420 - (performance.now() - t0)));
    if (document.readyState === 'complete') schedule();
    else window.addEventListener('load', schedule, { once: true });
    setTimeout(done, 3200);
  }

  /* ==========================================================================
     Places bindings (search, sort, type chips, favourites filter, 3D tilt)
     ========================================================================== */
  function bindPlaces() {
    if (els.q) els.q.addEventListener('input', () => { state.filter.q = els.q.value; renderCards(); });
    if (els.sort) els.sort.addEventListener('change', () => { state.filter.sort = els.sort.value; renderCards(); });
    if (els.favOnly) els.favOnly.addEventListener('change', () => { state.filter.favOnly = els.favOnly.checked; renderCards(); });
    if (els.chips) els.chips.addEventListener('click', e => {
      const b = e.target.closest('[data-type]');
      if (!b) return;
      state.filter.type = b.dataset.type;
      renderChips();
      renderCards();
    });

    if (els.grid && !REDUCED) {
      let currentCard = null;
      els.grid.addEventListener('pointermove', e => {
        if (e.pointerType && e.pointerType !== 'mouse') return;
        const card = e.target.closest('.card');
        if (!card) return;
        if (currentCard && currentCard !== card) currentCard.style.transform = '';
        currentCard = card;
        const r = card.getBoundingClientRect();
        const px = clamp((e.clientX - r.left) / r.width, 0, 1);
        const py = clamp((e.clientY - r.top) / r.height, 0, 1);
        card.style.setProperty('--mx', (px * 100).toFixed(1) + '%');
        card.style.setProperty('--my', (py * 100).toFixed(1) + '%');
        card.style.transform = `perspective(900px) rotateX(${((0.5 - py) * 9).toFixed(2)}deg) rotateY(${((px - 0.5) * 11).toFixed(2)}deg) translateY(-4px)`;
      });
      els.grid.addEventListener('pointerout', e => {
        if (!currentCard) return;
        if (e.relatedTarget && currentCard.contains(e.relatedTarget)) return;
        currentCard.style.transform = '';
        currentCard = null;
      });
    }
  }

  /* ==========================================================================
     Global bindings
     ========================================================================== */
  function cacheEls() {
    const ids = ['preloader', 'scrollProgress', 'nav', 'navLinks', 'menuBtn', 'tripsBtn', 'tripCount', 'userChip',
      'grid', 'gridEmpty', 'q', 'sort', 'chips', 'favOnly', 'favToggleWrap',
      'tripTitle', 'tripSelect', 'newTripBtn', 'shareTripBtn', 'stops', 'routeFacts', 'browseBtn', 'itinPreview', 'itinList', 'saveState',
      'flipCard', 'estTotal', 'estPer', 'estStops', 'estNights', 'estKm', 'estDays',
      'brkStayMeta', 'brkStay', 'brkAct', 'brkTrans', 'brkKmMeta', 'brkAddons', 'brkFee', 'brkTotal',
      'bookForm', 'travellers', 'style', 'date', 'addonList', 'guestNote',
      'bname', 'bemail', 'bphone', 'bnotes', 'bookSubmit', 'bookSubmitLabel',
      'newsForm', 'newsEmail', 'newsMsg', 'dlg', 'dlgClose', 'dbody', 'toast',
      'heroRoute', 'heroMeta', 'heroTotal', 'tickerTrack'];
    els = {};
    ids.forEach(id => { els[id] = document.getElementById(id); });
  }

  function bindGlobalUI() {
    const onScroll = () => {
      const top = window.scrollY || document.documentElement.scrollTop || 0;
      const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      if (els.scrollProgress) els.scrollProgress.style.transform = `scaleX(${clamp(top / max, 0, 1).toFixed(4)})`;
      if (els.nav) els.nav.classList.toggle('scrolled', top > 30);
    };
    let ticking = false;
    window.addEventListener('scroll', () => {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(() => { ticking = false; onScroll(); });
    }, { passive: true });
    onScroll();

    // mobile nav
    const closeNav = () => {
      if (!els.nav || !els.nav.classList.contains('open')) return;
      els.nav.classList.remove('open');
      if (els.menuBtn) {
        els.menuBtn.setAttribute('aria-expanded', 'false');
        els.menuBtn.setAttribute('aria-label', 'Open menu');
      }
    };
    if (els.menuBtn) els.menuBtn.addEventListener('click', e => {
      e.stopPropagation();
      const open = els.nav.classList.toggle('open');
      els.menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      els.menuBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    });
    if (els.navLinks) els.navLinks.addEventListener('click', e => { if (e.target.closest('a')) closeNav(); });

    // user menu
    if (els.userChip) {
      const btn = $('.user-btn', els.userChip);
      if (btn) btn.addEventListener('click', e => {
        e.stopPropagation();
        const open = els.userChip.classList.toggle('open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }
    document.addEventListener('click', e => {
      if (els.userChip && els.userChip.classList.contains('open') && !e.target.closest('#userChip')) {
        els.userChip.classList.remove('open');
        const b = $('.user-btn', els.userChip);
        if (b) b.setAttribute('aria-expanded', 'false');
      }
      if (els.nav && els.nav.classList.contains('open') && !e.target.closest('#nav')) closeNav();
    });
    document.addEventListener('keydown', e => {
      if (e.key !== 'Escape') return;
      closeNav();
      if (els.userChip) {
        els.userChip.classList.remove('open');
        const b = $('.user-btn', els.userChip);
        if (b) b.setAttribute('aria-expanded', 'false');
      }
    });

    // clicks: trips buttons, favourites, add, details, cards, modal close
    document.addEventListener('click', e => {
      const t = e.target;
      const tripsBtn = t.closest('[data-open-trips]');
      if (tripsBtn) { e.preventDefault(); closeNav(); openTripsModal(); return; }
      const closeBtn = t.closest('[data-close-dlg]');
      if (closeBtn) { closeDlg(); return; }
      const favBtn = t.closest('[data-fav]');
      if (favBtn) { e.preventDefault(); toggleFav(favBtn.dataset.fav, favBtn); return; }
      const addBtn = t.closest('[data-add]');
      if (addBtn) { e.preventDefault(); addStop(addBtn.dataset.add); return; }
      const detBtn = t.closest('[data-details]');
      if (detBtn) { e.preventDefault(); openDestModal(detBtn.dataset.details); return; }
      const card = t.closest('#grid .card');
      if (card) { openDestModal(card.dataset.id); return; }
    });
    document.addEventListener('keydown', e => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target && e.target.matches && e.target.matches('#grid .card')) {
        e.preventDefault();
        openDestModal(e.target.dataset.id);
      }
    });

    // main dialog
    if (els.dlg) {
      els.dlg.addEventListener('click', e => { if (e.target === els.dlg) closeDlg(); });
      els.dlg.addEventListener('close', () => {
        document.body.classList.remove('lock');
        delete els.dlg.dataset.mode;
        state.modalToken++;
      });
      if (els.dlgClose) els.dlgClose.addEventListener('click', closeDlg);
    }
    if (els.dbody) els.dbody.addEventListener('click', onDbodyClick);

    // newsletter
    if (els.newsForm) els.newsForm.addEventListener('submit', async e => {
      e.preventDefault();
      const email = (els.newsEmail.value || '').trim();
      els.newsMsg.className = 'news-msg';
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) {
        els.newsMsg.textContent = 'Enter a valid email address.';
        els.newsMsg.classList.add('bad');
        return;
      }
      const btn = els.newsForm.querySelector('button');
      if (btn) btn.disabled = true;
      try {
        const res = await api('newsletter.php', { method: 'POST', body: { email } });
        els.newsMsg.textContent = res.message || 'Subscribed!';
        els.newsEmail.value = '';
      } catch (err) {
        els.newsMsg.textContent = err.message || 'Could not subscribe right now.';
        els.newsMsg.classList.add('bad');
      } finally {
        if (btn) btn.disabled = false;
      }
    });

    // save any pending work when the tab is hidden
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) return;
      if (state.user) {
        if (state.rev !== state.save.savedRev && !state.save.saving) {
          const t = current();
          if (t && (t.id !== null || t.stops.length > 0)) {
            clearTimeout(state.save.timer);
            doSave();
          }
        }
      } else {
        saveGuestStore();
      }
    });
  }

  /* ==========================================================================
     Init
     ========================================================================== */
  function init() {
    cacheEls();
    buildAddons();
    bindGlobalUI();
    bindPlaces();
    bindPlanner();
    restoreContact();
    initTicker();
    initCounters();
    initReveal();
    initWheel();
    renderChips();
    renderCards();
    syncFavButtons();
    hidePreloader();
    setSaveBadge('saved');

    window.__onIslandSelect = function (id) { addStop(id, { openIfPresent: true }); };
    window.addEventListener('islandready', () => {
      const t = current();
      if (t && window.Island3D && typeof window.Island3D.setRoute === 'function') window.Island3D.setRoute(t.stops);
    });

    initTripsFlow().catch(err => {
      console.error('[IslandLoop] init failed', err);
      toast('Something went wrong while loading your trip. Try refreshing the page.', 'err', 5000);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
