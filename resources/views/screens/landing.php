<?php /* Screen 1 — Landing page */ ?>
<section class="hero">
  <div class="container">
    <div>
      <span class="eyebrow"><?= icon('wave') ?> Direct from local fisherfolk</span>
      <h1>Fresh catch, <em>pre-ordered</em> straight from the boat.</h1>
      <p class="lead">IsdaDiretso connects you with local fisherfolk and seafood sellers. See what's coming in, reserve your seafood ahead of time, and choose home delivery or pickup.</p>
      <div class="hero-actions">
        <a class="btn btn-accent btn-lg" href="<?= url('/catalog') ?>"><?= icon('fish') ?> Browse Seafood</a>
        <a class="btn btn-light btn-lg btn-outline" style="--b:#fff;color:#fff" href="<?= url('/register?role=seller') ?>"><?= icon('store') ?> Become a Seller</a>
      </div>
      <?php if (!$user): ?>
        <div class="auth-links">Already have an account? <a href="<?= url('/login') ?>">Log in</a> · New here? <a href="<?= url('/register') ?>">Create an account</a></div>
      <?php endif; ?>
      <div class="hero-stats" id="hero-stats">
        <div><strong data-stat="products">—</strong><span>seafood listings</span></div>
        <div><strong data-stat="sellers">—</strong><span>local sellers</span></div>
        <div><strong data-stat="categories">—</strong><span>categories</span></div>
      </div>
    </div>
    <div class="hero-art"><img src="<?= asset('assets/img/hero.svg') ?>" alt="Fishing boat with fresh fish and order confirmations"></div>
  </div>
  <svg class="hero-wave" viewBox="0 0 1440 90" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 50c120 25 240 38 360 32s240-32 360-40 240 8 360 24 240 24 360 16v8H0z"/><path fill="currentColor" d="M0 60c160 20 320 30 480 22s320-34 480-34 320 26 480 30v12H0z"/></svg>
</section>

<section class="section">
  <div class="container">
    <div class="section-head">
      <div><div class="kicker">This week's catch</div><h2>Featured seafood</h2><p>Available for pre-order from verified local sellers.</p></div>
      <a class="btn btn-outline" href="<?= url('/catalog') ?>">View all seafood <?= icon('chevron-right') ?></a>
    </div>
    <div class="product-grid" id="featured"><?php for ($i = 0; $i < 4; $i++): ?><div class="skeleton" style="height:340px"></div><?php endfor; ?></div>
  </div>
</section>

<section class="section" style="background:#fff;border-block:1px solid var(--line)">
  <div class="container">
    <div class="section-head"><div><div class="kicker">How it works</div><h2>From boat to your table in four steps</h2></div></div>
    <div class="steps">
      <div class="step"><div class="step-icon"><?= icon('search') ?></div><h3>Browse the catch</h3><p>See seafood, prices per kilo or pack, and the date it will be available.</p></div>
      <div class="step"><div class="step-icon"><?= icon('cart') ?></div><h3>Pre-order</h3><p>Reserve the quantity you need before the seller's pre-order deadline.</p></div>
      <div class="step"><div class="step-icon"><?= icon('calendar') ?></div><h3>Pick a schedule</h3><p>Choose home delivery or pickup, and a preferred date and time slot.</p></div>
      <div class="step"><div class="step-icon"><?= icon('bell') ?></div><h3>Track &amp; receive</h3><p>Get updates as the seller confirms, prepares and sends out your order.</p></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head"><div><div class="kicker">Delivery &amp; pickup</div><h2>Get your seafood your way</h2></div></div>
    <div class="fulfil-grid">
      <div class="fulfil"><div class="ic ic blue"><?= icon('truck') ?></div><div><h3>Home delivery</h3><p>Riders bring your order in an iced cooler. The fee depends on distance, and you see it before you place the order.</p></div></div>
      <div class="fulfil"><div class="ic ic teal"><?= icon('store') ?></div><div><h3>Pickup at the seller</h3><p>No delivery fee. Collect at the fish port or the seller's stall during your chosen time slot.</p></div></div>
      <div class="fulfil"><div class="ic ic coral"><?= icon('clock') ?></div><div><h3>Time slots</h3><p>Morning to early evening slots, from 6:00 AM. Weather advisories help riders plan safely.</p></div></div>
    </div>
  </div>
</section>

<section class="section" style="padding-top:10px">
  <div class="container">
    <div class="seller-cta">
      <div>
        <div class="kicker" style="color:#bff3ee">For fisherfolk &amp; sellers</div>
        <h2>Sell your catch before you even dock.</h2>
        <p>List what you expect to catch, set your price and pre-order deadline, and receive organized orders. No more scattered texts and notebooks.</p>
        <ul>
          <li><?= icon('check-circle') ?> Manage listings, supply and pre-order deadlines</li>
          <li><?= icon('check-circle') ?> Confirm, prepare and track every order in one place</li>
          <li><?= icon('check-circle') ?> See your sales summary and best sellers</li>
        </ul>
        <a class="btn btn-accent btn-lg" href="<?= url('/register?role=seller') ?>">Become a Seller</a>
      </div>
      <img src="<?= asset('assets/img/seller.svg') ?>" alt="">
    </div>
  </div>
</section>
