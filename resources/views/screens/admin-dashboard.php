<?php /* Screen 9 — Administrator dashboard */ ?>
<section class="page">
  <div class="container dash-layout">
    <nav class="side-nav card" aria-label="Admin sections">
      <div class="profile"><span class="avatar"><?= e(initials($user['full_name'])) ?></span><div><strong><?= e($user['full_name']) ?></strong><span class="small muted">Administrator</span></div></div>
      <button class="active" data-tab="overview"><?= icon('chart') ?> Overview</button>
      <button data-tab="orders"><?= icon('truck') ?> Orders &amp; delivery <span class="count hidden" data-count="unassigned"></span></button>
      <button data-tab="users"><?= icon('users') ?> Users <span class="count hidden" data-count="sellers"></span></button>
      <button data-tab="products"><?= icon('fish') ?> Products <span class="count hidden" data-count="products"></span></button>
      <button data-tab="reports"><?= icon('bars') ?> Reports</button>
      <button data-tab="support"><?= icon('help') ?> Support &amp; notices <span class="count hidden" data-count="support"></span></button>
      <button data-tab="audit"><?= icon('shield') ?> Audit log</button>
    </nav>

    <div>
      <!-- Overview -->
      <div data-panel="overview">
        <div class="page-head"><div><h1>Administrator dashboard</h1><p>Monitor users, sellers, orders, deliveries and sales.</p></div></div>
        <div class="stat-grid" id="admin-stats"><?= str_repeat('<div class="skeleton" style="height:86px"></div>', 8) ?></div>
        <div class="two-col">
          <div class="card"><div class="card-head"><h3>Sales, last 14 days</h3><span class="muted small" id="sales-total"></span></div><div class="card-body"><div class="bar-chart" id="admin-sales-chart"></div></div></div>
          <div class="card"><div class="card-head"><h3>Orders by status</h3></div><div class="card-body"><div class="hbar" id="orders-by-status"></div></div></div>
        </div>
        <div class="two-col">
          <div class="card"><div class="card-head"><h3>Needs attention</h3></div><div class="card-body" id="attention"></div></div>
          <div><div id="admin-weather"></div><div class="card" style="margin-top:16px"><div class="card-head"><h3>Popular seafood</h3></div><div class="card-body"><div class="hbar" id="popular"></div></div></div></div>
        </div>
      </div>

      <!-- Orders & delivery -->
      <div data-panel="orders" class="hidden">
        <div class="page-head"><div><h1>Orders &amp; delivery</h1><p>Monitor every order and assign delivery personnel.</p></div></div>
        <div class="toolbar">
          <div class="search input-icon"><?= icon('search') ?><input class="input" type="search" id="ao-search" placeholder="Search order # or customer"></div>
        </div>
        <div class="chip-row" id="ao-filter">
          <button class="chip active" data-status="">All</button>
          <button class="chip" data-status="pending">Pending</button>
          <button class="chip" data-status="seller_confirmed,preparing">Confirmed / preparing</button>
          <button class="chip" data-status="ready_for_pickup">Ready</button>
          <button class="chip" data-status="out_for_delivery">Out for delivery</button>
          <button class="chip" data-status="completed">Completed</button>
          <button class="chip" data-status="cancelled,seller_rejected">Cancelled</button>
        </div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>Order</th><th>Customer</th><th>Schedule</th><th class="num">Total</th><th>Status</th><th>Delivery</th><th class="num">Actions</th></tr></thead><tbody id="admin-orders"></tbody></table></div></div>
        <div class="card" style="margin-top:20px"><div class="card-head"><h3>Delivery personnel</h3></div><div class="table-wrap"><table class="table stack"><thead><tr><th>Rider</th><th>Vehicle</th><th>Area</th><th>Availability</th><th class="num">Active jobs</th></tr></thead><tbody id="riders"></tbody></table></div></div>
      </div>

      <!-- Users -->
      <div data-panel="users" class="hidden">
        <div class="page-head"><div><h1>Users</h1><p>Manage accounts, roles and seller verification.</p></div><button class="btn btn-accent" id="new-user"><?= icon('plus') ?> Add user</button></div>
        <div class="toolbar">
          <div class="search input-icon"><?= icon('search') ?><input class="input" type="search" id="u-search" placeholder="Search name, email or phone"></div>
          <select class="select" id="u-role" style="width:auto"><option value="">All roles</option><option value="customer">Customers</option><option value="seller">Sellers</option><option value="delivery">Delivery</option><option value="admin">Admins</option></select>
          <select class="select" id="u-status" style="width:auto"><option value="">Any status</option><option value="active">Active</option><option value="pending">Pending</option><option value="blocked">Blocked</option></select>
        </div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>User</th><th>Role</th><th>Contact</th><th>Status</th><th>Last login</th><th class="num">Actions</th></tr></thead><tbody id="users"></tbody></table></div></div>
      </div>

      <!-- Products -->
      <div data-panel="products" class="hidden">
        <div class="page-head"><div><h1>Products &amp; categories</h1><p>Approve new listings, archive items and manage categories.</p></div></div>
        <div class="chip-row" id="ap-filter">
          <button class="chip active" data-pstatus="pending_review">Pending review</button><button class="chip" data-pstatus="active">Active</button><button class="chip" data-pstatus="archived">Archived</button><button class="chip" data-pstatus="any">All</button>
        </div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>Seafood</th><th>Seller</th><th class="num">Price</th><th class="num">Supply left</th><th>Status</th><th class="num">Actions</th></tr></thead><tbody id="admin-products"></tbody></table></div></div>
        <div class="card" style="margin-top:20px">
          <div class="card-head"><h3>Categories</h3><button class="btn btn-sm" id="new-category"><?= icon('plus') ?> Add category</button></div>
          <div class="table-wrap"><table class="table stack"><thead><tr><th>Name</th><th>Description</th><th class="num">Active products</th><th>Status</th><th class="num">Actions</th></tr></thead><tbody id="categories"></tbody></table></div>
        </div>
      </div>

      <!-- Reports -->
      <div data-panel="reports" class="hidden">
        <div class="page-head"><div><h1>Reports</h1><p>Sales, popular products, orders, cancellations, deliveries and inventory.</p></div></div>
        <div class="card card-pad" style="margin-bottom:20px">
          <form id="report-form" class="form-grid" style="grid-template-columns:2fr 1fr 1fr auto;align-items:end" novalidate>
            <div class="field"><label>Report</label><select class="select" name="type">
              <option value="sales">Sales summary</option><option value="popular-products">Popular seafood</option><option value="orders">All orders</option>
              <option value="cancelled">Cancelled &amp; rejected orders</option><option value="deliveries">Delivery performance</option><option value="inventory">Seller inventory / availability</option></select></div>
            <div class="field"><label>From</label><input class="input" type="date" name="from"></div>
            <div class="field"><label>To</label><input class="input" type="date" name="to"></div>
            <div class="field" style="flex-direction:row;gap:8px"><button class="btn" type="submit"><?= icon('chart') ?> Run</button><button class="btn btn-outline" type="button" id="report-csv"><?= icon('download') ?> CSV</button></div>
          </form>
        </div>
        <div class="card"><div class="card-head"><h3 id="report-title">Report</h3><span class="muted small" id="report-meta"></span></div><div class="table-wrap"><table class="table stack" id="report-table"></table></div></div>
      </div>

      <!-- Support & announcements -->
      <div data-panel="support" class="hidden">
        <div class="page-head"><div><h1>Support &amp; announcements</h1><p>Handle customer concerns and announce supply or schedule changes.</p></div></div>
        <div class="two-col" style="grid-template-columns:1.4fr 1fr">
          <div class="card"><div class="card-head"><h3>Support requests</h3></div><div class="table-wrap"><table class="table stack"><thead><tr><th>Reference</th><th>From</th><th>Subject</th><th>Status</th><th class="num">Action</th></tr></thead><tbody id="support-requests"></tbody></table></div></div>
          <div class="card">
            <div class="card-head"><h3>Send announcement</h3></div>
            <form class="card-body" id="announce-form" novalidate>
              <div class="form-alert hidden" data-form-alert></div>
              <div class="field"><label>Audience</label><select class="select" name="audience"><option value="all">Everyone</option><option value="customer">Customers</option><option value="seller">Sellers</option><option value="delivery">Delivery personnel</option></select></div>
              <div class="field"><label>Title <span class="req">*</span></label><input class="input" name="title" required maxlength="180" placeholder="e.g. Typhoon advisory: deliveries moved"></div>
              <div class="field"><label>Message <span class="req">*</span></label><textarea class="textarea" name="message" required maxlength="2000"></textarea></div>
              <button class="btn btn-block" type="submit"><?= icon('megaphone') ?> Send announcement</button>
            </form>
          </div>
        </div>
      </div>

      <!-- Audit -->
      <div data-panel="audit" class="hidden">
        <div class="page-head"><div><h1>Audit log</h1><p>Logins, product changes, status changes, admin actions and payment callbacks.</p></div></div>
        <div class="card"><div class="table-wrap"><table class="table stack"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead><tbody id="audit"></tbody></table></div></div>
      </div>
    </div>
  </div>
</section>
