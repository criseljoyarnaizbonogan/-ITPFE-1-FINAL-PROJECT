<?php
declare(strict_types=1);

namespace App\Integrations\Notifications;

/** Shared interface for in-app, email and SMS notification channels. */
interface NotificationChannelInterface
{
    public function deliver(array $user, ?int $orderId, string $type, string $title, string $message): void;
}
