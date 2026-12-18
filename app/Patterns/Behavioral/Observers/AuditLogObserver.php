<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral\Observers;

use App\Patterns\Behavioral\OrderObserver;
use App\Patterns\Behavioral\OrderStatusChanged;
use App\Services\AuditLogger;

final class AuditLogObserver implements OrderObserver
{
    public function handle(OrderStatusChanged $event): void
    {
        AuditLogger::log(
            $event->actorId,
            $event->oldStatus === null ? 'order.created' : 'order.status_changed',
            'order',
            (int) $event->order['id'],
            ['order_number' => $event->order['order_number'], 'from' => $event->oldStatus, 'to' => $event->newStatus]
        );
    }
}
