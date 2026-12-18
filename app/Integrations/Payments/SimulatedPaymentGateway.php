<?php
declare(strict_types=1);

namespace App\Integrations\Payments;

use App\Config\Env;

/**
 * Prototype gateway: creates a reference number and lets the customer confirm a test payment.
 * No real money is processed (proposal section 7.2, "Prototype Approach").
 * Webhooks are signed with HMAC-SHA256 using PAYMENT_SECRET so the webhook flow can be demonstrated.
 */
final class SimulatedPaymentGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'simulated';
    }

    public function createPaymentIntent(array $order): array
    {
        $reference = 'SIM-' . strtoupper(bin2hex(random_bytes(5)));
        return [
            'reference' => $reference,
            'checkout_url' => null,
            'status' => 'pending',
            'payload' => ['mode' => 'simulated', 'amount' => (float) $order['total_amount'], 'currency' => 'PHP'],
        ];
    }

    public function verifyWebhook(string $payload, ?string $signature): bool
    {
        $secret = Env::get('PAYMENT_SECRET', 'local-simulated-secret');
        return $signature !== null && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }

    public static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, Env::get('PAYMENT_SECRET', 'local-simulated-secret'));
    }
}
