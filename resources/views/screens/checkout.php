<?php /* Screen 5 — Shopping cart and checkout */ ?>
<section class="page">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= url('/catalog') ?>">Seafood</a> <?= icon('chevron-right') ?> <span>Cart &amp; checkout</span></nav>
    <div class="page-head"><div><h1>Cart &amp; checkout</h1><p>Review your pre-order, pick a schedule and confirm.</p></div></div>

    <div id="cart-empty" class="card hidden"></div>

    <form id="checkout-form" class="checkout-layout hidden" novalidate>
      <div class="grid">
        <div class="card">
          <div class="card-head"><div class="checkout-step"><span class="n">1</span><h3>Your pre-order</h3></div><a class="btn btn-ghost btn-sm" href="<?= url('/catalog') ?>"><?= icon('plus') ?> Add more</a></div>
          <div class="card-body" style="padding-top:4px" id="cart-items"></div>
        </div>

        <div class="card">
          <div class="card-head"><div class="checkout-step"><span class="n">2</span><h3>Delivery or pickup</h3></div></div>
          <div class="card-body">
            <div class="form-alert hidden" data-form-alert></div>
            <div class="field">
              <div class="option-cards">
                <label class="option-card"><input type="radio" name="fulfillment_type" value="delivery" checked><span class="oc-icon"><?= icon('truck') ?></span><div><strong>Home delivery</strong><span>A rider brings it in an iced cooler</span></div></label>
                <label class="option-card"><input type="radio" name="fulfillment_type" value="pickup"><span class="oc-icon"><?= icon('store') ?></span><div><strong>Pickup</strong><span>Collect from the seller, no fee</span></div></label>
              </div>
            </div>
            <div class="form-grid">
              <div class="field"><label for="c-date">Preferred date <span class="req">*</span></label><input class="input" type="date" id="c-date" name="preferred_date" required><span class="hint" id="date-hint"></span></div>
              <div class="field"><label for="c-phone">Contact number <span class="req">*</span></label><input class="input" type="tel" id="c-phone" name="contact_phone" required minlength="7" maxlength="20"></div>
            </div>
            <div class="field">
              <span class="label">Preferred time slot <span class="req">*</span></span>
              <div class="slot-grid" id="slots"></div>
            </div>

            <div id="delivery-fields">
              <div class="field">
                <label for="c-address">Delivery address <span class="req">*</span></label>
                <textarea class="textarea" id="c-address" name="address" rows="2" placeholder="House no., street, purok, barangay, city"></textarea>
              </div>
              <div class="field">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                  <span class="label">Pin your location <span class="muted small">(used to compute the delivery fee)</span></span>
                  <button class="btn btn-sm btn-outline" type="button" id="find-address"><?= icon('search') ?> Find address on map</button>
                </div>
                <div class="map" id="checkout-map"></div>
                <span class="hint">Drag the pin or tap the map to set the exact drop-off point.</span>
                <input type="hidden" name="latitude"><input type="hidden" name="longitude">
              </div>
            </div>
            <div id="pickup-info" class="form-alert info hidden"></div>
          </div>
        </div>

        <div class="card">
          <div class="card-head"><div class="checkout-step"><span class="n">3</span><h3>Payment &amp; notes</h3></div></div>
          <div class="card-body">
            <div class="field">
              <div class="option-cards" id="payment-options">
                <label class="option-card" data-pay="cash_on_delivery"><input type="radio" name="payment_method" value="cash_on_delivery" checked><span class="oc-icon"><?= icon('money') ?></span><div><strong>Cash on delivery</strong><span>Pay the rider when it arrives</span></div></label>
                <label class="option-card hidden" data-pay="cash_pickup"><input type="radio" name="payment_method" value="cash_pickup"><span class="oc-icon"><?= icon('money') ?></span><div><strong>Cash on pickup</strong><span>Pay the seller at pickup</span></div></label>
                <label class="option-card" data-pay="simulated_gateway"><input type="radio" name="payment_method" value="simulated_gateway"><span class="oc-icon"><?= icon('card') ?></span><div><strong>Online payment</strong><span>GCash / card (test mode, no real charge)</span></div></label>
              </div>
            </div>
            <div class="field"><label for="c-notes">Special instructions</label><textarea class="textarea" id="c-notes" name="special_instructions" maxlength="1000" placeholder="e.g. Please clean and slice the fish, gate is blue, call when near"></textarea></div>
          </div>
        </div>
      </div>

      <aside class="summary card">
        <div class="card-head"><h3>Order summary</h3></div>
        <div class="card-body">
          <div id="summary-lines"></div>
          <div class="summary-row"><span>Subtotal</span><span id="sum-subtotal">—</span></div>
          <div class="summary-row"><span>Delivery fee</span><span id="sum-fee">—</span></div>
          <div class="summary-row total"><span>Estimated total</span><span id="sum-total">—</span></div>
          <p class="small muted" id="fee-rule"></p>
          <button class="btn btn-accent btn-lg btn-block" type="submit" id="place-order"><?= icon('check') ?> Place pre-order</button>
          <p class="small muted" style="margin-top:12px;text-align:center"><?= icon('shield') ?> Quantity is reserved for you once the order is placed. Sellers confirm availability.</p>
        </div>
      </aside>
    </form>
  </div>
</section>
