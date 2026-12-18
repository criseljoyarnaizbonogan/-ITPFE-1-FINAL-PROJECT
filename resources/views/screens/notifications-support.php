<?php /* Screen 10 — Notifications and support center */ ?>
<section class="page">
  <div class="container">
    <div class="page-head"><div><h1>Notifications &amp; support</h1><p>Order updates, reminders and announcements, plus help when you need it.</p></div></div>
    <div class="notif-layout">
      <div>
        <?php if ($user): ?>
        <div class="card">
          <div class="card-head">
            <div class="segmented" id="notif-tabs">
              <button class="active" data-f="">All</button><button data-f="unread">Unread <span id="unread-n"></span></button><button data-f="orders">Orders</button><button data-f="announcements">Announcements</button>
            </div>
            <button class="btn btn-ghost btn-sm" id="mark-all"><?= icon('check') ?> Mark all as read</button>
          </div>
          <div id="notifications"><?= str_repeat('<div class="skeleton" style="height:70px;margin:12px"></div>', 3) ?></div>
        </div>
        <div class="card" style="margin-top:20px">
          <div class="card-head"><h3>My support requests</h3></div>
          <div id="my-requests"></div>
        </div>
        <?php else: ?>
        <div class="card card-pad"><h3>Order notifications</h3><p class="muted">Log in to see your order confirmations, delivery reminders and announcements.</p><a class="btn" href="<?= url('/login?next=' . rawurlencode(url('/notifications'))) ?>">Log in</a></div>
        <?php endif; ?>

        <div class="card" style="margin-top:20px">
          <div class="card-head"><h3>Frequently asked questions</h3></div>
          <div class="card-body faq">
            <details open><summary>How does pre-ordering work?</summary><p>Sellers post the seafood they expect to catch with a date and quantity. You reserve your share before the pre-order deadline. The quantity is held for you, and the seller confirms once the catch comes in.</p></details>
            <details><summary>What happens if the catch is smaller than expected?</summary><p>Weather and sea conditions affect supply. If the seller cannot fulfil your order they reject it with a reason, the reservation is released, and any online test payment is marked refunded. You are notified right away.</p></details>
            <details><summary>Can I cancel my order?</summary><p>Yes, while the order is still <strong>Pending</strong>, open it from My Orders and tap “Cancel order”. Once the seller has confirmed, contact support with your order number.</p></details>
            <details><summary>How is the delivery fee computed?</summary><p>The fee depends on the distance between the seller and your pinned location (a base fee plus a per-kilometer rate) and is shown before you place the order. Pickup is free.</p></details>
            <details><summary>Which payment methods are available?</summary><p>Cash on delivery, cash on pickup, or online payment. Online payment currently runs in <strong>test mode</strong>, so no real money is charged.</p></details>
            <details><summary>How do I become a seller?</summary><p>Sign up and choose “Sell my catch”. You can prepare listings immediately; they appear in the catalog after an administrator verifies your account.</p></details>
          </div>
        </div>
      </div>

      <aside class="grid">
        <div class="card" id="support-form">
          <div class="card-head"><h3>Contact support</h3></div>
          <div class="card-body">
            <?php if ($user): ?>
            <form id="support" novalidate>
              <div class="form-alert hidden" data-form-alert></div>
              <div class="field"><label for="s-order">Related order (optional)</label><select class="select" id="s-order" name="order_number"><option value="">Not about a specific order</option></select></div>
              <div class="field"><label for="s-subject">Subject <span class="req">*</span></label><input class="input" id="s-subject" name="subject" required minlength="3" maxlength="180" placeholder="e.g. Rider has not arrived"></div>
              <div class="field"><label for="s-msg">Message <span class="req">*</span></label><textarea class="textarea" id="s-msg" name="message" required minlength="10" maxlength="3000" placeholder="Tell us what happened"></textarea></div>
              <button class="btn btn-block" type="submit"><?= icon('send') ?> Submit concern</button>
            </form>
            <div id="ref-result" class="hidden"></div>
            <?php else: ?>
              <p class="muted">Log in to submit a concern and receive a reference number.</p>
              <a class="btn btn-block" href="<?= url('/login?next=' . rawurlencode(url('/support'))) ?>">Log in to contact support</a>
            <?php endif; ?>
          </div>
        </div>
        <div class="card card-pad">
          <h3>Customer service</h3>
          <div class="contact-list" id="contact-list"><div><?= icon('clock') ?> Loading…</div></div>
        </div>
      </aside>
    </div>
  </div>
</section>
