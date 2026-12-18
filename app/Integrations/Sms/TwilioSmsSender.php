<?php
declare(strict_types=1);

namespace App\Integrations\Sms;

use App\Config\Env;
use App\Integrations\HttpClient;

/** Adapter for Twilio Programmable SMS (SMS_MODE=twilio). Use Twilio test credentials for the prototype. */
final class TwilioSmsSender implements SmsSenderInterface
{
    public function send(string $to, string $message): void
    {
        $sid = (string) Env::get('TWILIO_SID');
        HttpClient::request('POST', "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", [
            'Authorization: Basic ' . base64_encode($sid . ':' . Env::get('TWILIO_TOKEN')),
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query(['To' => $to, 'From' => Env::get('TWILIO_FROM'), 'Body' => $message]));
    }
}
