<?php
declare(strict_types=1);

namespace App\Patterns\Creational;

use App\Core\HttpException;

/**
 * CREATIONAL PATTERN: Builder.
 * Assembles a validated order (header + item snapshots + totals) step by step from checkout data
 * before OrderService persists it inside a transaction.
 */
final class OrderBuilder
{
    private array $header = [];
    private array $items = [];
    private float $deliveryFee = 0.0;

    public static function forCustomer(int $customerId): self
    {
        $b = new self();
        $b->header['customer_id'] = $customerId;
        return $b;
    }

    public function fulfillment(string $type, string $date, ?string $timeStart, ?string $timeEnd): self
    {
        $this->header += ['fulfillment_type' => $type, 'preferred_date' => $date, 'preferred_time_start' => $timeStart, 'preferred_time_end' => $timeEnd];
        return $this;
    }

    public function instructions(?string $text): self
    {
        $this->header['special_instructions'] = $text ?: null;
        return $this;
    }

    public function addItem(array $product, int $availabilityId, float $quantity): self
    {
        $this->items[] = [
            'product_id' => (int) $product['id'],
            'availability_id' => $availabilityId,
            'seller_id' => (int) $product['seller_id'],
            'product_name_snapshot' => $product['name'],
            'unit_price' => (float) $product['price'],
            'quantity' => $quantity,
            'subtotal' => round((float) $product['price'] * $quantity, 2),
        ];
        return $this;
    }

    public function deliveryFee(float $fee): self
    {
        $this->deliveryFee = $fee;
        return $this;
    }

    public function subtotal(): float
    {
        return round(array_sum(array_column($this->items, 'subtotal')), 2);
    }

    /** @return array{header: array, items: array} */
    public function build(): array
    {
        if (!$this->items) {
            throw HttpException::validation(['cart' => 'Your cart is empty']);
        }
        if (empty($this->header['fulfillment_type']) || empty($this->header['preferred_date'])) {
            throw HttpException::validation(['fulfillment_type' => 'Choose delivery or pickup and a preferred date']);
        }
        $subtotal = $this->subtotal();
        $header = $this->header + [
            'order_number' => 'ID-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'subtotal' => $subtotal,
            'delivery_fee' => $this->deliveryFee,
            'total_amount' => round($subtotal + $this->deliveryFee, 2),
            'status' => 'pending',
        ];
        return ['header' => $header, 'items' => $this->items];
    }
}
