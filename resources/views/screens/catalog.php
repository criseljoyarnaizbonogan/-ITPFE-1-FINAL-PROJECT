<?php /* Screen 3 — Consumer product catalog */ ?>
<section class="page">
  <div class="container">
    <div class="page-head">
      <div><h1>Browse seafood</h1><p>Pre-order fresh catch from local fisherfolk. Prices and supply are updated by the sellers.</p></div>
    </div>

    <div class="toolbar">
      <div class="search input-icon"><?= icon('search') ?><input class="input" type="search" id="f-search" placeholder="Search bangus, tuna, shrimp, seller…" aria-label="Search seafood"></div>
      <select class="select" id="f-sort" style="width:auto" aria-label="Sort">
        <option value="availability">Soonest available</option>
        <option value="price_asc">Price: low to high</option>
        <option value="price_desc">Price: high to low</option>
        <option value="newest">Newest listings</option>
        <option value="name">Name A–Z</option>
      </select>
      <button class="btn btn-outline filters-toggle" type="button" id="filters-toggle"><?= icon('filter') ?> Filters</button>
    </div>
    <div class="chip-row" id="category-chips"><button class="chip active" data-cat="">All seafood</button></div>

    <div class="catalog-layout">
      <aside class="filters card" id="filters">
        <div class="card-body">
          <h4>Category</h4>
          <div class="filter-list" id="f-categories"></div>

          <h4>Price per unit (₱)</h4>
          <div class="price-range">
            <input class="input" type="number" min="0" id="f-min" placeholder="Min" aria-label="Minimum price">
            <input class="input" type="number" min="0" id="f-max" placeholder="Max" aria-label="Maximum price">
          </div>

          <h4>Availability date</h4>
          <input class="input" type="date" id="f-date" aria-label="Availability date">

          <h4>Availability</h4>
          <div class="filter-list">
            <label><span><input type="radio" name="f-avail" value="" checked> Any</span></label>
            <label><span><input type="radio" name="f-avail" value="available"> Available to pre-order</span></label>
            <label><span><input type="radio" name="f-avail" value="upcoming"> Upcoming catch (2+ days)</span></label>
            <label><span><input type="radio" name="f-avail" value="sold_out"> Sold out</span></label>
          </div>

          <h4>Delivery option</h4>
          <div class="filter-list">
            <label><span><input type="radio" name="f-ff" value="" checked> Any</span></label>
            <label><span><input type="radio" name="f-ff" value="delivery"> Home delivery</span></label>
            <label><span><input type="radio" name="f-ff" value="pickup"> Pickup</span></label>
          </div>

          <h4>Seller</h4>
          <select class="select" id="f-seller" aria-label="Seller"><option value="">All sellers</option></select>

          <button class="btn btn-ghost btn-block" type="button" id="f-reset" style="margin-top:16px"><?= icon('refresh') ?> Reset filters</button>
        </div>
      </aside>

      <div>
        <div class="results-meta" id="results-meta">Loading seafood…</div>
        <div class="product-grid" id="products"><?php for ($i = 0; $i < 6; $i++): ?><div class="skeleton" style="height:340px"></div><?php endfor; ?></div>
      </div>
    </div>
  </div>
</section>
