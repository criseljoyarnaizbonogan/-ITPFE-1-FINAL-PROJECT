<?php
declare(strict_types=1);

namespace App\Integrations\Email;

/** STRUCTURAL PATTERN: Adapter target for email providers. */
interface EmailSenderInterface
{
    public function send(string $to, string $subject, string $text): void;
}
