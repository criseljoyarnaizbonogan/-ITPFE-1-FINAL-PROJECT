<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\CartService;

final class CartController
{
    public function show(Request $r): never
    {
        Response::json((new CartService())->get(Auth::require($r, ['customer'])['id']));
    }

    public function add(Request $r): never
    {
        $cart = (new CartService())->add(Auth::require($r, ['customer'])['id'], $r->all());
        Response::created($cart, 'Added to cart');
    }

    public function update(Request $r): never
    {
        Response::json((new CartService())->update(Auth::require($r, ['customer'])['id'], $r->intParam('id'), $r->all()), 'Cart updated');
    }

    public function remove(Request $r): never
    {
        Response::json((new CartService())->remove(Auth::require($r, ['customer'])['id'], $r->intParam('id')), 'Item removed');
    }
}
