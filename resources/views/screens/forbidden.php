<section class="page"><div class="container"><div class="card empty">
  <img src="<?= asset('assets/img/empty.svg') ?>" alt="">
  <h2>This page is not available for your account</h2>
  <p>You are signed in as <strong><?= e($user['role']) ?></strong>. Go to your own dashboard instead.</p>
  <a class="btn" href="<?= url(App\Controllers\AuthController::home($user['role'])) ?>">Go to my dashboard</a>
</div></div></section>
