<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

use App\Patterns\Behavioral\Observers\AuditLogObserver;
use App\Patterns\Behavioral\Observers\CustomerNotificationObserver;
use App\Patterns\Behavioral\Observers\SellerNotificationObserver;
use App\Patterns\Behavioral\Observers\StatusHistoryObserver;

/**
 * BEHAVIORAL PATTERN: Observer — subject/publisher.
 * OrderService publishes OrderStatusChanged; each observer reacts independently:
 *  - StatusHistoryObserver writes order_status_history (the tracking timeline)
 *  - CustomerNotificationObserver notifies the customer (in-app + email/SMS channels)
 *  - SellerNotificationObserver notifies the seller about new/cancelled orders
 *  - AuditLogObserver appends an audit_logs record
 */
final class OrderEventDispatcher
{
    /** @var OrderObserver[] */
    private array $observers = [];

    public function attach(OrderObserver $observer): void
    {
        $this->observers[] = $observer;
    }

    public function publish(OrderStatusChanged $event): void
    {
        foreach ($this->observers as $observer) {
            $observer->handle($event);
        }
    }

    public static function default(): self
    {
        $d = new self();
        $d->attach(new StatusHistoryObserver());
        $d->attach(new CustomerNotificationObserver());
        $d->attach(new SellerNotificationObserver());
        $d->attach(new AuditLogObserver());
        return $d;
    }
}
