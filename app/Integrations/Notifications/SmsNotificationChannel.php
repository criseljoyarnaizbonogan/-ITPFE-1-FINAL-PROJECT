<?php
declare(strict_types=1);

namespace App\Integrations\Notifications;

use App\Integrations\Sms\SmsSenderInterface;

final class SmsNotificationChannel implements NotificationChannelInterface
{
    public function __construct(private readonly SmsSenderInterface $sender)
    {
    }

    public function deliver(array $user, ?int $orderId, string $type, string $title, string $message): void
    {
        if (!empty($user['phone'])) {
            $this->sender->send($user['phone'], 'IsdaDiretso: ' . $title . '. ' . $message);
        }
    }
}
