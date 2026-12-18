<?php /* Screen 7 — Seller dashboard: product management, incoming orders, sales summary */ ?>
<section class="page">
  <div class="container dash-layout">
    <nav class="side-nav card" aria-label="Seller sections">
      <div class="profile"><span class="avatar"><?= e(initials($user['full_name'])) ?></span><div><strong id="biz-name"><?= e($user['full_name']) ?></strong><span class="small muted" id="biz-status">Seller</span></div></div>
      <button class="active" data-tab="overview"><?= icon('chart') ?> Overview</button>
      <button data-tab="orders"><?= icon('clipboard') ?> Incoming orders <span class="count hidden" id="pending-count"></span></button>
      <button data-tab="products"><?= icon('fish') ?> My listings</button>
    </nav>

    <div>
      <div id="verify-banner" class="form-alert info hidden"></div>

      <!-- Overview -->
      <div data-panel="overview">
        <div class="page-head"><div><h1>Seller dashboard</h1><p>Your catch, pre-orders and sales at a glance.</p></div>
          <button class="btn btn-accent" data-new-product><?= icon('plus') ?> Add seafood listing</button></div>
        <div class="stat-grid" id="seller-stats"><?= str_repeat('<div class="skeleton" style="height:86px"></div>', 4) ?></div>
        <div class="two-col">
          <div class="card"><div class="card-head"><h3>Sales, last 14 days</h3><span class="muted small">Completed orders</span></div><div class="card-body"><div class="bar-chart" id="sales-chart"></div></div></div>
          <div class="card"><div class="card-head"><h3>Best sellers</h3></div><div class="card-body"><div class="hbar" id="top-products"></div></div></div>
        </div>
        <div class="two-col">
          <div class="card"><div class="card-head"><h3>Needs your action</h3><button class="btn btn-ghost btn-sm" data-goto="orders">View all</button></div><div id="action-orders"></div></div>
          <div class="card"><div class="card-head"><h3>Low supply</h3></div><div class="card-body" id="low-stock"></div></div>
        </div>
      </div>

      <!-- Orders -->
      <div data-panel="orders" class="hidden">
        <div class="page-head"><div><h1>Incoming orders</h1><p>Confirm availability, prepare and update each pre-order.</p></div></div>
        <div class="chip-row" id="seller-order-filter">
          <button class="chip active" data-status="pending">Pending</button>
          <button class="chip" data-status="seller_confirmed,preparing">Confirmed / preparing</button>
          <button class="chip" data-status="ready_for_pickup,out_for_delivery">Ready / out</button>
          <button class="chip" data-status="completed">Completed</button>
          <button class="chip" data-status="cancelled,seller_rejected">Cancelled</button>
          <button class="chip" data-status="">All</button>
        </div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Schedule</th><th class="num">Total</th><th>Status</th><th class="num">Actions</th></tr></thead><tbody id="seller-orders"></tbody></table></div></div>
      </div>

      <!-- Products -->
      <div data-panel="products" class="hidden">
        <div class="page-head"><div><h1>My listings</h1><p>Add, edit, archive and set supply and pre-order deadlines for your seafood.</p></div>
          <button class="btn btn-accent" data-new-product><?= icon('plus') ?> Add seafood listing</button></div>
        <div class="chip-row" id="product-filter">
          <button class="chip active" data-pstatus="any">All</button><button class="chip" data-pstatus="active">Active</button><button class="chip" data-pstatus="pending_review">Pending review</button><button class="chip" data-pstatus="archived">Archived</button>
        </div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>Seafood</th><th class="num">Price</th><th>Next date</th><th class="num">Supply left</th><th>Status</th><th class="num">Actions</th></tr></thead><tbody id="seller-products"></tbody></table></div></div>
      </div>
    </div>
  </div>
</section>
