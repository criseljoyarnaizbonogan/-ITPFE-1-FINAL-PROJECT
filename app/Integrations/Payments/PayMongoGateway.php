<?php
declare(strict_types=1);

namespace App\Integrations\Payments;

use App\Config\Env;
use App\Integrations\HttpClient;

/**
 * Adapter for PayMongo Checkout Sessions (TEST MODE ONLY).
 * Enabled with PAYMENT_MODE=paymongo and a sk_test_ key in PAYMENT_SECRET.
 * Not active by default; the documentation must state it is test-mode only.
 */
final class PayMongoGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'paymongo';
    }

    public function createPaymentIntent(array $order): array
    {
        $secret = (string) Env::get('PAYMENT_SECRET', '');
        if (!str_starts_with($secret, 'sk_test_')) {
            throw new \RuntimeException('PayMongo is only allowed with a test secret key (sk_test_...)');
        }
        $body = json_encode(['data' => ['attributes' => [
            'line_items' => [[
                'name' => 'IsdaDiretso order ' . $order['order_number'],
                'amount' => (int) round($order['total_amount'] * 100),
                'currency' => 'PHP',
                'quantity' => 1,
            ]],
            'payment_method_types' => ['gcash', 'card'],
            'reference_number' => $order['order_number'],
            'success_url' => rtrim((string) Env::get('APP_URL', ''), '/') . '/orders/' . $order['id'],
        ]]]);
        $res = HttpClient::request('POST', 'https://api.paymongo.com/v1/checkout_sessions', [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($secret . ':'),
        ], $body);
        $data = $res['json']['data'] ?? [];
        return [
            'reference' => (string) ($data['id'] ?? ''),
            'checkout_url' => $data['attributes']['checkout_url'] ?? null,
            'status' => 'pending',
            'payload' => ['provider_id' => $data['id'] ?? null],
        ];
    }

    public function verifyWebhook(string $payload, ?string $signature): bool
    {
        // PayMongo header format: t=timestamp,te=test_signature,li=live_signature
        $secret = (string) Env::get('PAYMONGO_WEBHOOK_SECRET', '');
        if ($secret === '' || $signature === null) {
            return false;
        }
        parse_str(str_replace(',', '&', $signature), $parts);
        $expected = hash_hmac('sha256', ($parts['t'] ?? '') . '.' . $payload, $secret);
        return isset($parts['te']) && hash_equals($expected, (string) $parts['te']);
    }
}
