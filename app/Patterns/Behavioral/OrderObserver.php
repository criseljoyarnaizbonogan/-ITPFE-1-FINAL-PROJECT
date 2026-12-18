<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

/** BEHAVIORAL PATTERN: Observer — subscriber contract. */
interface OrderObserver
{
    public function handle(OrderStatusChanged $event): void;
}
