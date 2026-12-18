<?php
declare(strict_types=1);

namespace App\Integrations\Email;

/** Default (MAIL_MODE=internal/log): writes the email to storage/logs/mail.log instead of sending it. */
final class LogEmailSender implements EmailSenderInterface
{
    public function send(string $to, string $subject, string $text): void
    {
        $line = sprintf("[%s] TO:%s | %s | %s\n", date('c'), $to, $subject, str_replace("\n", ' ', $text));
        @file_put_contents(BASE_PATH . '/storage/logs/mail.log', $line, FILE_APPEND);
    }
}
