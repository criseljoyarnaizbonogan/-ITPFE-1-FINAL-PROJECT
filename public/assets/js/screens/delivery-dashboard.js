/* Screen 8 — Delivery dashboard: assigned deliveries, map, status updates, remarks */
(function () {
  const A = App;
  const { qs, qsa, get, send, html, esc, icon, peso, url, fmtDay, slot, badge, statusLabel, toast, modal, confirmDialog, withLoading, emptyState, PAYMENT } = A;
  let all = [];
  let filter = 'active';

  const NEXT = {
    picked_up: ['Picked up from seller', 'box', 'btn-teal'],
    out_for_delivery: ['Out for delivery', 'truck', ''],
    delivered: ['Delivered', 'check-circle', 'btn-accent'],
    failed: ['Failed attempt', 'alert', 'btn-danger btn-outline'],
  };

  function card(d) {
    const cash = d.payment_status !== 'paid' && ['cash_on_delivery'].includes(d.payment_method);
    return `<article class="delivery-card">
      <div class="top">
        <div><strong>${esc(d.order_number)}</strong> ${badge(d.status)}<div class="small muted">Order: ${esc(statusLabel(d.order_status))}</div></div>
        <div style="text-align:right"><strong>${fmtDay(d.scheduled_date)}</strong><div class="small muted">${slot(d.scheduled_time_start, d.scheduled_time_end)}</div></div>
      </div>
      <div><div class="label">${esc(d.customer_name)}</div>
        <div class="contact" style="margin-top:6px">
          ${d.customer_phone ? `<a class="btn btn-sm btn-outline" href="tel:${esc(d.customer_phone)}">${icon('phone')} ${esc(d.customer_phone)}</a><a class="btn btn-sm btn-ghost" href="sms:${esc(d.customer_phone)}">${icon('mail')} Text</a>` : ''}
        </div></div>
      <div class="addr">${icon('pin')}<div>${esc(d.address)}${d.latitude ? `<br><button class="btn btn-ghost btn-sm" style="padding:0;min-height:0" data-map="${d.id}">${icon('map')} View on map</button>` : ''}</div></div>
      <div class="small"><span class="muted">Pick up from:</span> ${esc(d.pickup_from || '')}</div>
      <div class="small"><span class="muted">Items:</span> ${esc(d.items_summary || '')}</div>
      ${d.special_instructions ? `<div class="small" style="padding:8px 10px;background:var(--sun-100);border-radius:8px">${icon('info')} ${esc(d.special_instructions)}</div>` : ''}
      <div class="summary-row" style="padding:8px 12px;background:var(--ocean-50);border-radius:10px"><span>${esc(PAYMENT[d.payment_method] || '')}</span><strong>${cash ? 'Collect ' + peso(d.total_amount) : badge(d.payment_status)}</strong></div>
      ${d.remarks ? `<div class="small"><span class="muted">Remarks:</span> ${esc(d.remarks)}</div>` : ''}
      ${d.status === 'assigned' && d.order_status !== 'ready_for_pickup' ? `<div class="small muted">${icon('clock')} Waiting for the seller to pack the order.</div>` : ''}
      <div class="actions">
        ${d.allowed_next.map((s) => `<button class="btn btn-sm ${NEXT[s][2]}" data-id="${d.id}" data-to="${s}">${icon(NEXT[s][1])} ${NEXT[s][0]}</button>`).join('')}
        <button class="btn btn-sm btn-ghost" data-remarks="${d.id}">${icon('edit')} Remarks</button>
        <a class="btn btn-sm btn-ghost" href="${url('/orders/' + d.order_id)}">${icon('eye')} Details</a>
      </div>
    </article>`;
  }

  function render() {
    const today = A.todayISO();
    const list = all.filter((d) => ({
      active: ['assigned', 'picked_up', 'out_for_delivery'].includes(d.status),
      today: d.scheduled_date === today,
      delivered: d.status === 'delivered',
      failed: d.status === 'failed',
      all: true,
    })[filter]);
    html('#deliveries', list.length ? list.map(card).join('') : `<div class="card" style="grid-column:1/-1">${emptyState('No deliveries here', filter === 'active' ? 'New assignments from the administrator will appear here.' : '')}</div>`);
    const c = (f) => all.filter(f).length;
    html('#rider-stats', [
      ['truck', 'blue', c((d) => ['assigned', 'picked_up', 'out_for_delivery'].includes(d.status)), 'To deliver'],
      ['calendar', 'teal', c((d) => d.scheduled_date === today && d.status !== 'delivered'), 'Scheduled today'],
      ['check-circle', 'green', c((d) => d.status === 'delivered'), 'Completed'],
      ['alert', 'coral', c((d) => d.status === 'failed'), 'Failed attempts'],
    ].map(([i, k, v, l]) => `<div class="stat"><div class="ic ${k}">${icon(i)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`).join(''));
  }

  async function load() {
    try { all = await get('/deliveries'); render(); }
    catch (e) { html('#deliveries', emptyState('Could not load deliveries', e.message)); }
  }

  qs('#delivery-filter').addEventListener('click', (e) => { const c = e.target.closest('[data-f]'); if (!c) return; filter = c.dataset.f; qsa('#delivery-filter .chip').forEach((x) => x.classList.toggle('active', x === c)); render(); });

  qs('#deliveries').addEventListener('click', async (e) => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.map) {
      const d = all.find((x) => x.id === Number(b.dataset.map));
      const { el } = modal({ title: 'Drop-off: ' + d.customer_name, wide: true, body: `<div class="map tall" id="drop-map"></div><p class="small muted" style="margin-top:10px">${esc(d.address)}</p><a class="btn btn-outline" target="_blank" rel="noopener" href="https://www.openstreetmap.org/directions?to=${d.latitude}%2C${d.longitude}">${icon('navigation')} Open directions</a>` });
      A.makeMap(el.querySelector('#drop-map'), { lat: d.latitude, lng: d.longitude, zoom: 16 });
    }
    if (b.dataset.to) {
      const to = b.dataset.to;
      let remarks;
      if (to === 'failed') {
        remarks = await confirmDialog({ title: 'Record failed delivery attempt', message: 'The order goes back to "Ready for pickup" so it can be re-attempted or re-assigned.', confirm: 'Record attempt', danger: true, input: { label: 'What happened?', required: true, placeholder: 'e.g. Customer not home, no answer on phone' } });
        if (remarks === false) return;
      } else if (to === 'delivered') {
        remarks = await confirmDialog({ title: 'Confirm delivery', message: 'Mark this order as delivered and completed? Cash on delivery is recorded as paid.', confirm: 'Delivered', input: { label: 'Remarks (optional)', placeholder: 'e.g. Received by customer' } });
        if (remarks === false) return;
      }
      withLoading(b, async () => {
        try { await send('PATCH', '/deliveries/' + b.dataset.id, { status: to, remarks: remarks || undefined }); toast('Delivery updated: ' + statusLabel(to), 'success'); load(); }
        catch (err) { toast(err.message, 'error'); }
      });
    }
    if (b.dataset.remarks) {
      const d = all.find((x) => x.id === Number(b.dataset.remarks));
      const { el, close } = modal({ title: 'Delivery remarks', body: `<div class="field"><label>Remarks for ${esc(d.order_number)}</label><textarea class="textarea" id="rm" maxlength="1000">${esc(d.remarks || '')}</textarea></div>`, foot: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn" data-ok>Save remarks</button>' });
      el.querySelector('[data-ok]').addEventListener('click', (ev) => withLoading(ev.currentTarget, async () => {
        try { await send('PATCH', '/deliveries/' + d.id, { remarks: el.querySelector('#rm').value }); toast('Remarks saved', 'success'); close(); load(); } catch (err) { toast(err.message, 'error'); }
      }));
    }
  });

  qs('#rider-status').addEventListener('change', async (e) => {
    try { await send('PATCH', '/auth/me', { availability_status: e.target.value }); toast('Status set to ' + e.target.value, 'success'); } catch (err) { toast(err.message, 'error'); }
  });

  get('/auth/me').then((me) => { if (me.delivery_profile) qs('#rider-status').value = me.delivery_profile.availability_status; });
  App.renderWeather('#weather');
  load();
})();
