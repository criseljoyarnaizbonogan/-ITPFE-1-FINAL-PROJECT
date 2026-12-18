/* Screen 7 — Seller dashboard */
(function () {
  const A = App;
  const { qs, qsa, get, send, html, esc, icon, peso, qty, asset, url, fmtDay, fmtDateTime, slot, badge, statusLabel, toast, modal, confirmDialog, withLoading, showErrors, validate, emptyState } = A;
  let categories = [];
  let orderFilter = 'pending';
  let productFilter = 'any';

  // ---------------- tabs
  function tab(name) {
    qsa('.side-nav [data-tab]').forEach((b) => b.classList.toggle('active', b.dataset.tab === name));
    qsa('[data-panel]').forEach((p) => p.classList.toggle('hidden', p.dataset.panel !== name));
    history.replaceState(null, '', '#' + name);
    if (name === 'orders') loadOrders();
    if (name === 'products') loadProducts();
    if (name === 'overview') loadOverview();
  }
  qsa('.side-nav [data-tab]').forEach((b) => b.addEventListener('click', () => tab(b.dataset.tab)));
  document.addEventListener('click', (e) => { const g = e.target.closest('[data-goto]'); if (g) tab(g.dataset.goto); if (e.target.closest('[data-new-product]')) productForm(); });

  // ---------------- overview
  async function loadOverview() {
    const s = await get('/seller/summary');
    qs('#biz-name').textContent = s.profile?.business_name || A.cfg.user.full_name;
    qs('#biz-status').innerHTML = s.profile ? badge(s.profile.verification_status) : 'Seller';
    const pc = qs('#pending-count'); pc.textContent = s.pending_orders; pc.classList.toggle('hidden', !s.pending_orders);
    if (s.profile?.verification_status !== 'verified') {
      const b = qs('#verify-banner'); b.classList.remove('hidden');
      b.innerHTML = `${icon('info')} Your seller account is <strong>${esc(statusLabel(s.profile?.verification_status || 'pending'))}</strong>. You can prepare listings now; they go live in the catalog once an administrator verifies you.`;
    }
    html('#seller-stats', [
      ['clipboard', 'sun', s.pending_orders, 'Pending pre-orders'],
      ['box', 'blue', s.active_orders, 'Orders in progress'],
      ['money', 'green', peso(s.sales.week), 'Sales this week'],
      ['fish', 'teal', `${s.products.active || 0}<small class="muted" style="font-size:.8rem"> / ${s.products.total || 0}</small>`, 'Active listings'],
    ].map(([i, c, v, l]) => `<div class="stat"><div class="ic ${c}">${icon(i)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`).join(''));

    // 14-day chart
    const days = Array.from({ length: 14 }, (_, i) => A.todayISO(i - 13));
    const map = Object.fromEntries(s.daily_sales.map((d) => [d.d, Number(d.total)]));
    const max = Math.max(1, ...days.map((d) => map[d] || 0));
    html('#sales-chart', days.map((d) => `<div class="bar"><i style="height:${Math.round(((map[d] || 0) / max) * 100)}%" data-v="${peso(map[d] || 0)}"></i><span>${A.parseDate(d).getDate()}</span></div>`).join(''));
    const tmax = Math.max(1, ...s.top_products.map((t) => Number(t.total)));
    html('#top-products', s.top_products.length ? s.top_products.map((t) => `<div class="row"><span>${esc(t.name)}</span><strong>${peso(t.total)}</strong><div class="track"><i style="width:${(Number(t.total) / tmax) * 100}%"></i></div></div>`).join('') : '<p class="muted">No sales yet.</p>');
    html('#low-stock', s.low_stock.length ? s.low_stock.map((l) => `<div class="summary-row"><span>${esc(l.name)} <span class="muted small">· ${fmtDay(l.available_date)}</span></span><span class="badge coral">${qty(l.remaining)} ${esc(l.unit)} left</span></div>`).join('') : '<p class="muted">All listings have healthy supply.</p>');

    const pending = await get('/orders', { status: 'pending,seller_confirmed,preparing', limit: 5 });
    html('#action-orders', pending.length ? pending.map((o) => `<a class="order-list-item" href="${url('/orders/' + o.id)}"><div><strong>${esc(o.order_number)}</strong> ${badge(o.status)}<div class="small muted">${esc(o.items_summary)}</div></div><div class="small" style="text-align:right">${fmtDay(o.preferred_date)}<br>${o.fulfillment_type}</div></a>`).join('') : `<div class="card-body muted">No orders waiting. 🎣</div>`);
  }

  // ---------------- orders
  const NEXT_LABEL = { seller_confirmed: 'Confirm', seller_rejected: 'Reject', preparing: 'Prepare', ready_for_pickup: 'Ready', completed: 'Picked up', cancelled: 'Cancel' };
  async function loadOrders() {
    html('#seller-orders', `<tr><td colspan="7">${A.loadingRows(2, 40)}</td></tr>`);
    const orders = await get('/orders', { status: orderFilter, limit: 100 });
    html('#seller-orders', orders.length ? orders.map((o) => `<tr>
        <td data-label="Order"><a href="${url('/orders/' + o.id)}"><strong>${esc(o.order_number)}</strong></a><div class="small muted">${fmtDateTime(o.created_at)}</div></td>
        <td data-label="Customer">${esc(o.customer_name)}<div class="small muted">${esc(o.customer_phone || '')}</div></td>
        <td data-label="Items" style="max-width:240px">${esc(o.items_summary)}${o.special_instructions ? `<div class="small muted">“${esc(o.special_instructions)}”</div>` : ''}</td>
        <td data-label="Schedule">${icon(o.fulfillment_type === 'delivery' ? 'truck' : 'store')} ${fmtDay(o.preferred_date)}<div class="small muted">${slot(o.preferred_time_start, o.preferred_time_end)}</div></td>
        <td data-label="Total" class="num"><strong>${peso(o.total_amount)}</strong><div class="small">${badge(o.payment_status)}</div></td>
        <td data-label="Status">${badge(o.status)}${o.delivery_status ? `<div class="small muted" style="margin-top:4px">Rider: ${esc(o.rider_name || 'unassigned')}</div>` : ''}</td>
        <td data-label="Actions"><div class="actions">${o.allowed_next.map((s) => `<button class="btn btn-sm ${['seller_rejected', 'cancelled'].includes(s) ? 'btn-danger btn-outline' : ''}" data-order="${o.id}" data-to="${s}">${NEXT_LABEL[s] || statusLabel(s)}</button>`).join('') || '<span class="muted small">—</span>'}</div></td>
      </tr>`).join('') : `<tr><td colspan="7">${emptyState('No orders in this list')}</td></tr>`);
  }
  qs('#seller-order-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-status]'); if (!c) return; orderFilter = c.dataset.status; qsa('#seller-order-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); loadOrders(); });
  qs('#seller-orders').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-to]'); if (!b) return;
    const to = b.dataset.to;
    let note;
    if (['seller_rejected', 'cancelled'].includes(to)) {
      note = await confirmDialog({ title: to === 'seller_rejected' ? 'Reject this pre-order?' : 'Cancel this order?', message: 'The customer will be notified and the reserved quantity returned to your supply.', confirm: 'Yes, continue', danger: true, input: { label: 'Reason for the customer', required: true, placeholder: 'e.g. Catch was smaller than expected due to weather' } });
      if (note === false) return;
    }
    withLoading(b, async () => {
      try { await send('PATCH', `/orders/${b.dataset.order}/status`, { status: to, note }); toast('Order updated: ' + statusLabel(to), 'success'); loadOrders(); loadOverview(); }
      catch (err) { toast(err.message, 'error'); }
    });
  });

  // ---------------- products
  async function loadProducts() {
    html('#seller-products', `<tr><td colspan="6">${A.loadingRows(2, 40)}</td></tr>`);
    const items = await get('/products', { mine: 1, status: productFilter, sort: 'newest', limit: 100 });
    html('#seller-products', items.length ? items.map((p) => `<tr>
        <td data-label="Seafood"><div class="prod-cell"><img src="${asset(p.image_path)}" alt=""><div><strong>${esc(p.name)}</strong><div class="small muted">${esc(p.category_name)} · ${p.fulfillment_options === 'both' ? 'delivery & pickup' : p.fulfillment_options + ' only'}</div></div></div></td>
        <td data-label="Price" class="num">${peso(p.price)}<span class="muted small"> /${esc(p.unit)}</span></td>
        <td data-label="Next date">${p.next_date ? fmtDay(p.next_date) + (p.next_deadline ? `<div class="small muted">Order by ${fmtDateTime(p.next_deadline)}</div>` : '') : '<span class="muted">None</span>'}</td>
        <td data-label="Supply left" class="num">${qty(p.total_remaining)} ${esc(p.unit)}</td>
        <td data-label="Status">${badge(p.status)}</td>
        <td data-label="Actions"><div class="actions">
          <button class="btn btn-sm btn-teal" data-avail="${p.id}">${icon('calendar')} Supply</button>
          <button class="btn btn-sm btn-outline" data-edit="${p.id}">${icon('edit')} Edit</button>
          ${p.status === 'archived' ? `<button class="btn btn-sm btn-ghost" data-restore="${p.id}">Restore</button>` : `<button class="btn btn-sm btn-ghost" data-archive="${p.id}" title="Archive">${icon('archive')}</button>`}
        </div></td></tr>`).join('') : `<tr><td colspan="6">${emptyState('No listings yet', 'Add your first seafood listing to start receiving pre-orders.', '<button class="btn" data-new-product>Add listing</button>')}</td></tr>`);
  }
  qs('#product-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-pstatus]'); if (!c) return; productFilter = c.dataset.pstatus; qsa('#product-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); loadProducts(); });
  qs('#seller-products').addEventListener('click', async (e) => {
    const t = e.target.closest('button'); if (!t) return;
    if (t.dataset.edit) productForm(await get('/products/' + t.dataset.edit));
    if (t.dataset.avail) availabilityManager(Number(t.dataset.avail));
    if (t.dataset.archive && await confirmDialog({ title: 'Archive listing?', message: 'It will be hidden from the catalog. Existing orders are not affected.', confirm: 'Archive' })) {
      try { await send('DELETE', '/products/' + t.dataset.archive); toast('Listing archived', 'success'); loadProducts(); } catch (err) { toast(err.message, 'error'); }
    }
    if (t.dataset.restore) { try { const r = await send('PATCH', '/products/' + t.dataset.restore, { status: 'active' }); toast(r.data.status === 'active' ? 'Listing restored' : 'Sent for admin review', 'success'); loadProducts(); } catch (err) { toast(err.message, 'error'); } }
  });

  function productForm(p = null) {
    const isNew = !p;
    const { el, close } = modal({
      title: isNew ? 'Add seafood listing' : 'Edit ' + p.name, wide: true,
      body: `<form id="product-form" novalidate enctype="multipart/form-data">
        <div class="form-alert hidden" data-form-alert></div>
        <div class="form-grid">
          <div class="field span-2"><label>Seafood name <span class="req">*</span></label><input class="input" name="name" required minlength="2" maxlength="150" value="${esc(p?.name || '')}" placeholder="e.g. Bangus (Milkfish)"></div>
          <div class="field"><label>Category <span class="req">*</span></label><select class="select" name="category_id" required><option value="">Choose…</option>${categories.map((c) => `<option value="${c.id}" ${p?.category_id === c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></div>
          <div class="field"><label>Delivery / pickup</label><select class="select" name="fulfillment_options">${[['both', 'Delivery and pickup'], ['delivery', 'Delivery only'], ['pickup', 'Pickup only']].map(([v, l]) => `<option value="${v}" ${p?.fulfillment_options === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
          <div class="field"><label>Price (₱) <span class="req">*</span></label><input class="input" type="number" name="price" required min="0" step="0.01" value="${p?.price ?? ''}"></div>
          <div class="field"><label>Unit <span class="req">*</span></label><select class="select" name="unit" required>${['kg', 'piece', 'pack', 'bundle', 'tray', 'dozen'].map((u) => `<option ${p?.unit === u ? 'selected' : ''}>${u}</option>`).join('')}</select></div>
          <div class="field"><label>Minimum order</label><input class="input" type="number" name="min_order_qty" min="0.1" step="0.1" value="${p?.min_order_qty ?? 1}"></div>
          <div class="field"><label>Maximum order per customer</label><input class="input" type="number" name="max_order_qty" min="0.1" step="0.1" value="${p?.max_order_qty ?? ''}" placeholder="No limit"></div>
          <div class="field span-2"><label>Description</label><textarea class="textarea" name="description" maxlength="2000" placeholder="Size, pieces per kilo, how it's caught, cleaning options…">${esc(p?.description || '')}</textarea></div>
          <div class="field span-2"><label>Product image</label><input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp"><span class="hint">JPG, PNG or WebP up to 3 MB.${p?.image_path ? ' Leave empty to keep the current image.' : ''}</span></div>
          ${isNew ? `<div class="span-2" style="padding:14px;border-radius:12px;background:var(--ocean-50);margin-bottom:12px"><strong class="small">First availability (optional)</strong>
            <div class="form-grid" style="margin-top:10px">
              <div class="field"><label>Catch / availability date</label><input class="input" type="date" name="available_date" min="${A.todayISO()}"></div>
              <div class="field"><label>Quantity available</label><input class="input" type="number" name="quantity_available" min="0.1" step="0.1"></div>
              <div class="field span-2"><label>Pre-order deadline</label><input class="input" type="datetime-local" name="preorder_deadline"></div>
            </div></div>` : ''}
        </div></form>`,
      foot: `<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-save>${isNew ? 'Save listing' : 'Save changes'}</button>`,
    });
    el.querySelector('[data-save]').addEventListener('click', (ev) => {
      const form = el.querySelector('#product-form');
      if (!validate(form)) return;
      const fd = new FormData(form);
      if (!form.image.files.length) fd.delete('image');
      for (const [k, v] of [...fd.entries()]) if (v === '' && k !== 'max_order_qty') fd.delete(k);
      withLoading(ev.currentTarget, async () => {
        try {
          const res = await A.api(isNew ? '/products' : '/products/' + p.id, { method: isNew ? 'POST' : 'PATCH', form: fd });
          toast(res.message, 'success'); close(); loadProducts(); loadOverview();
        } catch (err) { showErrors(form, err); }
      });
    });
  }

  async function availabilityManager(productId) {
    const p = await get('/products/' + productId);
    const rows = () => p.availability.map((a) => `<tr>
        <td data-label="Date"><strong>${fmtDay(a.available_date)}</strong>${a.available_date < A.todayISO() ? ' <span class="badge gray">past</span>' : ''}</td>
        <td data-label="Available" class="num"><input class="input" style="width:90px;min-height:34px" type="number" min="${a.quantity_reserved}" step="0.1" value="${a.quantity_available}" data-qa="${a.id}"></td>
        <td data-label="Reserved" class="num">${qty(a.quantity_reserved)}</td>
        <td data-label="Deadline"><input class="input" style="min-height:34px" type="datetime-local" value="${a.preorder_deadline ? a.preorder_deadline.replace(' ', 'T').slice(0, 16) : ''}" data-dl="${a.id}"></td>
        <td data-label="" class="num"><div class="actions"><button class="btn btn-sm" data-save-a="${a.id}">Save</button><button class="btn btn-sm btn-ghost" data-del-a="${a.id}" title="Remove">${icon('trash')}</button></div></td></tr>`).join('');
    const { el } = modal({
      title: 'Supply & pre-order deadlines: ' + p.name, wide: true,
      body: `<p class="muted small">Set how much you expect to have for each catch date. Customers can pre-order until the deadline. Reserved quantities are already ordered.</p>
        <div class="table-wrap"><table class="table stack"><thead><tr><th>Date</th><th class="num">Available (${esc(p.unit)})</th><th class="num">Reserved</th><th>Pre-order deadline</th><th></th></tr></thead><tbody id="avail-rows">${rows() || '<tr><td colspan="5" class="muted">No dates yet.</td></tr>'}</tbody></table></div>
        <form id="avail-form" class="form-grid" style="margin-top:16px;padding:14px;background:var(--ocean-50);border-radius:12px" novalidate>
          <div class="form-alert hidden span-2" data-form-alert></div>
          <div class="field"><label>New catch date <span class="req">*</span></label><input class="input" type="date" name="available_date" required min="${A.todayISO()}"></div>
          <div class="field"><label>Quantity (${esc(p.unit)}) <span class="req">*</span></label><input class="input" type="number" name="quantity_available" required min="0.1" step="0.1"></div>
          <div class="field"><label>Pre-order deadline</label><input class="input" type="datetime-local" name="preorder_deadline"></div>
          <div class="field" style="justify-content:flex-end"><button class="btn btn-teal" type="submit">${icon('plus')} Add date</button></div>
        </form>`,
    });
    const refresh = async () => { Object.assign(p, await get('/products/' + productId)); el.querySelector('#avail-rows').innerHTML = rows(); loadProducts(); };
    el.querySelector('#avail-form').addEventListener('submit', (e) => {
      e.preventDefault(); const form = e.currentTarget; if (!validate(form)) return;
      const data = A.formData(form); if (!data.preorder_deadline) delete data.preorder_deadline;
      withLoading(form.querySelector('[type=submit]'), async () => { try { await send('POST', `/products/${productId}/availability`, data); toast('Date added', 'success'); form.reset(); refresh(); } catch (err) { showErrors(form, err); } });
    });
    el.addEventListener('click', async (e) => {
      const s = e.target.closest('[data-save-a]'); const d = e.target.closest('[data-del-a]');
      if (s) {
        const id = s.dataset.saveA;
        const body = { quantity_available: Number(el.querySelector(`[data-qa="${id}"]`).value), preorder_deadline: el.querySelector(`[data-dl="${id}"]`).value || null };
        withLoading(s, async () => { try { await send('PATCH', '/availability/' + id, body); toast('Supply updated', 'success'); refresh(); } catch (err) { toast(err.message, 'error'); } });
      }
      if (d) { try { const r = await send('DELETE', '/availability/' + d.dataset.delA); toast(r.message, 'success'); refresh(); } catch (err) { toast(err.message, 'error'); } }
    });
  }

  get('/categories').then((c) => (categories = c));
  const start = ['orders', 'products'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'overview';
  tab(start);
  if (start !== 'overview') loadOverview().catch(() => {});
})();
