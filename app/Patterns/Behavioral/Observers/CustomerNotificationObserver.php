<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral\Observers;

use App\Patterns\Behavioral\OrderObserver;
use App\Patterns\Behavioral\OrderStateMachine;
use App\Patterns\Behavioral\OrderStatusChanged;
use App\Services\NotificationService;

final class CustomerNotificationObserver implements OrderObserver
{
    public function handle(OrderStatusChanged $event): void
    {
        $o = $event->order;
        $num = $o['order_number'];
        [$type, $title, $message] = match ($event->newStatus) {
            'pending' => ['order_placed', "Pre-order $num received", sprintf('We received your pre-order for %s. The seller will confirm availability soon.', $o['preferred_date'])],
            'seller_confirmed' => ['order_confirmed', "Order $num confirmed", 'The seller confirmed your pre-order.'],
            'seller_rejected' => ['order_rejected', "Order $num was not accepted", 'The seller could not fulfil this pre-order.' . ($event->note ? ' Reason: ' . $event->note : '')],
            'preparing' => ['order_status', "Order $num is being prepared", 'Your seafood is being cleaned and packed.'],
            'ready_for_pickup' => $o['fulfillment_type'] === 'pickup'
                ? ['pickup_reminder', "Order $num is ready for pickup", sprintf('Please pick up your order on %s.', $o['preferred_date'])]
                : ['order_status', "Order $num is packed", 'Your order is packed and waiting for the rider.'],
            'out_for_delivery' => ['out_for_delivery', "Order $num is out for delivery", 'Your rider is on the way.'],
            'completed' => ['order_completed', "Order $num completed", 'Thank you for buying directly from local fisherfolk!'],
            'cancelled' => ['order_cancelled', "Order $num cancelled", 'This order was cancelled.' . ($event->note ? ' Note: ' . $event->note : '')],
            default => ['order_status', "Order $num updated", 'Status: ' . (OrderStateMachine::LABELS[$event->newStatus] ?? $event->newStatus)],
        };
        // SMS only for time-sensitive events, as described in the proposal (section 7.4).
        $sms = in_array($event->newStatus, ['seller_confirmed', 'out_for_delivery', 'ready_for_pickup', 'cancelled'], true);
        NotificationService::notify((int) $o['customer_id'], (int) $o['id'], $type, $title, $message, $sms);
    }
}
