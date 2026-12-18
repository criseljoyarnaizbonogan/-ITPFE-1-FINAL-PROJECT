<?php
declare(strict_types=1);

namespace App\Patterns\Creational;

use App\Config\Env;
use App\Integrations\Email\LogEmailSender;
use App\Integrations\Email\SendGridEmailSender;
use App\Integrations\Notifications\EmailNotificationChannel;
use App\Integrations\Notifications\InternalNotificationChannel;
use App\Integrations\Notifications\NotificationChannelInterface;
use App\Integrations\Notifications\SmsNotificationChannel;
use App\Integrations\Sms\LogSmsSender;
use App\Integrations\Sms\TwilioSmsSender;

/**
 * CREATIONAL PATTERN: Abstract Factory / Factory Method.
 * Builds the configured notification channels (in-app always; email and SMS according to MAIL_MODE / SMS_MODE).
 */
final class NotificationFactory
{
    /** @return NotificationChannelInterface[] */
    public static function channels(bool $includeSms): array
    {
        $channels = [new InternalNotificationChannel()];

        $channels[] = new EmailNotificationChannel(
            Env::get('MAIL_MODE') === 'sendgrid' && Env::get('SENDGRID_API_KEY') ? new SendGridEmailSender() : new LogEmailSender()
        );
        if ($includeSms) {
            $channels[] = new SmsNotificationChannel(
                Env::get('SMS_MODE') === 'twilio' && Env::get('TWILIO_SID') ? new TwilioSmsSender() : new LogSmsSender()
            );
        }
        return $channels;
    }
}
