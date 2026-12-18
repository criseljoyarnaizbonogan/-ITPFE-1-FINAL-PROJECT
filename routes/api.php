<?php
declare(strict_types=1);

/**
 * REST API — all endpoints are prefixed with /api/v1 and return the JSON envelope
 * { success, data, message } or { success:false, message, errors }.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CategoryController;
use App\Controllers\DeliveryController;
use App\Controllers\IntegrationController;
use App\Controllers\NotificationController;
use App\Controllers\OrderController;
use App\Controllers\PaymentController;
use App\Controllers\ProductController;
use App\Controllers\SellerController;
use App\Controllers\SupportController;

$v = '/api/v1';
$auth = ['auth' => true];
$admin = ['roles' => ['admin']];

// Authentication
$router->post("$v/auth/register", [AuthController::class, 'register']);
$router->post("$v/auth/login", [AuthController::class, 'login']);
$router->post("$v/auth/logout", [AuthController::class, 'logout']);
$router->get("$v/auth/me", [AuthController::class, 'me'], $auth);
$router->patch("$v/auth/me", [AuthController::class, 'updateProfile'], $auth);
$router->post("$v/auth/api-tokens", [AuthController::class, 'createApiToken'], $auth);

// Categories
$router->get("$v/categories", [CategoryController::class, 'index']);
$router->post("$v/categories", [CategoryController::class, 'store'], $admin);
$router->patch("$v/categories/{id}", [CategoryController::class, 'update'], $admin);
$router->delete("$v/categories/{id}", [CategoryController::class, 'destroy'], $admin);

// Products and availability
$router->get("$v/products", [ProductController::class, 'index']);
$router->get("$v/products/{id}", [ProductController::class, 'show']);
$router->post("$v/products", [ProductController::class, 'store'], ['roles' => ['seller', 'admin']]);
$router->patch("$v/products/{id}", [ProductController::class, 'update'], ['roles' => ['seller', 'admin']]);
$router->delete("$v/products/{id}", [ProductController::class, 'destroy'], ['roles' => ['seller', 'admin']]);
$router->get("$v/products/{id}/availability", [ProductController::class, 'availability']);
$router->post("$v/products/{id}/availability", [ProductController::class, 'storeAvailability'], ['roles' => ['seller', 'admin']]);
$router->patch("$v/availability/{id}", [ProductController::class, 'updateAvailability'], ['roles' => ['seller', 'admin']]);
$router->delete("$v/availability/{id}", [ProductController::class, 'destroyAvailability'], ['roles' => ['seller', 'admin']]);

// Cart
$router->get("$v/cart", [CartController::class, 'show'], ['roles' => ['customer']]);
$router->post("$v/cart/items", [CartController::class, 'add'], ['roles' => ['customer']]);
$router->patch("$v/cart/items/{id}", [CartController::class, 'update'], ['roles' => ['customer']]);
$router->delete("$v/cart/items/{id}", [CartController::class, 'remove'], ['roles' => ['customer']]);

// Orders
$router->post("$v/checkout/quote", [OrderController::class, 'quote'], ['roles' => ['customer']]);
$router->get("$v/orders", [OrderController::class, 'index'], $auth);
$router->post("$v/orders", [OrderController::class, 'store'], ['roles' => ['customer']]);
$router->get("$v/orders/{id}", [OrderController::class, 'show'], $auth);
$router->patch("$v/orders/{id}/status", [OrderController::class, 'updateStatus'], ['roles' => ['seller', 'admin', 'customer']]);
$router->delete("$v/orders/{id}", [OrderController::class, 'cancel'], ['roles' => ['customer', 'admin']]);

// Delivery
$router->post("$v/orders/{id}/delivery", [DeliveryController::class, 'assign'], $admin);
$router->get("$v/deliveries", [DeliveryController::class, 'index'], ['roles' => ['delivery', 'admin']]);
$router->patch("$v/deliveries/{id}", [DeliveryController::class, 'update'], ['roles' => ['delivery', 'admin']]);
$router->delete("$v/deliveries/{id}", [DeliveryController::class, 'destroy'], $admin);
$router->get("$v/delivery-personnel", [DeliveryController::class, 'personnel'], $admin);

// Notifications
$router->get("$v/notifications", [NotificationController::class, 'index'], $auth);
$router->post("$v/notifications", [NotificationController::class, 'store'], $admin);
$router->patch("$v/notifications/read-all", [NotificationController::class, 'markAllRead'], $auth);
$router->patch("$v/notifications/{id}/read", [NotificationController::class, 'markRead'], $auth);
$router->delete("$v/notifications/{id}", [NotificationController::class, 'destroy'], $auth);

// Support
$router->get("$v/support-requests", [SupportController::class, 'index'], $auth);
$router->post("$v/support-requests", [SupportController::class, 'store'], $auth);
$router->patch("$v/support-requests/{id}", [SupportController::class, 'update'], $admin);

// Payments
$router->post("$v/payments/webhook", [PaymentController::class, 'webhook'], ['no_csrf' => true]);
$router->post("$v/payments/{orderId}/intent", [PaymentController::class, 'intent'], ['roles' => ['customer']]);
$router->post("$v/payments/{orderId}/simulate", [PaymentController::class, 'simulate'], ['roles' => ['customer']]);

// Dashboards and reports
$router->get("$v/seller/summary", [SellerController::class, 'summary'], ['roles' => ['seller']]);
$router->get("$v/admin/dashboard", [AdminController::class, 'dashboard'], $admin);
$router->get("$v/admin/users", [AdminController::class, 'users'], $admin);
$router->post("$v/admin/users", [AdminController::class, 'storeUser'], $admin);
$router->patch("$v/admin/users/{id}", [AdminController::class, 'updateUser'], $admin);
$router->delete("$v/admin/users/{id}", [AdminController::class, 'destroyUser'], $admin);
$router->get("$v/admin/reports/{type}", [AdminController::class, 'report'], $admin);
$router->get("$v/admin/audit-logs", [AdminController::class, 'auditLogs'], $admin);

// External API integrations (server-side adapters)
$router->get("$v/config", [IntegrationController::class, 'config']);
$router->get("$v/integrations/weather", [IntegrationController::class, 'weather'], $auth);
$router->get("$v/integrations/geocode", [IntegrationController::class, 'geocode'], $auth);
