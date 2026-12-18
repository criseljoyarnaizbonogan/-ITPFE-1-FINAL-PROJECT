<?php /* Screen 2 — Consumer registration and login */ $isSellerSignup = ($_GET['role'] ?? '') === 'seller'; ?>
<div class="auth-wrap">
  <aside class="auth-side">
    <h2>Seafood straight from the people who catch it.</h2>
    <p>One account lets you pre-order the day's catch, choose delivery or pickup, and follow your order until it reaches you.</p>
    <ul>
      <li><?= icon('check-circle') ?> Reserve seafood before it sells out</li>
      <li><?= icon('check-circle') ?> Clear prices, fees and schedules</li>
      <li><?= icon('check-circle') ?> Track every step of your order</li>
    </ul>
    <img src="<?= asset('assets/img/hero.svg') ?>" alt="">
  </aside>

  <div class="auth-main">
    <div class="auth-card">
      <div class="segmented" role="tablist">
        <button type="button" role="tab" data-tab="login" class="<?= $mode === 'login' ? 'active' : '' ?>">Log in</button>
        <button type="button" role="tab" data-tab="register" class="<?= $mode === 'register' ? 'active' : '' ?>">Create account</button>
      </div>

      <!-- Login -->
      <form id="login-form" class="<?= $mode === 'login' ? '' : 'hidden' ?>" novalidate>
        <h1 style="font-size:1.6rem">Welcome back</h1>
        <p class="muted">Log in with your email address or mobile number.</p>
        <div class="form-alert hidden" data-form-alert></div>
        <div class="field">
          <label for="l-id">Email or mobile number <span class="req">*</span></label>
          <div class="input-icon"><?= icon('user') ?><input class="input" id="l-id" name="identifier" required autocomplete="username" placeholder="you@example.com or 0917…"></div>
        </div>
        <div class="field">
          <label for="l-pw">Password <span class="req">*</span></label>
          <div class="input-icon"><?= icon('key') ?><input class="input" id="l-pw" type="password" name="password" required autocomplete="current-password" placeholder="Your password"></div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
          <label class="check"><input type="checkbox" name="remember"> Remember me for 30 days</label>
          <a href="<?= url('/support') ?>" class="small">Forgot password?</a>
        </div>
        <button class="btn btn-block btn-lg" type="submit">Log in</button>
        <p class="small muted" style="text-align:center;margin-top:14px">No account yet? <a href="#" data-tab="register">Create one</a></p>
        <div class="demo-accounts">
          <strong>Demo accounts</strong> <span class="muted">(password: Password123!)</span><br>
          <button type="button" class="btn btn-sm btn-outline" data-demo="ana@isdadiretso.test">Customer</button>
          <button type="button" class="btn btn-sm btn-outline" data-demo="ramon@isdadiretso.test">Seller</button>
          <button type="button" class="btn btn-sm btn-outline" data-demo="jun@isdadiretso.test">Delivery</button>
          <button type="button" class="btn btn-sm btn-outline" data-demo="admin@isdadiretso.test">Admin</button>
        </div>
      </form>

      <!-- Register -->
      <form id="register-form" class="<?= $mode === 'register' ? '' : 'hidden' ?>" novalidate>
        <h1 style="font-size:1.6rem" data-reg-title><?= $isSellerSignup ? 'Become a seller' : 'Create your account' ?></h1>
        <p class="muted">Fields marked <span class="req">*</span> are required.</p>
        <div class="form-alert hidden" data-form-alert></div>
        <div class="field">
          <span class="label">I want to</span>
          <div class="option-cards">
            <label class="option-card"><input type="radio" name="role" value="customer" <?= $isSellerSignup ? '' : 'checked' ?>><span class="oc-icon"><?= icon('cart') ?></span><div><strong>Buy seafood</strong><span>Consumer account</span></div></label>
            <label class="option-card"><input type="radio" name="role" value="seller" <?= $isSellerSignup ? 'checked' : '' ?>><span class="oc-icon"><?= icon('store') ?></span><div><strong>Sell my catch</strong><span>Fisherfolk / seller</span></div></label>
          </div>
        </div>
        <div class="form-grid">
          <div class="field span-2"><label for="r-name">Full name <span class="req">*</span></label><input class="input" id="r-name" name="full_name" required minlength="2" maxlength="150" autocomplete="name"></div>
          <div class="field seller-only span-2 <?= $isSellerSignup ? '' : 'hidden' ?>"><label for="r-biz">Business or fisherfolk group name <span class="req">*</span></label><input class="input" id="r-biz" name="business_name" maxlength="150" placeholder="e.g. Mang Ramon's Catch"></div>
          <div class="field"><label for="r-email">Email address <span class="req">*</span></label><input class="input" id="r-email" type="email" name="email" required autocomplete="email"></div>
          <div class="field"><label for="r-phone">Contact number <span class="req">*</span></label><input class="input" id="r-phone" type="tel" name="phone" required minlength="7" maxlength="20" placeholder="0917 123 4567" autocomplete="tel"></div>
          <div class="field span-2"><label for="r-addr"><span data-addr-label><?= $isSellerSignup ? 'Pickup / landing site address' : 'Delivery address' ?></span> <span class="req">*</span></label><textarea class="textarea" id="r-addr" name="address" rows="2" required placeholder="House no., street, purok, barangay, city"></textarea></div>
          <div class="field"><label for="r-pw">Password <span class="req">*</span></label><input class="input" id="r-pw" type="password" name="password" required minlength="8" autocomplete="new-password"><span class="hint">At least 8 characters with letters and numbers.</span></div>
          <div class="field"><label for="r-pw2">Confirm password <span class="req">*</span></label><input class="input" id="r-pw2" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        </div>
        <label class="check" style="margin-bottom:16px"><input type="checkbox" name="terms" required> I agree to share my contact details with sellers and riders for my orders.</label>
        <button class="btn btn-block btn-lg" type="submit">Create account</button>
        <p class="small muted" style="text-align:center;margin-top:14px">Already registered? <a href="#" data-tab="login">Log in</a></p>
      </form>
    </div>
  </div>
</div>
