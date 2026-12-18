<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\OrderService;

final class OrderController
{
    public function index(Request $r): never
    {
        $user = Auth::require($r);
        Response::json(OrderService::make()->list($user, $r->query));
    }

    public function show(Request $r): never
    {
        $user = Auth::require($r);
        $svc = OrderService::make();
        $order = $svc->row($r->intParam('id'));
        $svc->assertCanView($order, $user);
        Response::json($svc->detail((int) $order['id'], $user));
    }

    /** POST /checkout/quote — estimated subtotal and delivery fee before placing the order. */
    public function quote(Request $r): never
    {
        $user = Auth::require($r, ['customer']);
        Response::json(OrderService::make()->quote($user['id'], $r->all()));
    }

    /** POST /orders — place the pre-order(s) from the cart. */
    public function store(Request $r): never
    {
        $user = Auth::require($r, ['customer']);
        $orders = OrderService::make()->checkout($user, $r->all());
        Response::created($orders, count($orders) > 1 ? count($orders) . ' pre-orders placed (one per seller)' : 'Pre-order placed');
    }

    /** PATCH /orders/{id}/status — seller/admin (and customer for cancellation) via the state machine. */
    public function updateStatus(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin', 'customer']);
        $data = Validator::validate($r->all(), ['status' => 'required|string|max:40', 'note' => 'string|max:500']);
        Response::json(OrderService::make()->changeStatus($r->intParam('id'), $data['status'], $user, $data['note'] ?? null), 'Order status updated');
    }

    /** DELETE /orders/{id} — customer cancellation while still pending. */
    public function cancel(Request $r): never
    {
        $user = Auth::require($r, ['customer', 'admin']);
        $note = (string) ($r->input('note') ?? 'Cancelled by ' . $user['role']);
        Response::json(OrderService::make()->changeStatus($r->intParam('id'), 'cancelled', $user, $note), 'Order cancelled');
    }
}
