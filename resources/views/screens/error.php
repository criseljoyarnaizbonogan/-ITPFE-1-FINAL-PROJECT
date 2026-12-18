<section class="page"><div class="container"><div class="card empty">
  <img src="<?= asset('assets/img/empty.svg') ?>" alt="">
  <h2><?= e($title) ?></h2>
  <p><?= e($message ?? 'The page you are looking for does not exist.') ?></p>
  <a class="btn" href="<?= url('/') ?>">Back to home</a>
</div></div></section>
