<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral\Observers;

use App\Config\Database;
use App\Patterns\Behavioral\OrderObserver;
use App\Patterns\Behavioral\OrderStatusChanged;
use App\Services\NotificationService;

final class SellerNotificationObserver implements OrderObserver
{
    public function handle(OrderStatusChanged $event): void
    {
        if (!in_array($event->newStatus, ['pending', 'cancelled', 'completed'], true)) {
            return;
        }
        $stmt = Database::connection()->prepare('SELECT DISTINCT seller_id FROM order_items WHERE order_id = ?');
        $stmt->execute([$event->order['id']]);
        $num = $event->order['order_number'];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $sellerId) {
            if ((int) $sellerId === $event->actorId) {
                continue;
            }
            [$type, $title, $msg] = match ($event->newStatus) {
                'pending' => ['new_order', "New pre-order $num", sprintf('A customer pre-ordered for %s (%s). Please confirm or reject.', $event->order['preferred_date'], $event->order['fulfillment_type'])],
                'cancelled' => ['order_cancelled', "Order $num cancelled", 'The reserved quantity was released back to your availability.'],
                'completed' => ['order_completed', "Order $num completed", 'The order was completed.'],
            };
            NotificationService::notify((int) $sellerId, (int) $event->order['id'], $type, $title, $msg, false);
        }
    }
}
