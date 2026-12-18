<?php /* Screen 8 — Delivery personnel dashboard */ ?>
<section class="page">
  <div class="container">
    <div class="page-head">
      <div><h1>My deliveries</h1><p>Assigned deliveries, customer details and status updates.</p></div>
      <div style="display:flex;gap:8px;align-items:center">
        <label class="small muted" for="rider-status">My status</label>
        <select class="select" id="rider-status" style="width:auto"><option value="available">Available</option><option value="busy">Busy</option><option value="offline">Offline</option></select>
      </div>
    </div>

    <div class="stat-grid" id="rider-stats"><?= str_repeat('<div class="skeleton" style="height:86px"></div>', 4) ?></div>
    <div id="weather" style="margin-bottom:20px"></div>

    <div class="chip-row" id="delivery-filter">
      <button class="chip active" data-f="active">To deliver</button>
      <button class="chip" data-f="today">Today</button>
      <button class="chip" data-f="delivered">Completed</button>
      <button class="chip" data-f="failed">Failed attempts</button>
      <button class="chip" data-f="all">All</button>
    </div>
    <div class="delivery-grid" id="deliveries"><?= str_repeat('<div class="skeleton" style="height:260px"></div>', 2) ?></div>
  </div>
</section>
