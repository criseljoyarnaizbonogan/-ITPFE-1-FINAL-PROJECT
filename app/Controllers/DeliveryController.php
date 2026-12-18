<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\DeliveryService;

final class DeliveryController
{
    public function index(Request $r): never
    {
        $user = Auth::require($r, ['delivery', 'admin']);
        Response::json((new DeliveryService())->list($user, $r->query));
    }

    public function personnel(Request $r): never
    {
        Auth::require($r, ['admin']);
        Response::json((new DeliveryService())->personnel());
    }

    public function assign(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        Response::json((new DeliveryService())->assign($r->intParam('id'), $r->all(), $admin), 'Rider assigned');
    }

    public function update(Request $r): never
    {
        $user = Auth::require($r, ['delivery', 'admin']);
        Response::json((new DeliveryService())->update($r->intParam('id'), $r->all(), $user), 'Delivery updated');
    }

    public function destroy(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        Response::json((new DeliveryService())->unassign($r->intParam('id'), $admin), 'Rider un-assigned');
    }
}
