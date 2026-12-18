/* Screen 4 — Product details: availability dates, quantity selector, add to cart */
(function () {
  const { get, html, esc, icon, peso, qty, asset, url, fmtDay, fmtDateTime, qs, qsa, initials, emptyState } = App;
  const id = App.cfg.page.productId;

  function render(p) {
    document.title = p.name + ' · IsdaDiretso';
    qs('#crumb').textContent = p.name;
    const dates = p.availability.filter((a) => a.available_date >= App.todayISO());
    const firstOk = dates.find((a) => a.orderable);
    const role = App.cfg.user?.role;
    const canBuy = !App.cfg.user || role === 'customer';
    const ff = { both: ['Delivery', 'Pickup'], delivery: ['Delivery'], pickup: ['Pickup'] }[p.fulfillment_options];
    const step = p.unit === 'kg' ? 0.5 : 1;

    html('#product-root', `<div class="pd-layout">
      <div>
        <div class="pd-gallery"><img src="${asset(p.image_path)}" alt="${esc(p.name)}"></div>
        <div class="card card-pad" style="margin-top:20px">
          <h3>About this seafood</h3>
          <p style="white-space:pre-line">${esc(p.description || 'No description provided.')}</p>
          ${p.reviews.length ? `<h4 style="margin-top:18px">Customer feedback ${p.avg_rating ? `<span class="stars">★</span> ${p.avg_rating}` : ''}</h4>
            ${p.reviews.map((r) => `<div style="padding:10px 0;border-top:1px solid var(--line-2)"><span class="stars">${'★'.repeat(r.rating)}${'☆'.repeat(5 - r.rating)}</span> <strong class="small">${esc(r.full_name)}</strong><p class="small muted" style="margin:4px 0 0">${esc(r.comment || '')}</p></div>`).join('')}` : ''}
        </div>
      </div>
      <div class="pd-info">
        <span class="badge teal no-dot">${esc(p.category_name)}</span>
        ${p.status !== 'active' ? App.badge(p.status) : ''}
        <h1 style="margin-top:10px">${esc(p.name)}</h1>
        <div class="price">${peso(p.price)} <small>per ${esc(p.unit)}</small></div>

        <div class="pd-meta">
          <div><span>Next availability</span><strong>${firstOk ? fmtDay(firstOk.available_date) : 'Not scheduled'}</strong></div>
          <div><span>Order limits</span><strong>${qty(p.min_order_qty)}${p.max_order_qty ? '–' + qty(p.max_order_qty) : '+'} ${esc(p.unit)}</strong></div>
          <div><span>Fulfillment</span><strong>${ff.join(' or ')}</strong></div>
          <div><span>Supply left</span><strong>${qty(p.total_remaining)} ${esc(p.unit)}</strong></div>
        </div>

        <div class="buy-box">
          <form id="buy-form" novalidate>
            <div class="field">
              <span class="label">Choose availability date</span>
              ${dates.length ? `<div class="date-options">${dates.map((a) => `<label class="date-opt ${a.orderable ? '' : 'disabled'}">
                  <input type="radio" name="availability_id" value="${a.id}" ${a.orderable ? '' : 'disabled'} ${firstOk && a.id === firstOk.id ? 'checked' : ''} data-remaining="${a.remaining}">
                  <strong>${fmtDay(a.available_date)}</strong>
                  <span>${a.orderable ? qty(a.remaining) + ' ' + esc(p.unit) + ' left' : a.remaining <= 0 ? 'Sold out' : 'Deadline passed'}</span>
                  ${a.preorder_deadline && a.orderable ? `<span style="display:block">Order by ${fmtDateTime(a.preorder_deadline)}</span>` : ''}
                </label>`).join('')}</div>` : '<div class="form-alert info">The seller has not posted an upcoming catch for this item yet.</div>'}
            </div>
            <div class="field">
              <span class="label">Delivery &amp; pickup options</span>
              <div style="display:flex;gap:8px;flex-wrap:wrap">${ff.map((f) => `<span class="badge ${f === 'Delivery' ? 'blue' : 'teal'} no-dot">${icon(f === 'Delivery' ? 'truck' : 'store')} ${f}</span>`).join('')}</div>
            </div>
            <div class="buy-row">
              <div class="qty" aria-label="Quantity">
                <button type="button" data-step="-1" aria-label="Decrease">−</button>
                <input type="number" name="quantity" id="qty" value="${p.min_order_qty}" min="${p.min_order_qty}" ${p.max_order_qty ? `max="${p.max_order_qty}"` : ''} step="${step}" aria-label="Quantity in ${esc(p.unit)}">
                <button type="button" data-step="1" aria-label="Increase">+</button>
              </div>
              <span class="muted">${esc(p.unit)}</span>
              <span style="margin-left:auto" class="price" id="line-total">${peso(p.price * p.min_order_qty)}</span>
            </div>
            <div class="buy-row" style="margin-top:16px">
              ${canBuy ? `<button class="btn btn-accent btn-lg" type="submit" style="flex:1" ${firstOk ? '' : 'disabled'}>${icon('cart')} Add to cart</button>
                         <button class="btn btn-outline btn-lg" type="button" id="buy-now" ${firstOk ? '' : 'disabled'}>Pre-order now</button>`
                       : `<div class="form-alert info" style="width:100%;margin:0">You are signed in as <strong>${esc(role)}</strong>. Only customer accounts can place pre-orders.</div>`}
            </div>
          </form>
        </div>

        <div class="seller-box" style="margin-top:18px">
          <span class="avatar">${initials(p.seller_business || p.seller_name)}</span>
          <div>
            <strong>${esc(p.seller_business || p.seller_name)}</strong> ${p.seller_verification === 'verified' ? '<span class="badge green">Verified seller</span>' : ''}
            <div class="small muted">${icon('pin')} ${esc(p.seller_address || '')}</div>
            ${p.seller_bio ? `<p class="small" style="margin:6px 0 0">${esc(p.seller_bio)}</p>` : ''}
            <a class="small" href="${url('/catalog?seller_id=' + p.seller_id)}">More from this seller →</a>
          </div>
        </div>
      </div>
    </div>`);

    const qtyInput = qs('#qty');
    const update = () => { qs('#line-total').textContent = peso(p.price * (Number(qtyInput.value) || 0)); };
    qtyInput.addEventListener('change', update);
    qtyInput.addEventListener('input', update);

    const add = async (btn) => {
      const sel = qs('input[name=availability_id]:checked');
      const q = Number(qtyInput.value);
      if (!sel) { App.toast('Choose an availability date first', 'error'); return null; }
      if (!(q >= p.min_order_qty) || (p.max_order_qty && q > p.max_order_qty)) { App.toast(`Quantity must be between ${qty(p.min_order_qty)} and ${qty(p.max_order_qty || sel.dataset.remaining)} ${p.unit}`, 'error'); return null; }
      if (q > Number(sel.dataset.remaining)) { App.toast(`Only ${qty(sel.dataset.remaining)} ${p.unit} left for that date`, 'error'); return null; }
      return App.addToCart(p.id, sel.value, q, btn);
    };
    qs('#buy-form').addEventListener('submit', (e) => { e.preventDefault(); add(e.submitter); });
    qs('#buy-now')?.addEventListener('click', async (e) => { if (await add(e.currentTarget)) location.href = url('/cart'); });
  }

  async function related(p) {
    const items = (await get('/products', { category_id: p.category_id, availability: 'available', limit: 8 })).filter((x) => x.id !== p.id).slice(0, 4);
    if (items.length) html('#related', `<div class="section-head"><h2>More ${esc(p.category_name.toLowerCase())}</h2></div><div class="product-grid">${items.map(App.productCard).join('')}</div>`);
  }

  get('/products/' + id).then((p) => { render(p); related(p).catch(() => {}); })
    .catch((e) => html('#product-root', `<div class="card">${emptyState(e.status === 404 ? 'Product not found' : 'Could not load product', e.message, `<a class="btn" href="${url('/catalog')}">Back to catalog</a>`)}</div>`));
})();
