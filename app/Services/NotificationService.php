<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Patterns\Creational\NotificationFactory;

final class NotificationService
{
    /** Sends a notification through every configured channel. External failures never break the order flow. */
    public static function notify(int $userId, ?int $orderId, string $type, string $title, string $message, bool $sms = false): void
    {
        $user = Auth::find($userId);
        if (!$user) {
            return;
        }
        foreach (NotificationFactory::channels($sms) as $channel) {
            try {
                $channel->deliver($user, $orderId, $type, $title, $message);
            } catch (\Throwable $e) {
                error_log('Notification channel ' . $channel::class . ' failed: ' . $e->getMessage());
            }
        }
    }
}
