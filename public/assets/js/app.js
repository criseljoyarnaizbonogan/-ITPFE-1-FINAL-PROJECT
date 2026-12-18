
/* IsdaDiretso — shared client code: API client, UI helpers, header badges, profile modal. */
(function () {
  'use strict';

  const CFG = window.ISDA || { base: '', user: null, page: {} };
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  // ------------------------------------------------------------------ URLs & formatting
  const url = (path = '/') => CFG.base + (path.startsWith('/') ? path : '/' + path);
  const asset = (path) => {
    if (!path) return CFG.assets + '/assets/img/placeholder.svg';
    if (/^https?:/.test(path)) return path;
    return CFG.assets + '/' + path.replace(/^\//, '');
  };

  const peso = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });

  const qty = (n) => {
    const v = Number(n);
    return Number.isInteger(v) ? String(v) : v.toFixed(2).replace(/0$/, '');
  };

  const parseDate = (s) => {
    if (!s) return null;
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
      const [y, m, d] = s.split('-').map(Number);
      return new Date(y, m - 1, d);
    }
    return new Date(String(s).replace(' ', 'T'));
  };

  // Uses Intl.DateTimeFormat for Philippine date formatting.
  const fmtDate = (s, opts = { month: 'short', day: 'numeric', year: 'numeric' }) => {
    const d = parseDate(s);
    return d && !Number.isNaN(d.getTime())
      ? new Intl.DateTimeFormat('en-PH', opts).format(d)
      : '—';
  };

  const fmtDay = (s) => fmtDate(s, {
    weekday: 'short',
    month: 'short',
    day: 'numeric'
  });

  const fmtDateTime = (s) => {
    const d = parseDate(s);
    return d && !Number.isNaN(d.getTime())
      ? new Intl.DateTimeFormat('en-PH', {
          month: 'short',
          day: 'numeric',
          hour: 'numeric',
          minute: '2-digit'
        }).format(d)
      : '—';
  };

  const fmtTime = (t) => {
    if (!t) return '';
    const [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'PM' : 'AM';
    return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${ap}`;
  };

  const slot = (a, b) => (a ? `${fmtTime(a)} – ${fmtTime(b)}` : '');

  const ago = (s) => {
    const d = parseDate(s);
    if (!d) return '';
    const sec = Math.round((Date.now() - d.getTime()) / 1000);
    if (sec < 60) return 'just now';
    if (sec < 3600) return Math.floor(sec / 60) + ' min ago';
    if (sec < 86400) return Math.floor(sec / 3600) + ' h ago';
    if (sec < 604800) return Math.floor(sec / 86400) + ' d ago';
    return fmtDate(s);
  };

  const todayISO = (offset = 0) => {
    const d = new Date();
    d.setDate(d.getDate() + offset);
    return d.toLocaleDateString('en-CA');
  };

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[c]));

  const icon = (name, cls = '') =>
    `<svg class="i ${cls}" aria-hidden="true"><use href="#i-${name}"/></svg>`;

  const initials = (name = '') => {
    const p = name.trim().split(/\s+/);
    return ((p[0] || '')[0] + ((p.length > 1 ? p[p.length - 1] : '')[0] || '')).toUpperCase();
  };

  const STATUS = {
    pending: ['Pending', 'sun'],
    seller_confirmed: ['Confirmed', 'blue'],
    seller_rejected: ['Rejected', 'red'],
    preparing: ['Preparing', 'teal'],
    ready_for_pickup: ['Ready for Pickup', 'teal'],
    out_for_delivery: ['Out for Delivery', 'blue'],
    completed: ['Completed', 'green'],
    cancelled: ['Cancelled', 'gray'],
    unassigned: ['Unassigned', 'coral'],
    assigned: ['Assigned', 'blue'],
    picked_up: ['Picked up', 'teal'],
    delivered: ['Delivered', 'green'],
    failed: ['Failed attempt', 'red'],
    paid: ['Paid', 'green'],
    refunded: ['Refunded', 'gray'],
    active: ['Active', 'green'],
    archived: ['Archived', 'gray'],
    pending_review: ['Pending review', 'sun'],
    open: ['Open', 'coral'],
    in_progress: ['In progress', 'blue'],
    resolved: ['Resolved', 'green'],
    closed: ['Closed', 'gray'],
    blocked: ['Blocked', 'red'],
    verified: ['Verified', 'green'],
    rejected: ['Rejected', 'red'],
  };

  const statusLabel = (s) =>
    (STATUS[s] || [String(s || '').replace(/_/g, ' ')])[0];

  const badge = (s, label) => {
    const [l, c] = STATUS[s] || [s, 'gray'];
    return `<span class="badge ${c}">${esc(label || l)}</span>`;
  };

  const PAYMENT = {
    cash_on_delivery: 'Cash on delivery',
    cash_pickup: 'Cash on pickup',
    simulated_gateway: 'Online payment (test)',
    online_gateway: 'Online payment'
  };

  // ------------------------------------------------------------------ API client
  class ApiError extends Error {
    constructor(message, status, errors) {
      super(message);
      this.status = status;
      this.errors = errors || {};
    }
  }

  async function api(path, { method = 'GET', body, query, form } = {}) {
    let u = url('/api/v1' + path);

    if (query) {
      const q = new URLSearchParams();
      Object.entries(query).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') q.append(k, v);
      });
      const s = q.toString();
      if (s) u += '?' + s;
    }

    const headers = {
      Accept: 'application/json',
      'X-Requested-With': 'fetch'
    };

    const opts = {
      method,
      headers,
      credentials: 'same-origin'
    };

    if (method !== 'GET') headers['X-CSRF-Token'] = csrf();

    if (form instanceof FormData) {
      if (method !== 'POST') {
        form.append('_method', method);
        opts.method = 'POST';
      }
      opts.body = form;
    } else if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }

    let res;

    try {
      res = await fetch(u, opts);
    } catch (e) {
      throw new ApiError('Network error. Check your connection and try again.', 0);
    }

    const ct = res.headers.get('content-type') || '';

    if (!ct.includes('application/json')) {
      if (res.ok) return res;
      throw new ApiError('Server error (' + res.status + ')', res.status);
    }

    const json = await res.json();

    if (!res.ok || json.success === false) {
      if (res.status === 401 && CFG.user) {
        location.href = url('/login') + '?next=' + encodeURIComponent(location.pathname);
      }
      throw new ApiError(json.message || 'Request failed', res.status, json.errors);
    }

    return json;
  }

  const request = api;

  async function get(path, query) {
    return (await request(path, { query })).data;
  }

  async function send(method, path, body) {
    return request(path, { method, body });
  }

  // ------------------------------------------------------------------ UI helpers
  function toast(message, type = 'info', ms = 4200) {
    const box = document.getElementById('toasts');
    const el = document.createElement('div');
    el.className = 'toast ' + type;
    el.innerHTML = icon(
      type === 'success' ? 'check-circle' :
      type === 'error' ? 'alert' : 'info'
    ) + `<div>${esc(message)}</div>`;

    box.appendChild(el);

    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity .3s';
      setTimeout(() => el.remove(), 300);
    }, ms);
  }

  function modal({ title, body, foot = '', wide = false, onOpen }) {
    const root = document.getElementById('modal-root');

    root.innerHTML = `<div class="modal ${wide ? 'wide' : ''}" role="dialog" aria-modal="true" aria-label="${esc(title)}">
        <div class="modal-head"><h3>${esc(title)}</h3><button class="icon-btn" type="button" data-close aria-label="Close">${icon('x')}</button></div>
        <div class="modal-body">${body}</div>${foot ? `<div class="modal-foot">${foot}</div>` : ''}</div>`;

    root.classList.add('open');
    root.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    const el = root.querySelector('.modal');

    const close = () => {
      root.classList.remove('open');
      root.innerHTML = '';
      root.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
      document.removeEventListener('keydown', onKey);
    };

    const onKey = (e) => {
      if (e.key === 'Escape') close();
    };

    document.addEventListener('keydown', onKey);

    root.onclick = (e) => {
      if (e.target === root || e.target.closest('[data-close]')) close();
    };

    setTimeout(() => el.querySelector('input:not([type=hidden]),select,textarea')?.focus(), 50);
    onOpen?.(el, close);

    return { el, close };
  }

  function confirmDialog({
    title = 'Are you sure?',
    message = '',
    confirm = 'Confirm',
    danger = false,
    input = null
  }) {
    return new Promise((resolve) => {
      let done = false;

      const { el, close } = modal({
        title,
        body: `<p>${esc(message)}</p>${input ? `<div class="field"><label>${esc(input.label)}${input.required ? ' <span class="req">*</span>' : ''}</label><textarea class="textarea" name="confirm-input" placeholder="${esc(input.placeholder || '')}"></textarea><span class="field-error hidden"></span></div>` : ''}`,
        foot: `<button class="btn btn-ghost" data-close>Cancel</button><button class="btn ${danger ? 'btn-danger' : ''}" data-ok>${esc(confirm)}</button>`,
      });

      el.querySelector('[data-ok]').onclick = () => {
        const v = el.querySelector('[name=confirm-input]')?.value.trim() ?? true;

        if (input?.required && !v) {
          const er = el.querySelector('.field-error');
          er.textContent = 'This field is required';
          er.classList.remove('hidden');
          return;
        }

        done = true;
        close();
        resolve(v);
      };

      const obs = new MutationObserver(() => {
        if (!document.getElementById('modal-root').classList.contains('open')) {
          obs.disconnect();
          if (!done) resolve(false);
        }
      });

      obs.observe(document.getElementById('modal-root'), { attributes: true });
    });
  }

  /** Show server validation errors next to fields (name="field") and a summary alert. */
  function showErrors(form, err) {
    clearErrors(form);
    const errors = err.errors || {};
    let firstField = null;

    Object.entries(errors).forEach(([name, msg]) => {
      const input = form.querySelector(`[name="${name}"]`);
      const field = input?.closest('.field');

      if (field) {
        field.classList.add('has-error');
        const span = document.createElement('span');
        span.className = 'field-error';
        span.textContent = msg;
        field.appendChild(span);
        firstField = firstField || input;
      }
    });

    const alert = form.querySelector('.form-alert[data-form-alert]');

    const unplaced = Object.entries(errors)
      .filter(([n]) => !form.querySelector(`[name="${n}"]`))
      .map(([, m]) => m);

    const text = unplaced.length ? unplaced.join(' ') : err.message;

    if (alert) {
      alert.className = 'form-alert error';
      alert.setAttribute('data-form-alert', '');
      alert.textContent = text;
      alert.classList.remove('hidden');
    } else {
      toast(text, 'error');
    }

    firstField?.focus();
  }

  function clearErrors(form) {
    form.querySelectorAll('.has-error').forEach((f) => f.classList.remove('has-error'));
    form.querySelectorAll('.field-error').forEach((e) => e.remove());

    const alert = form.querySelector('[data-form-alert]');
    if (alert) alert.classList.add('hidden');
  }

  /** Lightweight client-side validation (server validation is authoritative). */
  function validate(form) {
    clearErrors(form);
    const errors = {};

    form.querySelectorAll('input, select, textarea').forEach((el) => {
      if (!el.name || el.disabled || el.type === 'hidden') return;

      if (!el.checkValidity()) {
        let msg = el.validationMessage;

        if (el.validity.valueMissing) {
          msg = (el.closest('.field')?.querySelector('label')?.textContent.replace('*', '').trim() || 'This field') + ' is required';
        }

        errors[el.name] = msg;
      }
    });

    if (Object.keys(errors).length) {
      showErrors(form, {
        message: 'Please check the highlighted fields.',
        errors
      });
      return false;
    }

    return true;
  }

  function formData(form) {
    const data = {};

    new FormData(form).forEach((v, k) => {
      if (k === '_csrf') return;

      if (data[k] !== undefined) {
        data[k] = [].concat(data[k], v);
      } else {
        data[k] = v;
      }
    });

    form.querySelectorAll('input[type=checkbox][name]').forEach((c) => {
      if (!c.value || c.value === 'on') data[c.name] = c.checked;
    });

    return data;
  }

  async function withLoading(btn, fn) {
    if (!btn) return fn();

    btn.disabled = true;
    btn.classList.add('loading');

    try {
      return await fn();
    } finally {
      btn.disabled = false;
      btn.classList.remove('loading');
    }
  }

  const debounce = (fn, ms = 300) => {
    let t;
    return (...a) => {
      clearTimeout(t);
      t = setTimeout(() => fn(...a), ms);
    };
  };

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const html = (el, markup) => {
    if (typeof el === 'string') el = qs(el);
    if (el) el.innerHTML = markup;
    return el;
  };

  const emptyState = (title, text = '', action = '') =>
    `<div class="empty"><img src="${asset('assets/img/empty.svg')}" alt=""><h3>${esc(title)}</h3>${text ? `<p>${esc(text)}</p>` : ''}${action}</div>`;

  const loadingRows = (n = 3, h = 64) =>
    Array.from({ length: n }, () => `<div class="skeleton" style="height:${h}px;margin:12px 0"></div>`).join('');

  // ------------------------------------------------------------------ maps (Leaflet + OpenStreetMap)
  function makeMap(el, { lat, lng, zoom = 14, draggable = false, onMove } = {}) {
    if (!window.L || !el) {
      if (el) el.innerHTML = '<div class="empty small">Map unavailable offline.</div>';
      return null;
    }

    const map = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], zoom);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const marker = L.marker([lat, lng], { draggable }).addTo(map);

    if (draggable) {
      marker.on('dragend', () => {
        const p = marker.getLatLng();
        onMove?.(p.lat, p.lng);
      });

      map.on('click', (e) => {
        marker.setLatLng(e.latlng);
        onMove?.(e.latlng.lat, e.latlng.lng);
      });
    }

    setTimeout(() => map.invalidateSize(), 200);
    return { map, marker };
  }

  // ------------------------------------------------------------------ header: dropdowns, nav, badges, logout, profile
  document.addEventListener('click', (e) => {
    const dd = e.target.closest('[data-dropdown]');

    qsa('.dropdown.open').forEach((d) => {
      if (!dd || d.id !== dd.dataset.dropdown) d.classList.remove('open');
    });

    if (dd) qs('#' + dd.dataset.dropdown)?.classList.toggle('open');

    const act = e.target.closest('[data-action]');
    if (!act) return;

    const a = act.dataset.action;

    if (a === 'toggle-nav') qs('#main-nav').classList.toggle('open');
    if (a === 'logout') logout();
    if (a === 'open-profile') openProfile();
  });

  async function logout() {
    try {
      await send('POST', '/auth/logout');
    } catch (e) {
      /* ignore */
    }

    location.href = url('/');
  }

  async function refreshBadges() {
    if (!CFG.user) return;

    try {
      const me = await get('/auth/me');
      const n = qs('[data-notif-count]');

      if (n) {
        n.textContent = me.unread_notifications > 9 ? '9+' : me.unread_notifications;
        n.classList.toggle('hidden', !me.unread_notifications);
      }

      if (CFG.user.role === 'customer') await refreshCart();
    } catch (e) {
      /* not fatal */
    }
  }

  async function refreshCart(cart) {
    const el = qs('[data-cart-count]');
    if (!el) return;

    if (!cart) {
      try {
        cart = await get('/cart');
      } catch (e) {
        return;
      }
    }

    el.textContent = cart.item_count;
    el.classList.toggle('hidden', !cart.item_count);
  }

  async function openProfile() {
    const me = await get('/auth/me');
    const seller = me.role === 'seller';
    const rider = me.role === 'delivery';

    const { el, close } = modal({
      title: 'My profile',
      body: `<form id="profile-form" novalidate>
        <div class="form-alert hidden" data-form-alert></div>
        <div class="form-grid">
          <div class="field span-2"><label>Full name <span class="req">*</span></label><input class="input" name="full_name" required value="${esc(me.full_name)}"></div>
          <div class="field"><label>Email</label><input class="input" value="${esc(me.email)}" disabled></div>
          <div class="field"><label>Mobile number <span class="req">*</span></label><input class="input" name="phone" required value="${esc(me.phone || '')}"></div>
          <div class="field span-2"><label>Address</label><textarea class="textarea" name="address" rows="2">${esc(me.address || '')}</textarea></div>
          ${seller ? `<div class="field span-2"><label>Business / group name</label><input class="input" name="business_name" value="${esc(me.seller_profile?.business_name || '')}"></div>
            <div class="field span-2"><label>About your catch</label><textarea class="textarea" name="bio">${esc(me.seller_profile?.bio || '')}</textarea>
            <span class="hint">Verification: ${badge(me.seller_profile?.verification_status || 'pending')}</span></div>` : ''}
          ${rider ? `<div class="field span-2"><label>Availability</label><select class="select" name="availability_status">
            ${['available', 'busy', 'offline'].map((s) => `<option value="${s}" ${me.delivery_profile?.availability_status === s ? 'selected' : ''}>${s[0].toUpperCase() + s.slice(1)}</option>`).join('')}</select></div>` : ''}
        </div>
        <details style="margin-top:6px"><summary class="label" style="cursor:pointer">Change password</summary>
          <div class="form-grid" style="margin-top:12px">
            <div class="field"><label>Current password</label><input class="input" type="password" name="current_password" autocomplete="current-password"></div>
            <div class="field"><label>New password</label><input class="input" type="password" name="new_password" minlength="8" autocomplete="new-password"></div>
          </div></details>
      </form>`,
      foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-save>Save changes</button>',
    });

    el.querySelector('[data-save]').onclick = (ev) => {
      const form = el.querySelector('#profile-form');
      if (!validate(form)) return;

      const data = formData(form);

      if (!data.new_password) {
        delete data.new_password;
        delete data.current_password;
      }

      withLoading(ev.currentTarget, async () => {
        try {
          await send('PATCH', '/auth/me', data);
          toast('Profile updated', 'success');
          close();
        } catch (err) {
          showErrors(form, err);
        }
      });
    };
  }

  // Qty steppers
  document.addEventListener('click', (e) => {
    const b = e.target.closest('.qty [data-step]');
    if (!b) return;

    const input = b.parentElement.querySelector('input');
    const step = Number(input.step) || 1;
    const min = Number(input.min) || step;
    const max = input.max ? Number(input.max) : Infinity;

    let v = (Number(input.value) || 0) + Number(b.dataset.step) * step;
    v = Math.min(max, Math.max(min, Math.round(v * 100) / 100));

    input.value = v;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  const ISDA = {
    cfg: CFG, url, asset, peso, qty, fmtDate, fmtDay, fmtDateTime, fmtTime,
    slot, ago, todayISO, parseDate, esc, icon, initials,
    badge, statusLabel, STATUS, PAYMENT, api: request, get, send, ApiError,
    toast, modal, confirmDialog, showErrors, clearErrors, validate,
    formData, withLoading, debounce, qs, qsa, html, emptyState,
    loadingRows, makeMap, refreshBadges, refreshCart,
  };

  window.App = ISDA;

  document.addEventListener('DOMContentLoaded', refreshBadges);
})();

/* ---------------------------------------------------------------- shared product card + quick add */
(function () {
  const A = window.App;
  const { esc, icon, peso, qty, asset, url, fmtDay } = A;

  A.productCard = function (p) {
    const available = p.availability_status === 'available';
    const role = A.cfg.user?.role;
    const canBuy = !A.cfg.user || role === 'customer';
    const ff = p.fulfillment_options === 'both'
      ? 'Delivery or pickup'
      : p.fulfillment_options === 'delivery'
        ? 'Delivery only'
        : 'Pickup only';

    return `<article class="product-card">
      <a class="thumb" href="${url('/products/' + p.id)}">
        <img src="${asset(p.image_path)}" alt="${esc(p.name)}" loading="lazy">
        ${available ? (p.next_remaining <= Math.max(2, (p.min_order_qty || 1) * 3) ? '<span class="badge coral">Almost gone</span>' : '<span class="badge green">Available</span>') : '<span class="badge gray">Sold out</span>'}
      </a>
      <div class="body">
        <span class="cat">${esc(p.category_name)}</span>
        <h3><a href="${url('/products/' + p.id)}">${esc(p.name)}</a></h3>
        <span class="seller">${icon('shield')} ${esc(p.seller_business || p.seller_name)}</span>
        <div class="meta">
          <span>${icon('calendar')}${available ? fmtDay(p.next_date) : 'No upcoming date'}</span>
          <span>${available ? `${qty(p.next_remaining)} ${esc(p.unit)} left` : esc(ff)}</span>
        </div>
        <div class="foot">
          <span class="price">${peso(p.price)} <small>/ ${esc(p.unit)}</small></span>
          ${canBuy ? `<button class="btn btn-sm ${available ? '' : 'btn-outline'}" data-quick-add="${p.id}" data-availability="${p.next_availability_id || ''}" data-qty="${p.min_order_qty || 1}" ${available ? '' : 'disabled'}>${icon('cart')} Add to cart</button>`
                   : `<a class="btn btn-sm btn-outline" href="${url('/products/' + p.id)}">View</a>`}
        </div>
      </div>
    </article>`;
  };

  A.renderWeather = async function (target) {
    try {
      const w = await A.get('/integrations/weather');

      A.html(target, `<div class="weather-card">${A.icon('cloud')}<div style="flex:1">${w.available
        ? `<div><span class="t">${w.temp_c}°C</span> · ${A.esc(w.summary)} · wind ${w.wind_kph} km/h <span class="muted small">(${A.esc(w.area)})</span></div>${w.advisory ? `<div class="advisory">${A.icon('alert')} ${A.esc(w.advisory)}</div>` : ''}`
        : `<strong>Weather advisory</strong><div class="small muted">${A.esc(w.message)}</div>`}
        <div class="small muted" style="margin-top:4px">${A.esc(w.note)}</div></div></div>`);
    } catch (e) {
      A.html(target, '');
    }
  };

  A.addToCart = async function (productId, availabilityId, quantity, btn) {
    if (!A.cfg.user) {
      location.href = url('/login') + '?next=' + encodeURIComponent(location.pathname + location.search);
      return;
    }

    return A.withLoading(btn, async () => {
      try {
        const res = await A.send('POST', '/cart/items', {
          product_id: Number(productId),
          availability_id: Number(availabilityId),
          quantity: Number(quantity)
        });

        A.refreshCart(res.data);
        A.toast(res.message + ' · ' + res.data.item_count + ' item(s) in cart', 'success');
        return res.data;
      } catch (e) {
        A.toast(e.message, 'error');
      }
    });
  };

  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-quick-add]');
    if (!b) return;

    e.preventDefault();
    A.addToCart(b.dataset.quickAdd, b.dataset.availability, b.dataset.qty, b);
  });
})();
