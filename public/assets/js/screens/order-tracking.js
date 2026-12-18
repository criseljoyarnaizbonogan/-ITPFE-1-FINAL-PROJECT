/* Screen 6 — Order tracking: list, status timeline, payment, cancel, support */
(function () {
  const { qs, qsa, get, send, html, esc, icon, peso, qty, asset, url, fmtDate, fmtDay, fmtDateTime, slot, badge, statusLabel, toast, confirmDialog, withLoading, emptyState, PAYMENT } = App;
  const role = App.cfg.user.role;
  const orderId = App.cfg.page.orderId;

  // ---------------------------------------------------------- list
  async function loadList(status = '') {
    const params = new URLSearchParams(location.search);
    if (params.get('placed')) { toast(`${params.get('placed')} pre-orders placed. One per seller.`, 'success'); history.replaceState(null, '', location.pathname); }
    html('#order-list', App.loadingRows(3, 64));
    try {
      const orders = await get('/orders', { status, limit: 100 });
      html('#order-list', orders.length ? orders.map((o) => `<a class="order-list-item" href="${url('/orders/' + o.id)}">
          <div>
            <strong>${esc(o.order_number)}</strong> ${badge(o.status)} ${o.payment_status ? badge(o.payment_status, 'Payment: ' + statusLabel(o.payment_status)) : ''}
            <div class="small muted" style="margin-top:4px">${esc(o.items_summary || '')}</div>
            <div class="small muted">${icon(o.fulfillment_type === 'delivery' ? 'truck' : 'store')} ${o.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'} · ${fmtDay(o.preferred_date)} ${slot(o.preferred_time_start, o.preferred_time_end)}${role !== 'customer' ? ' · ' + esc(o.customer_name) : ''}</div>
          </div>
          <div style="text-align:right"><div class="price" style="font-size:1.05rem">${peso(o.total_amount)}</div><div class="small muted">${fmtDate(o.created_at)}</div></div>
        </a>`).join('') : emptyState('No orders here yet', role === 'customer' ? 'When you place a pre-order it will show up here.' : '', role === 'customer' ? `<a class="btn" href="${url('/catalog')}">Browse seafood</a>` : ''));
    } catch (e) { html('#order-list', emptyState('Could not load orders', e.message)); }
  }

  // ---------------------------------------------------------- detail
  const STEPS = {
    delivery: [['pending', 'Placed', 'clipboard'], ['seller_confirmed', 'Confirmed', 'check'], ['preparing', 'Preparing', 'box'], ['ready_for_pickup', 'Packed', 'archive'], ['out_for_delivery', 'On the way', 'truck'], ['completed', 'Delivered', 'home']],
    pickup: [['pending', 'Placed', 'clipboard'], ['seller_confirmed', 'Confirmed', 'check'], ['preparing', 'Preparing', 'box'], ['ready_for_pickup', 'Ready for pickup', 'store'], ['completed', 'Picked up', 'check-circle']],
  };

  function progress(o) {
    const steps = STEPS[o.fulfillment_type];
    if (['cancelled', 'seller_rejected'].includes(o.status)) {
      return `<div class="form-alert error" style="margin:0">${icon('x')} This order was <strong>${statusLabel(o.status).toLowerCase()}</strong>.${o.history.length ? ' ' + esc(o.history[o.history.length - 1].note || '') : ''}</div>`;
    }
    const idx = steps.findIndex((s) => s[0] === o.status);
    return `<div class="progress" style="--n:${steps.length}">${steps.map((s, i) => `<div class="p-step ${i < idx || o.status === 'completed' ? 'done' : i === idx ? 'current' : ''}"><span class="dot">${icon(i < idx || o.status === 'completed' ? 'check' : s[2])}</span>${s[1]}</div>`).join('')}</div>`;
  }

  function actions(o) {
    const btns = [];
    const pay = o.payment;
    if (role === 'customer') {
      if (pay && pay.method === 'simulated_gateway' && ['pending', 'failed'].includes(pay.status) && !['cancelled', 'seller_rejected'].includes(o.status)) btns.push(`<button class="btn btn-accent" data-act="pay">${icon('card')} Pay now (test)</button>`);
      if (o.status === 'pending') btns.push(`<button class="btn btn-danger btn-outline" data-act="cancel">${icon('x')} Cancel order</button>`);
    }
    (o.allowed_next || []).filter((s) => role !== 'customer').forEach((s) => {
      const danger = ['cancelled', 'seller_rejected'].includes(s);
      const label = { seller_confirmed: 'Confirm order', seller_rejected: 'Reject', preparing: 'Start preparing', ready_for_pickup: o.fulfillment_type === 'pickup' ? 'Mark ready for pickup' : 'Mark packed', completed: 'Mark picked up', cancelled: 'Cancel order', out_for_delivery: 'Out for delivery' }[s] || statusLabel(s);
      btns.push(`<button class="btn ${danger ? 'btn-danger btn-outline' : ''}" data-status="${s}">${esc(label)}</button>`);
    });
    btns.push(`<a class="btn btn-outline" href="${url('/support')}?order=${encodeURIComponent(o.order_number)}">${icon('help')} Get help</a>`);
    return btns.join('');
  }

  function render(o) {
    document.title = o.order_number + ' · IsdaDiretso';
    qs('#crumb').textContent = o.order_number;
    const d = o.delivery;
    const sellers = [...new Map(o.items.map((i) => [i.seller_id, i])).values()];
    html('#order-root', `
      <div class="order-hero">
        <div>
          <div class="muted small">Order number</div>
          <h2>${esc(o.order_number)}</h2>
          <div class="muted small">Placed ${fmtDateTime(o.created_at)} · ${o.fulfillment_type === 'delivery' ? 'Home delivery' : 'Pickup'}</div>
        </div>
        <div style="text-align:right"><span class="badge">${esc(o.status_label)}</span><div style="font-family:var(--font-display);font-size:1.6rem;font-weight:700;margin-top:6px">${peso(o.total_amount)}</div></div>
      </div>
      <div class="track-layout">
        <div class="grid">
          <div class="card card-pad">${progress(o)}</div>
          <div class="card">
            <div class="card-head"><h3>Ordered items</h3><span class="muted small">${o.items.length} item(s)</span></div>
            <div class="card-body" style="padding-top:4px">
              ${o.items.map((i) => `<div class="cart-item"><img src="${asset(i.image_path)}" alt=""><div><h4>${esc(i.product_name_snapshot)}</h4><div class="small muted">${qty(i.quantity)} ${esc(i.unit)} × ${peso(i.unit_price)} · ${esc(i.seller_name)}</div></div><div class="line-total"><strong>${peso(i.subtotal)}</strong></div></div>`).join('')}
              <div style="max-width:320px;margin-left:auto;margin-top:8px">
                <div class="summary-row"><span>Subtotal</span><span>${peso(o.subtotal)}</span></div>
                <div class="summary-row"><span>Delivery fee</span><span>${peso(o.delivery_fee)}</span></div>
                <div class="summary-row total"><span>Total</span><span>${peso(o.total_amount)}</span></div>
              </div>
            </div>
          </div>
          <div class="card">
            <div class="card-head"><h3>Status timeline</h3></div>
            <div class="card-body"><ul class="timeline">${o.history.map((h) => `<li><strong>${esc(statusLabel(h.new_status))}</strong><span>${fmtDateTime(h.created_at)}${h.changed_by_name ? ' · ' + esc(h.changed_by_name) + ' (' + esc(h.changed_by_role === 'delivery' ? 'rider' : h.changed_by_role) + ')' : ''}</span>${h.note ? `<div class="small" style="margin-top:2px">${esc(h.note)}</div>` : ''}</li>`).join('')}</ul></div>
          </div>
          ${d && d.latitude ? `<div class="card"><div class="card-head"><h3>Delivery location</h3></div><div class="card-body"><div class="map" id="order-map"></div></div></div>` : ''}
        </div>

        <aside class="grid">
          <div class="card card-pad"><div style="display:flex;flex-direction:column;gap:10px" id="order-actions">${actions(o)}</div></div>
          <div class="card">
            <div class="card-head"><h3>${o.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'} schedule</h3></div>
            <div class="card-body"><dl class="kv">
              <dt>Date</dt><dd>${fmtDay(o.preferred_date)}</dd>
              <dt>Time slot</dt><dd>${slot(o.preferred_time_start, o.preferred_time_end)}</dd>
              ${d ? `<dt>Address</dt><dd>${esc(d.address)}</dd><dt>Delivery</dt><dd>${badge(d.status)}</dd><dt>Rider</dt><dd>${d.rider_name ? esc(d.rider_name) + (d.rider_phone ? `<br><a href="tel:${esc(d.rider_phone)}">${esc(d.rider_phone)}</a>` : '') : '<span class="muted">Not yet assigned</span>'}</dd>${d.remarks ? `<dt>Remarks</dt><dd>${esc(d.remarks)}</dd>` : ''}`
                    : sellers.map((s) => `<dt>Pickup at</dt><dd>${esc(s.seller_name)}<br><span class="muted">${esc(s.seller_address || '')}</span>${s.seller_phone ? `<br><a href="tel:${esc(s.seller_phone)}">${esc(s.seller_phone)}</a>` : ''}</dd>`).join('')}
              ${o.special_instructions ? `<dt>Notes</dt><dd>${esc(o.special_instructions)}</dd>` : ''}
            </dl></div>
          </div>
          <div class="card">
            <div class="card-head"><h3>Payment</h3>${o.payment ? badge(o.payment.status) : ''}</div>
            <div class="card-body"><dl class="kv">
              <dt>Method</dt><dd>${esc(PAYMENT[o.payment?.method] || '—')}</dd>
              <dt>Amount</dt><dd>${peso(o.payment?.amount)}</dd>
              ${o.payment?.reference_number ? `<dt>Reference</dt><dd>${esc(o.payment.reference_number)}</dd>` : ''}
              ${o.payment?.paid_at ? `<dt>Paid</dt><dd>${fmtDateTime(o.payment.paid_at)}</dd>` : ''}
            </dl></div>
          </div>
          ${role !== 'customer' ? `<div class="card"><div class="card-head"><h3>Customer</h3></div><div class="card-body"><dl class="kv"><dt>Name</dt><dd>${esc(o.customer_name)}</dd><dt>Phone</dt><dd><a href="tel:${esc(o.customer_phone || '')}">${esc(o.customer_phone || '—')}</a></dd></dl></div></div>` : ''}
          <div class="card card-pad">
            <h4>Need help with this order?</h4>
            <div class="contact-list small" id="support-contact"></div>
          </div>
        </aside>
      </div>`);

    if (d && d.latitude) App.makeMap(qs('#order-map'), { lat: Number(d.latitude), lng: Number(d.longitude), zoom: 15 });
    get('/config').then((c) => html('#support-contact', `<div>${icon('phone')} ${esc(c.support.phone)}</div><div>${icon('mail')} <a href="mailto:${esc(c.support.email)}">${esc(c.support.email)}</a></div><div>${icon('clock')} ${esc(c.support.hours)}</div>`)).catch(() => {});
    bind(o);
  }

  function bind(o) {
    const box = qs('#order-actions');
    box.addEventListener('click', async (e) => {
      const b = e.target.closest('button');
      if (!b) return;
      if (b.dataset.act === 'cancel') {
        const note = await confirmDialog({ title: 'Cancel this pre-order?', message: 'The reserved seafood will be released for other customers.', confirm: 'Cancel order', danger: true, input: { label: 'Reason (optional)' } });
        if (note === false) return;
        withLoading(b, async () => { try { render((await send('DELETE', '/orders/' + o.id, { note: note || 'Cancelled by customer' })).data); toast('Order cancelled', 'success'); } catch (err) { toast(err.message, 'error'); } });
      }
      if (b.dataset.act === 'pay') payFlow(o, b);
      if (b.dataset.status) {
        const s = b.dataset.status;
        let note = null;
        if (['seller_rejected', 'cancelled'].includes(s)) {
          note = await confirmDialog({ title: statusLabel(s) + ' order?', message: 'The customer will be notified and the reserved quantity released.', confirm: 'Yes, continue', danger: true, input: { label: 'Reason', required: s === 'seller_rejected' } });
          if (note === false) return;
        }
        withLoading(b, async () => { try { render((await send('PATCH', `/orders/${o.id}/status`, { status: s, note: note || undefined })).data); toast('Order updated: ' + statusLabel(s), 'success'); } catch (err) { toast(err.message, 'error'); } });
      }
    });
  }

  async function payFlow(o, btn) {
    try {
      const intent = (await send('POST', `/payments/${o.id}/intent`)).data;
      if (intent.checkout_url) { location.href = intent.checkout_url; return; }
      const { el, close } = App.modal({
        title: 'Online payment (test mode)',
        body: `<div class="form-alert info">${icon('info')} Simulated payment gateway. No real money is charged.</div>
          <dl class="kv"><dt>Order</dt><dd>${esc(o.order_number)}</dd><dt>Amount</dt><dd><strong>${peso(intent.amount)}</strong></dd><dt>Reference</dt><dd>${esc(intent.reference)}</dd></dl>`,
        foot: `<button class="btn btn-danger btn-outline" data-outcome="failed">Simulate failure</button><button class="btn btn-teal" data-outcome="paid">${icon('check')} Pay ${peso(intent.amount)}</button>`,
      });
      el.querySelectorAll('[data-outcome]').forEach((b) => b.addEventListener('click', () => withLoading(b, async () => {
        try { const r = await send('POST', `/payments/${o.id}/simulate`, { outcome: b.dataset.outcome }); toast(r.message, b.dataset.outcome === 'paid' ? 'success' : 'error'); close(); loadDetail(); }
        catch (err) { toast(err.message, 'error'); }
      })));
    } catch (err) { toast(err.message, 'error'); }
  }

  async function loadDetail() {
    try { render(await get('/orders/' + orderId)); }
    catch (e) { html('#order-root', `<div class="card">${emptyState('Order not found', e.message, `<a class="btn" href="${url('/orders')}">Back to orders</a>`)}</div>`); return; }
    if (new URLSearchParams(location.search).get('pay')) { history.replaceState(null, '', location.pathname); qs('[data-act=pay]')?.click(); }
  }

  if (orderId) loadDetail();
  else {
    loadList();
    qs('#order-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-status]'); if (!c) return; qsa('#order-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); loadList(c.dataset.status); });
  }
})();
