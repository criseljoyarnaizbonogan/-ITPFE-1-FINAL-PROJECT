/* Screen 9 — Administrator dashboard */
(function () {
  const A = App;
  const { qs, qsa, get, send, html, esc, icon, peso, qty, asset, url, fmtDate, fmtDay, fmtDateTime, slot, badge, statusLabel, toast, modal, confirmDialog, withLoading, showErrors, validate, formData, emptyState, debounce } = A;
  const loaded = {};
  const state = { orderStatus: '', orderSearch: '', productStatus: 'pending_review' };
  let riders = [];

  function tab(name) {
    qsa('.side-nav [data-tab]').forEach((b) => b.classList.toggle('active', b.dataset.tab === name));
    qsa('[data-panel]').forEach((p) => p.classList.toggle('hidden', p.dataset.panel !== name));
    history.replaceState(null, '', '#' + name);
    ({ overview: loadOverview, orders: loadOrders, users: loadUsers, products: loadProducts, reports: runReport, support: loadSupport, audit: loadAudit })[name]?.();
  }
  qsa('.side-nav [data-tab]').forEach((b) => b.addEventListener('click', () => tab(b.dataset.tab)));
  const setCount = (k, n) => { const el = qs(`[data-count="${k}"]`); if (el) { el.textContent = n; el.classList.toggle('hidden', !n); } };
  const emptyRow = (cols, t) => `<tr><td colspan="${cols}">${emptyState(t)}</td></tr>`;

  // ------------------------------------------------------------------ overview
  async function loadOverview() {
    const [d, sales, pop] = await Promise.all([
      get('/admin/dashboard'),
      get('/admin/reports/sales', { from: A.todayISO(-13), to: A.todayISO() }),
      get('/admin/reports/popular-products', { from: A.todayISO(-29), to: A.todayISO() }),
    ]);
    setCount('unassigned', d.unassigned_deliveries); setCount('sellers', d.pending_sellers); setCount('products', d.pending_products); setCount('support', d.open_support);
    html('#admin-stats', [
      ['users', 'blue', d.total_users, 'Registered users'],
      ['store', 'teal', d.active_sellers, 'Active sellers'],
      ['clipboard', 'sun', d.pending_orders, 'Pending orders'],
      ['check-circle', 'green', d.completed_orders, 'Completed orders'],
      ['money', 'green', peso(d.sales.month), 'Sales, last 30 days'],
      ['box', 'blue', d.in_progress_orders, 'Orders in progress'],
      ['truck', 'coral', d.unassigned_deliveries, 'Deliveries to assign'],
      ['help', 'sun', d.open_support, 'Open support requests'],
    ].map(([i, c, v, l]) => `<div class="stat"><div class="ic ${c}">${icon(i)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`).join(''));

    const days = Array.from({ length: 14 }, (_, i) => A.todayISO(i - 13));
    const map = Object.fromEntries(sales.rows.map((r) => [r.date, Number(r.gross)]));
    const max = Math.max(1, ...Object.values(map));
    qs('#sales-total').textContent = peso(Object.values(map).reduce((a, b) => a + b, 0)) + ' total';
    html('#admin-sales-chart', days.map((x) => `<div class="bar"><i style="height:${Math.round(((map[x] || 0) / max) * 100)}%" data-v="${peso(map[x] || 0)}"></i><span>${A.parseDate(x).getDate()}</span></div>`).join(''));

    const statuses = Object.entries(d.orders_by_status);
    const smax = Math.max(1, ...statuses.map(([, n]) => n));
    html('#orders-by-status', statuses.length ? statuses.map(([s, n]) => `<div class="row"><span>${badge(s)}</span><strong>${n}</strong><div class="track"><i style="width:${(n / smax) * 100}%"></i></div></div>`).join('') : '<p class="muted">No orders yet.</p>');
    const pmax = Math.max(1, ...pop.rows.map((r) => Number(r.qty)));
    html('#popular', pop.rows.length ? pop.rows.slice(0, 5).map((r) => `<div class="row"><span>${esc(r.product)} <span class="muted small">· ${esc(r.seller)}</span></span><strong>${qty(r.qty)}</strong><div class="track"><i style="width:${(Number(r.qty) / pmax) * 100}%"></i></div></div>`).join('') : '<p class="muted">No orders yet.</p>');

    const items = [];
    if (d.unassigned_deliveries) items.push(['truck', `${d.unassigned_deliveries} deliver${d.unassigned_deliveries > 1 ? 'ies need' : 'y needs'} a rider`, 'orders']);
    if (d.pending_sellers) items.push(['store', `${d.pending_sellers} seller application(s) to verify`, 'users']);
    if (d.pending_products) items.push(['fish', `${d.pending_products} listing(s) waiting for review`, 'products']);
    if (d.open_support) items.push(['help', `${d.open_support} open support request(s)`, 'support']);
    html('#attention', items.length ? items.map(([i, t, g]) => `<div class="summary-row" style="align-items:center"><span>${icon(i)} ${esc(t)}</span><button class="btn btn-sm btn-outline" data-goto="${g}">Review</button></div>`).join('') : '<p class="muted">All caught up.</p>');
  }
  document.addEventListener('click', (e) => {
    const g = e.target.closest('[data-goto]');
    if (!g) return;
    if (g.dataset.goto === 'users') { qs('#u-role').value = 'seller'; }
    if (g.dataset.goto === 'orders') { state.orderStatus = 'ready_for_pickup,seller_confirmed,preparing,pending'; }
    tab(g.dataset.goto);
  });

  // ------------------------------------------------------------------ orders & delivery
  async function loadOrders() {
    html('#admin-orders', `<tr><td colspan="7">${A.loadingRows(3, 40)}</td></tr>`);
    const [orders, r] = await Promise.all([get('/orders', { status: state.orderStatus, search: state.orderSearch, limit: 150 }), get('/delivery-personnel')]);
    riders = r;
    html('#admin-orders', orders.length ? orders.map((o) => {
      const canAssign = o.fulfillment_type === 'delivery' && !['completed', 'cancelled', 'seller_rejected', 'out_for_delivery'].includes(o.status) && !['picked_up', 'out_for_delivery', 'delivered'].includes(o.delivery_status);
      return `<tr>
        <td data-label="Order"><a href="${url('/orders/' + o.id)}"><strong>${esc(o.order_number)}</strong></a><div class="small muted">${esc(o.items_summary || '')}</div></td>
        <td data-label="Customer">${esc(o.customer_name)}</td>
        <td data-label="Schedule">${icon(o.fulfillment_type === 'delivery' ? 'truck' : 'store')} ${fmtDay(o.preferred_date)}<div class="small muted">${slot(o.preferred_time_start, o.preferred_time_end)}</div></td>
        <td data-label="Total" class="num">${peso(o.total_amount)}<div>${badge(o.payment_status)}</div></td>
        <td data-label="Status">${badge(o.status)}</td>
        <td data-label="Delivery">${o.fulfillment_type === 'pickup' ? '<span class="muted small">Pickup</span>' : `${badge(o.delivery_status)}<div class="small muted">${esc(o.rider_name || '')}</div>`}</td>
        <td data-label="Actions"><div class="actions">
          ${canAssign ? `<button class="btn btn-sm ${o.delivery_status === 'unassigned' || o.delivery_status === 'failed' ? 'btn-accent' : 'btn-outline'}" data-assign="${o.id}" data-num="${esc(o.order_number)}" data-date="${o.preferred_date}">${icon('truck')} ${o.rider_name ? 'Re-assign' : 'Assign'}</button>` : ''}
          ${o.allowed_next.includes('cancelled') ? `<button class="btn btn-sm btn-ghost" data-cancel="${o.id}" title="Cancel">${icon('x')}</button>` : ''}
          <a class="btn btn-sm btn-ghost" href="${url('/orders/' + o.id)}" title="View">${icon('eye')}</a>
        </div></td></tr>`;
    }).join('') : emptyRow(7, 'No orders match'));
    html('#riders', riders.map((p) => `<tr><td data-label="Rider"><strong>${esc(p.full_name)}</strong><div class="small muted">${esc(p.phone || '')}</div></td><td data-label="Vehicle">${esc(p.vehicle_type || '—')}</td><td data-label="Area">${esc(p.service_area || '—')}</td><td data-label="Availability">${badge(p.availability_status === 'available' ? 'active' : p.availability_status === 'busy' ? 'pending' : 'archived', p.availability_status)}</td><td data-label="Active jobs" class="num">${p.active_jobs}</td></tr>`).join('') || emptyRow(5, 'No delivery personnel yet'));
  }
  qs('#ao-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-status]'); if (!c) return; state.orderStatus = c.dataset.status; qsa('#ao-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); loadOrders(); });
  qs('#ao-search').addEventListener('input', debounce((e) => { state.orderSearch = e.target.value.trim(); loadOrders(); }, 350));
  qs('#admin-orders').addEventListener('click', async (e) => {
    const a = e.target.closest('[data-assign]'); const c = e.target.closest('[data-cancel]');
    if (a) assignModal(a.dataset.assign, a.dataset.num, a.dataset.date);
    if (c) {
      const note = await confirmDialog({ title: 'Cancel order?', message: 'Reserved stock is released and the customer is notified.', confirm: 'Cancel order', danger: true, input: { label: 'Reason', required: true } });
      if (note === false) return;
      try { await send('PATCH', `/orders/${c.dataset.cancel}/status`, { status: 'cancelled', note }); toast('Order cancelled', 'success'); loadOrders(); } catch (err) { toast(err.message, 'error'); }
    }
  });
  function assignModal(orderId, num, date) {
    const { el, close } = modal({
      title: 'Assign rider: ' + num,
      body: `<form id="assign-form" novalidate><div class="form-alert hidden" data-form-alert></div>
        <div class="field"><label>Delivery personnel <span class="req">*</span></label><select class="select" name="personnel_id" required><option value="">Choose a rider…</option>
          ${riders.map((r) => `<option value="${r.id}">${esc(r.full_name)} · ${esc(r.availability_status)} · ${r.active_jobs} active</option>`).join('')}</select></div>
        <div class="form-grid"><div class="field"><label>Delivery date</label><input class="input" type="date" name="scheduled_date" value="${date}"></div>
          <div class="field"><label>Time window</label><div style="display:flex;gap:6px"><input class="input" type="time" name="scheduled_time_start"><input class="input" type="time" name="scheduled_time_end"></div><span class="hint">Leave blank to keep the customer's slot.</span></div></div>
      </form>`,
      foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-ok>Assign rider</button>',
    });
    el.querySelector('[data-ok]').addEventListener('click', (ev) => {
      const form = el.querySelector('#assign-form'); if (!validate(form)) return;
      const data = formData(form); Object.keys(data).forEach((k) => { if (!data[k]) delete data[k]; });
      withLoading(ev.currentTarget, async () => { try { await send('POST', `/orders/${orderId}/delivery`, data); toast('Rider assigned and notified', 'success'); close(); loadOrders(); } catch (err) { showErrors(form, err); } });
    });
  }

  // ------------------------------------------------------------------ users
  async function loadUsers() {
    html('#users', `<tr><td colspan="6">${A.loadingRows(3, 40)}</td></tr>`);
    const users = await get('/admin/users', { role: qs('#u-role').value, status: qs('#u-status').value, search: qs('#u-search').value.trim() });
    html('#users', users.length ? users.map((u) => `<tr>
        <td data-label="User"><div class="prod-cell"><span class="avatar">${esc(A.initials(u.full_name))}</span><div><strong>${esc(u.full_name)}</strong><div class="small muted">${esc(u.email)}</div>${u.business_name ? `<div class="small">${icon('store')} ${esc(u.business_name)}</div>` : ''}</div></div></td>
        <td data-label="Role"><span class="badge blue no-dot" style="text-transform:capitalize">${esc(u.role)}</span>${u.verification_status ? `<div style="margin-top:4px">${badge(u.verification_status)}</div>` : ''}</td>
        <td data-label="Contact" class="small">${esc(u.phone || '—')}</td>
        <td data-label="Status">${badge(u.account_status)}</td>
        <td data-label="Last login" class="small muted">${u.last_login_at ? fmtDateTime(u.last_login_at) : 'Never'}</td>
        <td data-label="Actions"><div class="actions">
          ${u.role === 'seller' && u.verification_status !== 'verified' ? `<button class="btn btn-sm btn-teal" data-verify="${u.id}">${icon('check')} Verify</button>` : ''}
          ${u.role === 'seller' && u.verification_status === 'pending' ? `<button class="btn btn-sm btn-ghost" data-reject="${u.id}">Reject</button>` : ''}
          ${u.account_status === 'blocked' ? `<button class="btn btn-sm btn-outline" data-activate="${u.id}">Activate</button>` : u.id !== A.cfg.user.id ? `<button class="btn btn-sm btn-danger btn-outline" data-block="${u.id}">Block</button>` : ''}
        </div></td></tr>`).join('') : emptyRow(6, 'No users found'));
  }
  ['#u-role', '#u-status'].forEach((s) => qs(s).addEventListener('change', loadUsers));
  qs('#u-search').addEventListener('input', debounce(loadUsers, 350));
  qs('#users').addEventListener('click', async (e) => {
    const b = e.target.closest('button'); if (!b) return;
    const patch = async (id, body, msg) => withLoading(b, async () => { try { await send('PATCH', '/admin/users/' + id, body); toast(msg, 'success'); loadUsers(); loadOverview(); } catch (err) { toast(err.message, 'error'); } });
    if (b.dataset.verify) patch(b.dataset.verify, { verification_status: 'verified' }, 'Seller verified; pending listings are now live');
    if (b.dataset.reject && await confirmDialog({ title: 'Reject seller application?', confirm: 'Reject', danger: true })) patch(b.dataset.reject, { verification_status: 'rejected' }, 'Seller application rejected');
    if (b.dataset.activate) patch(b.dataset.activate, { account_status: 'active' }, 'Account activated');
    if (b.dataset.block && await confirmDialog({ title: 'Block this account?', message: 'The user is signed out and can no longer log in. Order history is kept.', confirm: 'Block', danger: true })) patch(b.dataset.block, { account_status: 'blocked' }, 'Account blocked');
  });
  qs('#new-user').addEventListener('click', () => {
    const { el, close } = modal({
      title: 'Add user', wide: true,
      body: `<form id="user-form" novalidate><div class="form-alert hidden" data-form-alert></div><div class="form-grid">
        <div class="field"><label>Role <span class="req">*</span></label><select class="select" name="role" required><option value="delivery">Delivery personnel</option><option value="seller">Seller</option><option value="customer">Customer</option><option value="admin">Administrator</option></select></div>
        <div class="field"><label>Full name <span class="req">*</span></label><input class="input" name="full_name" required></div>
        <div class="field"><label>Email <span class="req">*</span></label><input class="input" type="email" name="email" required></div>
        <div class="field"><label>Phone <span class="req">*</span></label><input class="input" name="phone" required></div>
        <div class="field span-2"><label>Address</label><input class="input" name="address"></div>
        <div class="field" data-for="seller"><label>Business name</label><input class="input" name="business_name"></div>
        <div class="field" data-for="delivery"><label>Vehicle</label><input class="input" name="vehicle_type" placeholder="Motorcycle with cooler"></div>
        <div class="field" data-for="delivery"><label>Service area</label><input class="input" name="service_area"></div>
        <div class="field"><label>Temporary password <span class="req">*</span></label><input class="input" type="text" name="password" required minlength="8"><span class="hint">Share it with the user and ask them to change it.</span></div>
      </div></form>`,
      foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-ok>Create user</button>',
    });
    const roleSel = el.querySelector('[name=role]');
    const sync = () => el.querySelectorAll('[data-for]').forEach((f) => f.classList.toggle('hidden', f.dataset.for !== roleSel.value));
    roleSel.addEventListener('change', sync); sync();
    el.querySelector('[data-ok]').addEventListener('click', (ev) => {
      const form = el.querySelector('#user-form'); if (!validate(form)) return;
      const data = formData(form); Object.keys(data).forEach((k) => { if (!data[k]) delete data[k]; });
      withLoading(ev.currentTarget, async () => { try { await send('POST', '/admin/users', data); toast('User created', 'success'); close(); loadUsers(); } catch (err) { showErrors(form, err); } });
    });
  });

  // ------------------------------------------------------------------ products & categories
  async function loadProducts() {
    html('#admin-products', `<tr><td colspan="6">${A.loadingRows(3, 40)}</td></tr>`);
    const [items, cats] = await Promise.all([get('/products', { status: state.productStatus, sort: 'newest', limit: 100 }), get('/categories', { include_archived: 1 })]);
    html('#admin-products', items.length ? items.map((p) => `<tr>
        <td data-label="Seafood"><div class="prod-cell"><img src="${asset(p.image_path)}" alt=""><div><a href="${url('/products/' + p.id)}"><strong>${esc(p.name)}</strong></a><div class="small muted">${esc(p.category_name)}</div></div></div></td>
        <td data-label="Seller">${esc(p.seller_business || p.seller_name)}<div>${badge(p.seller_verification || 'pending')}</div></td>
        <td data-label="Price" class="num">${peso(p.price)} <span class="small muted">/${esc(p.unit)}</span></td>
        <td data-label="Supply left" class="num">${qty(p.total_remaining)} ${esc(p.unit)}</td>
        <td data-label="Status">${badge(p.status)}</td>
        <td data-label="Actions"><div class="actions">
          ${p.status !== 'active' ? `<button class="btn btn-sm btn-teal" data-pset="${p.id}" data-to="active">${icon('check')} ${p.status === 'pending_review' ? 'Approve' : 'Restore'}</button>` : ''}
          ${p.status !== 'archived' ? `<button class="btn btn-sm btn-ghost" data-pset="${p.id}" data-to="archived">${icon('archive')} Archive</button>` : ''}
        </div></td></tr>`).join('') : emptyRow(6, 'No products in this list'));
    html('#categories', cats.map((c) => `<tr><td data-label="Name"><strong>${esc(c.name)}</strong></td><td data-label="Description" class="small muted">${esc(c.description || '')}</td><td data-label="Active products" class="num">${c.product_count}</td><td data-label="Status">${badge(c.status)}</td>
        <td data-label="Actions"><div class="actions"><button class="btn btn-sm btn-outline" data-cedit="${c.id}" data-name="${esc(c.name)}" data-desc="${esc(c.description || '')}">${icon('edit')}</button>
        ${c.status === 'active' ? `<button class="btn btn-sm btn-ghost" data-cdel="${c.id}">${icon('trash')}</button>` : `<button class="btn btn-sm btn-ghost" data-crestore="${c.id}">Restore</button>`}</div></td></tr>`).join(''));
  }
  qs('#ap-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-pstatus]'); if (!c) return; state.productStatus = c.dataset.pstatus; qsa('#ap-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); loadProducts(); });
  qs('#admin-products').addEventListener('click', (e) => {
    const b = e.target.closest('[data-pset]'); if (!b) return;
    withLoading(b, async () => {
      try {
        if (b.dataset.to === 'archived') await send('DELETE', '/products/' + b.dataset.pset);
        else await send('PATCH', '/products/' + b.dataset.pset, { status: 'active' });
        toast(b.dataset.to === 'active' ? 'Listing is live' : 'Listing archived', 'success'); loadProducts();
      } catch (err) { toast(err.message, 'error'); }
    });
  });
  function categoryModal(id, name = '', desc = '') {
    const { el, close } = modal({
      title: id ? 'Edit category' : 'Add category',
      body: `<form id="cat-form" novalidate><div class="form-alert hidden" data-form-alert></div><div class="field"><label>Name <span class="req">*</span></label><input class="input" name="name" required maxlength="100" value="${esc(name)}"></div><div class="field"><label>Description</label><textarea class="textarea" name="description" maxlength="500">${esc(desc)}</textarea></div></form>`,
      foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-ok>Save</button>',
    });
    el.querySelector('[data-ok]').addEventListener('click', (ev) => {
      const form = el.querySelector('#cat-form'); if (!validate(form)) return;
      withLoading(ev.currentTarget, async () => { try { await send(id ? 'PATCH' : 'POST', '/categories' + (id ? '/' + id : ''), formData(form)); toast('Category saved', 'success'); close(); loadProducts(); } catch (err) { showErrors(form, err); } });
    });
  }
  qs('#new-category').addEventListener('click', () => categoryModal(null));
  qs('#categories').addEventListener('click', async (e) => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.cedit) categoryModal(b.dataset.cedit, b.dataset.name, b.dataset.desc);
    if (b.dataset.cdel && await confirmDialog({ title: 'Remove category?', message: 'Categories with products are archived instead of deleted.', confirm: 'Remove', danger: true })) {
      try { const r = await send('DELETE', '/categories/' + b.dataset.cdel); toast(r.message, 'success'); loadProducts(); } catch (err) { toast(err.message, 'error'); }
    }
    if (b.dataset.crestore) { try { await send('PATCH', '/categories/' + b.dataset.crestore, { status: 'active' }); toast('Category restored', 'success'); loadProducts(); } catch (err) { toast(err.message, 'error'); } }
  });

  // ------------------------------------------------------------------ reports
  const rform = qs('#report-form');
  rform.from.value = A.todayISO(-29); rform.to.value = A.todayISO();
  async function runReport() {
    const q = formData(rform);
    try {
      const r = await get('/admin/reports/' + q.type, { from: q.from, to: q.to });
      qs('#report-title').textContent = rform.type.selectedOptions[0].textContent;
      qs('#report-meta').textContent = q.type === 'inventory' ? 'Upcoming availability' : `${fmtDate(r.from)} – ${fmtDate(r.to)} · ${r.rows.length} row(s)`;
      const money = (col) => /\(PHP\)/.test(col);
      html('#report-table', `<thead><tr>${r.columns.map((c) => `<th class="${money(c) || /^(Quantity|Orders|Completed|Assigned|Delivered|Failed|In progress|Success|Available|Reserved|Remaining)/.test(c) ? 'num' : ''}">${esc(c)}</th>`).join('')}</tr></thead>
        <tbody>${r.rows.length ? r.rows.map((row) => `<tr>${Object.values(row).map((v, i) => { const col = r.columns[i]; const isMoney = money(col); const isNum = typeof v === 'number' || /^-?\d+(\.\d+)?$/.test(String(v ?? '')); return `<td data-label="${esc(col)}" class="${isMoney || isNum ? 'num' : ''}">${v === null ? '—' : isMoney ? peso(v) : /status|Status/.test(col) || ['completed', 'cancelled', 'seller_rejected', 'pending', 'paid', 'refunded', 'failed'].includes(v) ? badge(v) : esc(isNum && !Number.isInteger(Number(v)) ? qty(v) : v)}</td>`; }).join('')}</tr>`).join('') : `<tr><td colspan="${r.columns.length}">${emptyState('No data for this period')}</td></tr>`}</tbody>`);
    } catch (err) { toast(err.message, 'error'); }
  }
  rform.addEventListener('submit', (e) => { e.preventDefault(); runReport(); });
  rform.type.addEventListener('change', runReport);
  qs('#report-csv').addEventListener('click', () => { const q = formData(rform); location.href = url(`/api/v1/admin/reports/${q.type}?format=csv&from=${q.from}&to=${q.to}`); });

  // ------------------------------------------------------------------ support & announcements
  async function loadSupport() {
    const rows = await get('/support-requests');
    html('#support-requests', rows.length ? rows.map((s) => `<tr>
        <td data-label="Reference"><strong>${esc(s.reference_number)}</strong><div class="small muted">${fmtDateTime(s.created_at)}</div></td>
        <td data-label="From">${esc(s.full_name)}<div class="small muted" style="text-transform:capitalize">${esc(s.role)}${s.order_number ? ' · ' + esc(s.order_number) : ''}</div></td>
        <td data-label="Subject"><strong class="small">${esc(s.subject)}</strong><div class="small muted">${esc(s.message.slice(0, 120))}${s.message.length > 120 ? '…' : ''}</div></td>
        <td data-label="Status">${badge(s.status)}</td>
        <td data-label="Action"><div class="actions"><button class="btn btn-sm btn-outline" data-support="${s.id}" data-ref="${esc(s.reference_number)}" data-status="${s.status}">Update</button></div></td></tr>`).join('') : emptyRow(5, 'No support requests'));
  }
  qs('#support-requests').addEventListener('click', (e) => {
    const b = e.target.closest('[data-support]'); if (!b) return;
    const { el, close } = modal({
      title: 'Update ' + b.dataset.ref,
      body: `<form id="sr-form"><div class="field"><label>Status</label><select class="select" name="status">${['open', 'in_progress', 'resolved', 'closed'].map((s) => `<option value="${s}" ${s === b.dataset.status ? 'selected' : ''}>${statusLabel(s)}</option>`).join('')}</select></div><div class="field"><label>Reply to the user (sent as a notification)</label><textarea class="textarea" name="reply" maxlength="2000"></textarea></div></form>`,
      foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-ok>Save</button>',
    });
    el.querySelector('[data-ok]').addEventListener('click', (ev) => withLoading(ev.currentTarget, async () => {
      const data = formData(el.querySelector('#sr-form')); if (!data.reply) delete data.reply;
      try { await send('PATCH', '/support-requests/' + b.dataset.support, data); toast('Support request updated', 'success'); close(); loadSupport(); } catch (err) { toast(err.message, 'error'); }
    }));
  });
  qs('#announce-form').addEventListener('submit', (e) => {
    e.preventDefault(); const form = e.currentTarget; if (!validate(form)) return;
    withLoading(form.querySelector('[type=submit]'), async () => { try { const r = await send('POST', '/notifications', formData(form)); toast(r.message, 'success'); form.reset(); } catch (err) { showErrors(form, err); } });
  });

  // ------------------------------------------------------------------ audit
  async function loadAudit() {
    const rows = await get('/admin/audit-logs');
    html('#audit', rows.map((a) => `<tr><td data-label="When" class="small">${fmtDateTime(a.created_at)}</td><td data-label="Who">${esc(a.full_name || 'System')}</td><td data-label="Action"><code>${esc(a.action)}</code></td><td data-label="Entity" class="small">${esc(a.entity_type)}${a.entity_id ? ' #' + a.entity_id : ''}</td><td data-label="Details" class="small muted" style="max-width:280px;word-break:break-word">${esc(a.metadata || '')}</td><td data-label="IP" class="small muted">${esc(a.ip_address || '')}</td></tr>`).join('') || emptyRow(6, 'No activity yet'));
  }

  A.renderWeather('#admin-weather');
  const start = location.hash.slice(1);
  tab(['orders', 'users', 'products', 'reports', 'support', 'audit'].includes(start) ? start : 'overview');
  if (start && start !== 'overview') loadOverview().catch(() => {});
})();
