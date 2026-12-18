<?php
declare(strict_types=1);

namespace App\Integrations\Email;

use App\Config\Env;
use App\Integrations\HttpClient;

/** Adapter for the SendGrid v3 Mail Send API (MAIL_MODE=sendgrid, SENDGRID_API_KEY, MAIL_FROM). */
final class SendGridEmailSender implements EmailSenderInterface
{
    public function send(string $to, string $subject, string $text): void
    {
        HttpClient::request('POST', 'https://api.sendgrid.com/v3/mail/send', [
            'Content-Type: application/json',
            'Authorization: Bearer ' . Env::get('SENDGRID_API_KEY'),
        ], json_encode([
            'personalizations' => [['to' => [['email' => $to]]]],
            'from' => ['email' => Env::get('MAIL_FROM', 'no-reply@isdadiretso.test'), 'name' => 'IsdaDiretso'],
            'subject' => $subject,
            'content' => [['type' => 'text/plain', 'value' => $text]],
        ]));
    }
}
