<?php
declare(strict_types=1);

namespace App\Patterns\Creational;

use App\Integrations\Payments\PaymentGatewayInterface;
use App\Integrations\Payments\PayMongoGateway;
use App\Integrations\Payments\SimulatedPaymentGateway;

/**
 * CREATIONAL PATTERN: Factory Method.
 * Callers ask for a gateway by mode (PAYMENT_MODE) and never construct providers directly.
 *   $gateway = PaymentGatewayFactory::make(Env::get('PAYMENT_MODE'));
 */
final class PaymentGatewayFactory
{
    public static function make(?string $mode): PaymentGatewayInterface
    {
        return match ($mode) {
            'paymongo' => new PayMongoGateway(),
            default => new SimulatedPaymentGateway(),
        };
    }
}
