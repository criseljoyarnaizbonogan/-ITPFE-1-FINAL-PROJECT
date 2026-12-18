<?php
declare(strict_types=1);

namespace App\Integrations\Notifications;

use App\Config\Database;

/** Always enabled: stores the notification in the notifications table (shown in screen 10). */
final class InternalNotificationChannel implements NotificationChannelInterface
{
    public function deliver(array $user, ?int $orderId, string $type, string $title, string $message): void
    {
        Database::connection()->prepare(
            'INSERT INTO notifications (user_id, order_id, notification_type, title, message) VALUES (?, ?, ?, ?, ?)'
        )->execute([$user['id'], $orderId, $type, $title, $message]);
    }
}
