<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral\Observers;

use App\Config\Database;
use App\Patterns\Behavioral\OrderObserver;
use App\Patterns\Behavioral\OrderStatusChanged;

final class StatusHistoryObserver implements OrderObserver
{
    public function handle(OrderStatusChanged $event): void
    {
        Database::connection()->prepare(
            'INSERT INTO order_status_history (order_id, changed_by, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)'
        )->execute([$event->order['id'], $event->actorId, $event->oldStatus, $event->newStatus, $event->note]);
    }
}
