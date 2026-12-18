/* Screen 1 — Landing: featured products + live counters */
(async function () {
  const { get, html, productCard } = App;
  try {
    const [products, categories] = await Promise.all([get('/products', { availability: 'available', limit: 8 }), get('/categories')]);
    html('#featured', products.length ? products.slice(0, 8).map(App.productCard).join('') : App.emptyState('No seafood available yet', 'Check back after the next catch.'));
    const all = await get('/products', { limit: 100 });
    App.qs('[data-stat=products]').textContent = all.length;
    App.qs('[data-stat=sellers]').textContent = new Set(all.map((p) => p.seller_id)).size;
    App.qs('[data-stat=categories]').textContent = categories.length;
  } catch (e) {
    html('#featured', App.emptyState('Could not load seafood', e.message));
  }
})();
