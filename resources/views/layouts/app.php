<?php
/** @var string $screen @var string $title @var ?array $user */
use App\Core\Csrf;
use App\Core\View;

require BASE_PATH . '/resources/views/partials/helpers.php';
$user = $user ?? null;
$role = $user['role'] ?? 'guest';
$path = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(View::$baseUrl)), '/');
$nav = match ($role) {
    'customer' => [['/', 'Home'], ['/catalog', 'Browse Seafood'], ['/orders', 'My Orders'], ['/notifications', 'Help & Updates']],
    'seller' => [['/seller', 'Dashboard'], ['/catalog', 'Catalog'], ['/orders', 'Orders'], ['/notifications', 'Notifications']],
    'delivery' => [['/delivery', 'My Deliveries'], ['/notifications', 'Notifications']],
    'admin' => [['/admin', 'Dashboard'], ['/catalog', 'Catalog'], ['/orders', 'All Orders'], ['/notifications', 'Notifications']],
    default => [['/', 'Home'], ['/catalog', 'Browse Seafood'], ['/register?role=seller', 'Become a Seller'], ['/support', 'Help']],
};
$isActive = fn ($href) => ($href === '/' ? $path === '/' : str_starts_with($path, strtok($href, '?')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
  <meta name="description" content="IsdaDiretso connects local fisherfolk directly with consumers for seafood pre-ordering, pickup and delivery.">
  <meta name="theme-color" content="#0b3b5c">
  <title><?= e($title) ?> · IsdaDiretso</title>
  <link rel="icon" href="<?= asset('assets/img/logo.svg') ?>" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
  <?php if (in_array($screen, ['checkout', 'delivery-dashboard', 'order-tracking', 'admin-dashboard'], true)): ?>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="screen-<?= e($screen) ?> role-<?= e($role) ?>" data-screen="<?= e($screen) ?>">
<?php require BASE_PATH . '/resources/views/partials/icons.php'; ?>
<a class="sr-only" href="#main">Skip to content</a>

<header class="site-header">
  <div class="container">
    <a class="brand" href="<?= url('/') ?>" aria-label="IsdaDiretso home">
      <img src="<?= asset('assets/img/logo.svg') ?>" alt="">
      <span>Isda<b>Diretso</b></span>
    </a>
    <nav class="main-nav" id="main-nav" aria-label="Main">
      <?php foreach ($nav as [$href, $label]): ?>
        <a href="<?= url($href) ?>" class="<?= $isActive($href) ? 'active' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="header-actions">
      <?php if ($user): ?>
        <?php if ($role === 'customer'): ?>
          <a class="icon-btn" href="<?= url('/cart') ?>" aria-label="Cart"><?= icon('cart') ?><span class="badge-dot hidden" data-cart-count></span></a>
        <?php endif; ?>
        <a class="icon-btn" href="<?= url('/notifications') ?>" aria-label="Notifications"><?= icon('bell') ?><span class="badge-dot hidden" data-notif-count></span></a>
        <div class="user-menu">
          <button class="user-chip" type="button" data-dropdown="user-dd" aria-haspopup="true">
            <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
            <span class="who"><strong><?= e(explode(' ', $user['full_name'])[0]) ?></strong><small><?= e($role === 'delivery' ? 'Delivery rider' : $role) ?></small></span>
          </button>
          <div class="dropdown" id="user-dd" role="menu">
            <div style="padding:10px 12px"><strong><?= e($user['full_name']) ?></strong><br><small class="muted"><?= e($user['email']) ?></small></div>
            <hr>
            <button type="button" data-action="open-profile"><?= icon('user') ?> My profile</button>
            <?php if ($role === 'customer'): ?><a href="<?= url('/orders') ?>"><?= icon('clipboard') ?> Order history</a><?php endif; ?>
            <a href="<?= url('/notifications') ?>"><?= icon('bell') ?> Notifications</a>
            <a href="<?= url('/support') ?>"><?= icon('help') ?> Help &amp; support</a>
            <hr>
            <button type="button" data-action="logout"><?= icon('logout') ?> Log out</button>
          </div>
        </div>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('/login') ?>">Log in</a>
        <a class="btn btn-sm" href="<?= url('/register') ?>">Sign up</a>
      <?php endif; ?>
      <button class="icon-btn menu-toggle" type="button" aria-label="Menu" aria-controls="main-nav" data-action="toggle-nav"><?= icon('menu') ?></button>
    </div>
  </div>
</header>

<main id="main">
  <?php require BASE_PATH . '/resources/views/screens/' . $screen . '.php'; ?>
</main>

<footer class="site-footer">
  <div class="container">
    <div class="cols">
      <div>
        <div class="brand"><img src="<?= asset('assets/img/logo.svg') ?>" alt="" width="34" height="34"><span>Isda<b>Diretso</b></span></div>
        <p>A fisherfolk-to-consumer seafood pre-ordering and delivery platform. Fresh catch, fair prices, direct from the source.</p>
      </div>
      <div><h4>Shop</h4><a href="<?= url('/catalog') ?>">Browse seafood</a><a href="<?= url('/cart') ?>">Cart &amp; checkout</a><a href="<?= url('/orders') ?>">Track orders</a></div>
      <div><h4>Sell</h4><a href="<?= url('/register?role=seller') ?>">Become a seller</a><a href="<?= url('/seller') ?>">Seller dashboard</a><a href="<?= url('/delivery') ?>">Rider dashboard</a></div>
      <div><h4>Help</h4><a href="<?= url('/support') ?>">FAQs</a><a href="<?= url('/support') ?>#support-form">Contact support</a></div>
    </div>
    <div class="bottom"><span>© <?= date('Y') ?> IsdaDiretso · Capstone project</span><span>Payments run in simulated mode. No real funds are processed.</span></div>
  </div>
</footer>

<div class="modal-backdrop" id="modal-root" aria-hidden="true"></div>
<div class="toasts" id="toasts" aria-live="polite"></div>

<script>
  window.ISDA = <?= json_encode([
      'base' => View::$baseUrl,
      'assets' => View::$assetUrl,
      'user' => $user ? array_intersect_key($user, array_flip(['id', 'full_name', 'email', 'phone', 'address', 'role', 'latitude', 'longitude'])) : null,
      'page' => array_filter(['productId' => $productId ?? null, 'orderId' => $orderId ?? null, 'mode' => $mode ?? null, 'tab' => $tab ?? null], fn ($v) => $v !== null),
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php if (in_array($screen, ['checkout', 'delivery-dashboard', 'order-tracking', 'admin-dashboard'], true)): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<?php endif; ?>
<script src="<?= asset('assets/js/app.js') ?>"></script>
<?php if (is_file(BASE_PATH . '/public/assets/js/screens/' . $screen . '.js')): ?>
<script src="<?= asset('assets/js/screens/' . $screen . '.js') ?>"></script>
<?php endif; ?>
</body>
</html>
