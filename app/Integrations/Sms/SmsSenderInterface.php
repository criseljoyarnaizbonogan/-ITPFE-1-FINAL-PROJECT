<?php
declare(strict_types=1);

namespace App\Integrations\Sms;

/** STRUCTURAL PATTERN: Adapter target for SMS providers. */
interface SmsSenderInterface
{
    public function send(string $to, string $message): void;
}
