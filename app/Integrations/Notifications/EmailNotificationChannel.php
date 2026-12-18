<?php
declare(strict_types=1);

namespace App\Integrations\Notifications;

use App\Integrations\Email\EmailSenderInterface;

final class EmailNotificationChannel implements NotificationChannelInterface
{
    public function __construct(private readonly EmailSenderInterface $sender)
    {
    }

    public function deliver(array $user, ?int $orderId, string $type, string $title, string $message): void
    {
        $this->sender->send($user['email'], '[IsdaDiretso] ' . $title, "Hi {$user['full_name']},\n\n$message\n\n— IsdaDiretso");
    }
}
