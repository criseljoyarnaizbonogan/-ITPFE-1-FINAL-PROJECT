<?php
declare(strict_types=1);

namespace App\Integrations\Payments;

/** STRUCTURAL PATTERN: Adapter target — every payment provider is wrapped behind this interface. */
interface PaymentGatewayInterface
{
    public function name(): string;

    /** @return array{reference:string, checkout_url:?string, status:string, payload:array} */
    public function createPaymentIntent(array $order): array;

    /** Verify a webhook/callback signature from the provider. */
    public function verifyWebhook(string $payload, ?string $signature): bool;
}
