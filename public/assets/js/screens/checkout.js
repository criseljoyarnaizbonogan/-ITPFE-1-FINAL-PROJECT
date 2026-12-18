/* Screen 5 — Cart & checkout: cart CRUD, schedule, map pin, live quote, place order */
(function () {
  const { qs, qsa, get, send, html, esc, icon, peso, qty, asset, url, fmtDay, debounce, toast, validate, formData, showErrors, withLoading, emptyState } = App;
  const SLOTS = ['06:00-08:00', '08:00-10:00', '10:00-12:00', '13:00-15:00', '15:00-17:00', '17:00-19:00'];
  const form = qs('#checkout-form');
  let cart = null;
  let mapObj = null;
  let config = null;
  const user = App.cfg.user;

  html('#slots', SLOTS.map((s, i) => { const [a, b] = s.split('-'); return `<label class="slot"><input type="radio" name="time_slot" value="${s}" ${i === 1 ? 'checked' : ''} required>${App.fmtTime(a)}–${App.fmtTime(b)}</label>`; }).join(''));
  qs('#c-phone').value = user.phone || '';
  qs('#c-address').value = user.address || '';

  function renderCart() {
    if (!cart.items.length) {
      form.classList.add('hidden');
      const el = qs('#cart-empty'); el.classList.remove('hidden');
      el.innerHTML = emptyState('Your cart is empty', 'Browse the latest catch and add seafood to pre-order.', `<a class="btn" href="${url('/catalog')}">Browse seafood</a>`);
      App.refreshCart(cart);
      return;
    }
    form.classList.remove('hidden');
    let lastSeller = null;
    html('#cart-items', cart.items.map((it) => {
      const head = it.seller_id !== lastSeller ? `<div class="seller-group-title">${icon('store')} ${esc(it.seller_name)}</div>` : '';
      lastSeller = it.seller_id;
      const step = it.unit === 'kg' ? 0.5 : 1;
      return head + `<div class="cart-item" data-item="${it.id}">
        <img src="${asset(it.image_path)}" alt="">
        <div>
          <h4><a href="${url('/products/' + it.product_id)}" style="color:inherit">${esc(it.name)}</a></h4>
          <div class="small muted">${peso(it.unit_price)} / ${esc(it.unit)} · Catch date ${fmtDay(it.available_date)}</div>
          ${it.issues.length ? `<div class="small" style="color:var(--red-600)">${icon('alert')} ${esc(it.issues.join(', '))}</div>` : ''}
          <div style="display:flex;align-items:center;gap:10px;margin-top:8px">
            <div class="qty sm"><button type="button" data-step="-1" aria-label="Decrease">−</button><input type="number" value="${it.quantity}" min="${it.min_order_qty}" ${it.max_order_qty ? `max="${Math.min(it.max_order_qty, it.remaining + 0)}"` : `max="${it.remaining}"`} step="${step}" data-qty="${it.id}" aria-label="Quantity"><button type="button" data-step="1" aria-label="Increase">+</button></div>
            <span class="small muted">${esc(it.unit)}</span>
          </div>
        </div>
        <div class="line-total"><strong>${peso(it.subtotal)}</strong><br><button class="remove" type="button" data-remove="${it.id}">${icon('trash')} Remove</button></div>
      </div>`;
    }).join(''));

    // Date window: on/after the latest catch date, within 2 days of the earliest one (freshness rule).
    const dates = cart.items.map((i) => i.available_date).sort();
    const min = dates[dates.length - 1] < App.todayISO() ? App.todayISO() : dates[dates.length - 1];
    const maxD = App.parseDate(dates[0]); maxD.setDate(maxD.getDate() + 2);
    const max = maxD.toLocaleDateString('en-CA');
    const dateInput = qs('#c-date');
    dateInput.min = min; dateInput.max = max >= min ? max : min;
    if (!dateInput.value || dateInput.value < dateInput.min || dateInput.value > dateInput.max) dateInput.value = min;
    qs('#date-hint').textContent = max >= min ? `Available ${fmtDay(min)}${max > min ? ' – ' + fmtDay(max) : ''}` : 'Items have different catch dates; consider ordering them separately.';

    // Disable fulfillment options not supported by every item
    const allowDelivery = cart.items.every((i) => i.fulfillment_options !== 'pickup');
    const allowPickup = cart.items.every((i) => i.fulfillment_options !== 'delivery');
    const dRadio = qs('input[name=fulfillment_type][value=delivery]');
    const pRadio = qs('input[name=fulfillment_type][value=pickup]');
    dRadio.disabled = !allowDelivery; pRadio.disabled = !allowPickup;
    if (dRadio.checked && !allowDelivery) pRadio.checked = true;
    if (pRadio.checked && !allowPickup) dRadio.checked = true;

    const sellers = [...new Map(cart.items.map((i) => [i.seller_id, i.seller_name])).values()];
    qs('#pickup-info').innerHTML = `${icon('store')} Pick up at: <strong>${sellers.map(esc).join(', ')}</strong>. The seller's address appears on your order page.`;
    App.refreshCart(cart);
    onFulfillment();
  }

  function onFulfillment() {
    const delivery = qs('input[name=fulfillment_type]:checked').value === 'delivery';
    qs('#delivery-fields').classList.toggle('hidden', !delivery);
    qs('#pickup-info').classList.toggle('hidden', delivery);
    qs('#c-address').required = delivery;
    qs('[data-pay=cash_on_delivery]').classList.toggle('hidden', !delivery);
    qs('[data-pay=cash_pickup]').classList.toggle('hidden', delivery);
    const cur = qs('input[name=payment_method]:checked');
    if (cur.value === 'cash_on_delivery' && !delivery) qs('input[value=cash_pickup]').checked = true;
    if (cur.value === 'cash_pickup' && delivery) qs('input[value=cash_on_delivery]').checked = true;
    if (delivery && !mapObj && config) initMap();
    quote();
  }

  function initMap() {
    const lat = Number(user.latitude) || config.service_area.lat;
    const lng = Number(user.longitude) || config.service_area.lng;
    setPin(lat, lng, false);
    mapObj = App.makeMap(qs('#checkout-map'), { lat, lng, draggable: true, onMove: (a, b) => setPin(a, b) });
  }
  function setPin(lat, lng, requote = true) {
    form.latitude.value = lat.toFixed(7); form.longitude.value = lng.toFixed(7);
    if (requote) quote();
  }

  qs('#find-address').addEventListener('click', (e) => withLoading(e.currentTarget, async () => {
    const address = qs('#c-address').value.trim();
    if (address.length < 4) { toast('Type your address first', 'error'); return; }
    try {
      const hit = await get('/integrations/geocode', { address });
      setPin(hit.lat, hit.lng);
      if (mapObj) { mapObj.marker.setLatLng([hit.lat, hit.lng]); mapObj.map.setView([hit.lat, hit.lng], 16); }
      toast('Pinned: ' + hit.display_name, 'success');
    } catch (err) { toast(err.message, 'error'); }
  }));

  const quote = debounce(async () => {
    const data = formData(form);
    const body = { fulfillment_type: data.fulfillment_type, preferred_date: data.preferred_date, address: data.address || undefined, latitude: data.latitude || undefined, longitude: data.longitude || undefined };
    try {
      const q = (await send('POST', '/checkout/quote', body)).data;
      html('#summary-lines', q.orders.map((o) => `<div class="summary-row small"><span>${esc(o.seller_name)} <span class="muted">(${o.item_count} item${o.item_count > 1 ? 's' : ''})</span></span><span>${peso(o.subtotal)}</span></div>`).join('') +
        (q.orders.length > 1 ? `<p class="small muted">${icon('info')} Your cart has ${q.orders.length} sellers, so it becomes ${q.orders.length} pre-orders. Each seller confirms their own order.</p>` : ''));
      qs('#sum-subtotal').textContent = peso(q.subtotal);
      qs('#sum-fee').textContent = data.fulfillment_type === 'pickup' ? 'Free (pickup)' : peso(q.delivery_fee);
      qs('#sum-total').textContent = peso(q.total);
      const dist = q.orders.filter((o) => o.distance_km != null).map((o) => o.distance_km + ' km');
      qs('#fee-rule').textContent = q.orders[0]?.fee_rule + (dist.length ? ` · distance ${dist.join(', ')}` : '');
      qs('#place-order').disabled = false;
    } catch (err) {
      qs('#sum-subtotal').textContent = peso(cart.subtotal);
      qs('#sum-fee').textContent = '—'; qs('#sum-total').textContent = '—';
      qs('#fee-rule').innerHTML = `<span style="color:var(--red-600)">${esc(Object.values(err.errors || {})[0] || err.message)}</span>`;
    }
  }, 300);

  // Cart quantity / remove
  form.addEventListener('change', async (e) => {
    if (e.target.matches('[data-qty]')) {
      try { cart = (await send('PATCH', '/cart/items/' + e.target.dataset.qty, { quantity: Number(e.target.value) })).data; renderCart(); }
      catch (err) { toast(err.message, 'error'); cart = await get('/cart'); renderCart(); }
      return;
    }
    if (e.target.name === 'fulfillment_type') onFulfillment();
    else if (['preferred_date', 'address'].includes(e.target.name)) quote();
  });
  form.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-remove]');
    if (!b) return;
    try { cart = (await send('DELETE', '/cart/items/' + b.dataset.remove)).data; toast('Item removed'); renderCart(); }
    catch (err) { toast(err.message, 'error'); }
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!validate(form)) return;
    const data = formData(form);
    if (data.fulfillment_type === 'pickup') { delete data.address; delete data.latitude; delete data.longitude; }
    ['latitude', 'longitude'].forEach((k) => { if (!data[k]) delete data[k]; });
    withLoading(qs('#place-order'), async () => {
      try {
        const res = await send('POST', '/orders', data);
        toast(res.message, 'success');
        App.refreshCart({ item_count: 0 });
        const orders = res.data;
        const pay = data.payment_method === 'simulated_gateway' ? '?pay=1' : '';
        location.href = orders.length === 1 ? url('/orders/' + orders[0].id) + pay : url('/orders') + '?placed=' + orders.length;
      } catch (err) {
        showErrors(form, err);
        if (err.status === 409) { cart = await get('/cart'); renderCart(); }
      }
    });
  });

  Promise.all([get('/cart'), get('/config')]).then(([c, cfg]) => { cart = c; config = cfg; renderCart(); })
    .catch((e) => { qs('#cart-empty').classList.remove('hidden'); html('#cart-empty', emptyState('Could not load your cart', e.message)); });
})();
