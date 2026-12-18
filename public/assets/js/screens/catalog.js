/* Screen 3 — Catalog with search, filters and sorting (all server-side via GET /products) */
(function () {
  const { qs, qsa, get, html, esc, debounce, emptyState } = App;
  const params = new URLSearchParams(location.search);
  const state = {
    search: params.get('search') || '', category_id: params.get('category_id') || '', min_price: params.get('min_price') || '',
    max_price: params.get('max_price') || '', available_on: params.get('available_on') || '', availability: params.get('availability') || '',
    fulfillment: params.get('fulfillment') || '', seller_id: params.get('seller_id') || '', sort: params.get('sort') || 'availability',
  };

  // Restore controls
  qs('#f-search').value = state.search; qs('#f-sort').value = state.sort; qs('#f-min').value = state.min_price;
  qs('#f-max').value = state.max_price; qs('#f-date').value = state.available_on;
  qsa('[name=f-avail]').forEach((r) => (r.checked = r.value === state.availability));
  qsa('[name=f-ff]').forEach((r) => (r.checked = r.value === state.fulfillment));

  let seq = 0;
  async function load() {
    const my = ++seq;
    const q = Object.fromEntries(Object.entries(state).filter(([, v]) => v !== ''));
    history.replaceState(null, '', location.pathname + (Object.keys(q).length ? '?' + new URLSearchParams(q) : ''));
    qs('#results-meta').textContent = 'Loading seafood…';
    try {
      const items = await get('/products', { ...q, limit: 100 });
      if (my !== seq) return;
      qs('#results-meta').textContent = `${items.length} seafood listing${items.length === 1 ? '' : 's'}` + (state.search ? ` for “${state.search}”` : '');
      html('#products', items.length ? items.map(App.productCard).join('') : emptyState('No seafood matches your filters', 'Try another date, category or price range.', '<button class="btn btn-outline" id="empty-reset">Reset filters</button>'));
      qs('#empty-reset')?.addEventListener('click', reset);
    } catch (e) {
      qs('#results-meta').textContent = '';
      html('#products', emptyState('Could not load seafood', e.message));
    }
  }

  function setCategory(id) {
    state.category_id = id;
    qsa('#category-chips .chip').forEach((c) => c.classList.toggle('active', c.dataset.cat === id));
    qsa('[name=f-cat]').forEach((r) => (r.checked = r.value === id));
    load();
  }

  function reset() {
    Object.assign(state, { search: '', category_id: '', min_price: '', max_price: '', available_on: '', availability: '', fulfillment: '', seller_id: '', sort: 'availability' });
    qs('#f-search').value = ''; qs('#f-min').value = ''; qs('#f-max').value = ''; qs('#f-date').value = ''; qs('#f-sort').value = 'availability'; qs('#f-seller').value = '';
    qsa('[name=f-avail],[name=f-ff]').forEach((r) => (r.checked = r.value === ''));
    setCategory('');
  }

  async function init() {
    const [cats, products] = await Promise.all([get('/categories'), get('/products', { limit: 100 })]);
    html('#category-chips', `<button class="chip ${state.category_id ? '' : 'active'}" data-cat="">All seafood</button>` +
      cats.map((c) => `<button class="chip ${String(c.id) === state.category_id ? 'active' : ''}" data-cat="${c.id}">${esc(c.name)}</button>`).join(''));
    html('#f-categories', `<label><span><input type="radio" name="f-cat" value="" ${state.category_id ? '' : 'checked'}> All</span></label>` +
      cats.map((c) => `<label><span><input type="radio" name="f-cat" value="${c.id}" ${String(c.id) === state.category_id ? 'checked' : ''}> ${esc(c.name)}</span><span class="count">${c.product_count}</span></label>`).join(''));
    const sellers = new Map(products.map((p) => [p.seller_id, p.seller_business || p.seller_name]));
    qs('#f-seller').insertAdjacentHTML('beforeend', [...sellers].map(([id, n]) => `<option value="${id}">${esc(n)}</option>`).join(''));
    qs('#f-seller').value = state.seller_id;

    qs('#category-chips').addEventListener('click', (e) => { const c = e.target.closest('[data-cat]'); if (c) setCategory(c.dataset.cat); });
    qs('#f-categories').addEventListener('change', (e) => setCategory(e.target.value));
    load();
  }

  qs('#f-search').addEventListener('input', debounce((e) => { state.search = e.target.value.trim(); load(); }, 350));
  qs('#f-sort').addEventListener('change', (e) => { state.sort = e.target.value; load(); });
  qs('#f-min').addEventListener('change', (e) => { state.min_price = e.target.value; load(); });
  qs('#f-max').addEventListener('change', (e) => { state.max_price = e.target.value; load(); });
  qs('#f-date').addEventListener('change', (e) => { state.available_on = e.target.value; load(); });
  qs('#f-seller').addEventListener('change', (e) => { state.seller_id = e.target.value; load(); });
  qsa('[name=f-avail]').forEach((r) => r.addEventListener('change', () => { state.availability = r.value; load(); }));
  qsa('[name=f-ff]').forEach((r) => r.addEventListener('change', () => { state.fulfillment = r.value; load(); }));
  qs('#f-reset').addEventListener('click', reset);
  qs('#filters-toggle').addEventListener('click', () => qs('#filters').classList.toggle('open'));

  init().catch((e) => html('#products', emptyState('Could not load seafood', e.message)));
})();
