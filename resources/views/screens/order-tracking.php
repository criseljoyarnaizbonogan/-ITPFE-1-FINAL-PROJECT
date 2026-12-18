<?php /* Screen 6 — Consumer order tracking (list + detail). Staff roles reuse it read-only with their actions. */ ?>
<section class="page">
  <div class="container">
    <?php if ($orderId): ?>
      <nav class="breadcrumb"><a href="<?= url('/orders') ?>">Orders</a> <?= icon('chevron-right') ?> <span id="crumb">Order</span></nav>
      <div id="order-root"><div class="skeleton" style="height:140px"></div><div class="skeleton" style="height:340px;margin-top:20px"></div></div>
    <?php else: ?>
      <div class="page-head">
        <div><h1><?= $user['role'] === 'customer' ? 'My orders' : 'Orders' ?></h1><p>Follow each pre-order from confirmation to delivery or pickup.</p></div>
        <?php if ($user['role'] === 'customer'): ?><a class="btn" href="<?= url('/catalog') ?>"><?= icon('plus') ?> New pre-order</a><?php endif; ?>
      </div>
      <div class="chip-row" id="order-filter">
        <button class="chip active" data-status="">All</button>
        <button class="chip" data-status="pending,seller_confirmed,preparing,ready_for_pickup,out_for_delivery">Active</button>
        <button class="chip" data-status="completed">Completed</button>
        <button class="chip" data-status="cancelled,seller_rejected">Cancelled</button>
      </div>
      <div class="card" id="order-list"><?= str_repeat('<div class="skeleton" style="height:72px;margin:12px"></div>', 3) ?></div>
    <?php endif; ?>
  </div>
</section>
