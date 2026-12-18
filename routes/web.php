<?php
declare(strict_types=1);

/**
 * The ten core screens from the proposal (section 9.1).
 * Each screen is rendered server-side; data is loaded from /api/v1 with fetch().
 *
 * @var App\Core\Router $router
 */

use App\Core\View;

$router->get('/', fn ($r) => View::screen('landing', 'Fresh seafood, direct from fisherfolk'));
$router->get('/login', fn ($r) => View::screen('auth', 'Log in', guestOnly: true, data: ['mode' => 'login']));
$router->get('/register', fn ($r) => View::screen('auth', 'Create an account', guestOnly: true, data: ['mode' => 'register']));
$router->get('/catalog', fn ($r) => View::screen('catalog', 'Browse seafood'));
$router->get('/products/{id}', fn ($r) => View::screen('product-details', 'Product details', data: ['productId' => $r->intParam('id')]));
$router->get('/cart', fn ($r) => View::screen('checkout', 'Cart & checkout', roles: ['customer']));
$router->get('/orders', fn ($r) => View::screen('order-tracking', 'My orders', roles: ['customer', 'admin', 'seller', 'delivery'], data: ['orderId' => null]));
$router->get('/orders/{id}', fn ($r) => View::screen('order-tracking', 'Track order', roles: ['customer', 'admin', 'seller', 'delivery'], data: ['orderId' => $r->intParam('id')]));
$router->get('/seller', fn ($r) => View::screen('seller-dashboard', 'Seller dashboard', roles: ['seller']));
$router->get('/delivery', fn ($r) => View::screen('delivery-dashboard', 'Delivery dashboard', roles: ['delivery']));
$router->get('/admin', fn ($r) => View::screen('admin-dashboard', 'Administrator dashboard', roles: ['admin']));
$router->get('/notifications', fn ($r) => View::screen('notifications-support', 'Notifications & support', roles: ['customer', 'seller', 'delivery', 'admin']));
$router->get('/support', fn ($r) => View::screen('notifications-support', 'Notifications & support', data: ['tab' => 'support']));
$router->get('/logout', function ($r) {
    App\Core\Auth::logout();
    View::redirect('/');
});
