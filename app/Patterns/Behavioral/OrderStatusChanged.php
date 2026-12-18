<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

/** Event published whenever an order changes state (including creation). */
final class OrderStatusChanged
{
    public function __construct(
        public readonly array $order,
        public readonly ?string $oldStatus,
        public readonly string $newStatus,
        public readonly ?int $actorId,
        public readonly ?string $note = null
    ) {
    }
}
