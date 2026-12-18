<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Config\Env;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Integrations\Payments\SimulatedPaymentGateway;
use App\Patterns\Creational\PaymentGatewayFactory;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\OrderService;

/**
 * Payment-status support (proposal 7.2). Default PAYMENT_MODE=simulated: no real funds are processed.
 */
final class PaymentController
{
    private function payment(int $orderId, array $user): array
    {
        $svc = OrderService::make();
        $order = $svc->row($orderId);
        $svc->assertCanView($order, $user);
        $s = Database::connection()->prepare('SELECT * FROM payments WHERE order_id = ?');
        $s->execute([$orderId]);
        $p = $s->fetch() ?: throw HttpException::notFound('Payment record not found');
        return [$order, $p];
    }

    /** POST /payments/{orderId}/intent — create a payment reference through the configured gateway. */
    public function intent(Request $r): never
    {
        $user = Auth::require($r, ['customer']);
        [$order, $p] = $this->payment($r->intParam('orderId'), $user);
        if (!in_array($p['method'], ['simulated_gateway', 'online_gateway'], true)) {
            throw new HttpException(422, 'This order is paid in cash on ' . ($order['fulfillment_type'] === 'pickup' ? 'pickup' : 'delivery'));
        }
        if ($p['status'] === 'paid') {
            throw new HttpException(409, 'This order is already paid');
        }
        if (in_array($order['status'], ['cancelled', 'seller_rejected'], true)) {
            throw new HttpException(409, 'This order is closed');
        }
        $gateway = PaymentGatewayFactory::make(Env::get('PAYMENT_MODE', 'simulated'));
        try {
            $intent = $gateway->createPaymentIntent($order);
        } catch (\Throwable $e) {
            error_log('Payment intent failed: ' . $e->getMessage());
            throw new HttpException(502, 'The payment provider is unavailable right now. Please try again or choose cash.');
        }
        Database::connection()->prepare("UPDATE payments SET gateway = ?, reference_number = ?, status = 'pending', provider_payload = ? WHERE id = ?")
            ->execute([$gateway->name(), $intent['reference'], json_encode($intent['payload']), $p['id']]);
        AuditLogger::log($user['id'], 'payment.intent_created', 'payment', (int) $p['id'], ['gateway' => $gateway->name(), 'reference' => $intent['reference']]);
        Response::created(['reference' => $intent['reference'], 'checkout_url' => $intent['checkout_url'], 'gateway' => $gateway->name(), 'amount' => (float) $p['amount']], 'Payment reference created');
    }

    /** POST /payments/{orderId}/simulate — test-mode button: produces a signed webhook and processes it. */
    public function simulate(Request $r): never
    {
        if (Env::get('PAYMENT_MODE', 'simulated') !== 'simulated') {
            throw HttpException::forbidden('Simulation is only available in simulated payment mode');
        }
        $user = Auth::require($r, ['customer']);
        [, $p] = $this->payment($r->intParam('orderId'), $user);
        $data = Validator::validate($r->all(), ['outcome' => 'required|in:paid,failed']);
        if (!$p['reference_number']) {
            throw new HttpException(409, 'Create a payment reference first');
        }
        $payload = json_encode(['reference' => $p['reference_number'], 'status' => $data['outcome'], 'amount' => (float) $p['amount']]);
        $gateway = new SimulatedPaymentGateway();
        if (!$gateway->verifyWebhook($payload, SimulatedPaymentGateway::sign($payload))) {
            throw new HttpException(500, 'Signature check failed');
        }
        Response::json($this->apply($p['reference_number'], $data['outcome'], json_decode($payload, true)), $data['outcome'] === 'paid' ? 'Test payment successful' : 'Test payment failed');
    }

    /** POST /payments/webhook — provider callback; signature is verified before anything is changed. */
    public function webhook(Request $r): never
    {
        $raw = file_get_contents('php://input') ?: '';
        $gateway = PaymentGatewayFactory::make(Env::get('PAYMENT_MODE', 'simulated'));
        $sig = $r->header('X-Signature') ?? $r->header('Paymongo-Signature');
        if (!$gateway->verifyWebhook($raw, $sig)) {
            AuditLogger::log(null, 'payment.webhook_rejected', 'payment', null, ['reason' => 'bad signature']);
            throw new HttpException(401, 'Invalid webhook signature');
        }
        $body = json_decode($raw, true) ?: [];
        // Simulated payload {reference,status}; PayMongo payload data.attributes.data.attributes...
        $ref = $body['reference'] ?? ($body['data']['attributes']['data']['id'] ?? null);
        $type = $body['data']['attributes']['type'] ?? null;
        $status = $body['status'] ?? ($type === 'checkout_session.payment.paid' ? 'paid' : ($type === 'payment.failed' ? 'failed' : null));
        if (!$ref || !in_array($status, ['paid', 'failed'], true)) {
            throw HttpException::validation(['payload' => 'Unrecognised webhook payload']);
        }
        Response::json($this->apply((string) $ref, $status, $body), 'Webhook processed');
    }

    private function apply(string $reference, string $status, array $payload): array
    {
        $db = Database::connection();
        $s = $db->prepare('SELECT p.*, o.customer_id, o.order_number FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.reference_number = ?');
        $s->execute([$reference]);
        $p = $s->fetch() ?: throw HttpException::notFound('Unknown payment reference');
        if ($p['status'] === 'paid') {
            return ['reference' => $reference, 'status' => 'paid', 'idempotent' => true];
        }
        $db->prepare('UPDATE payments SET status = ?, paid_at = IF(? = "paid", NOW(), NULL), provider_payload = ? WHERE id = ?')
            ->execute([$status, $status, json_encode($payload), $p['id']]);
        NotificationService::notify((int) $p['customer_id'], (int) $p['order_id'], 'payment',
            $status === 'paid' ? "Payment received for {$p['order_number']}" : "Payment failed for {$p['order_number']}",
            $status === 'paid' ? sprintf('We recorded your payment of ₱%s (ref %s).', number_format((float) $p['amount'], 2), $reference) : 'Your payment did not go through. You can try again from the order page.');
        AuditLogger::log(null, 'payment.' . $status, 'payment', (int) $p['id'], ['reference' => $reference]);
        return ['reference' => $reference, 'status' => $status, 'order_id' => (int) $p['order_id']];
    }
}
