<?php
declare(strict_types=1);

namespace App\Integrations\Sms;

/** Default (SMS_MODE=internal/log): records SMS text in storage/logs/sms.log; nothing is sent or charged. */
final class LogSmsSender implements SmsSenderInterface
{
    public function send(string $to, string $message): void
    {
        @file_put_contents(BASE_PATH . '/storage/logs/sms.log', sprintf("[%s] TO:%s | %s\n", date('c'), $to, $message), FILE_APPEND);
    }
}
