<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use App\Core\HttpException;
use App\Core\Validator;
use PDO;

final class CartService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function cartId(int $customerId): int
    {
        $stmt = $this->db->prepare('SELECT id, status FROM carts WHERE customer_id = ?');
        $stmt->execute([$customerId]);
        $cart = $stmt->fetch();
        if ($cart) {
            if ($cart['status'] !== 'active') {
                $this->db->prepare("UPDATE carts SET status = 'active' WHERE id = ?")->execute([$cart['id']]);
            }
            return (int) $cart['id'];
        }
        $this->db->prepare('INSERT INTO carts (customer_id) VALUES (?)')->execute([$customerId]);
        return (int) $this->db->lastInsertId();
    }

    public function get(int $customerId): array
    {
        $cartId = $this->cartId($customerId);
        $stmt = $this->db->prepare(
            "SELECT ci.id, ci.product_id, ci.availability_id, ci.quantity, p.price AS unit_price, p.name, p.unit, p.image_path,
                    p.min_order_qty, p.max_order_qty, p.status AS product_status, p.fulfillment_options, p.seller_id,
                    COALESCE(sp.business_name, u.full_name) AS seller_name,
                    a.available_date, a.preorder_deadline, (a.quantity_available - a.quantity_reserved) AS remaining
               FROM cart_items ci
               JOIN products p ON p.id = ci.product_id
               JOIN users u ON u.id = p.seller_id
          LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id
               JOIN product_availability a ON a.id = ci.availability_id
              WHERE ci.cart_id = ?
           ORDER BY seller_name, p.name"
        );
        $stmt->execute([$cartId]);
        $items = [];
        $subtotal = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $row['id'] = (int) $row['id'];
            $row['product_id'] = (int) $row['product_id'];
            $row['availability_id'] = (int) $row['availability_id'];
            $row['seller_id'] = (int) $row['seller_id'];
            foreach (['quantity', 'unit_price', 'min_order_qty', 'max_order_qty', 'remaining'] as $k) {
                $row[$k] = $row[$k] === null ? null : (float) $row[$k];
            }
            $row['subtotal'] = round($row['unit_price'] * $row['quantity'], 2);
            $row['issues'] = $this->issues($row);
            $subtotal += $row['subtotal'];
            $items[] = $row;
        }
        return [
            'cart_id' => $cartId,
            'items' => $items,
            'item_count' => count($items),
            'subtotal' => round($subtotal, 2),
            'seller_count' => count(array_unique(array_column($items, 'seller_id'))),
        ];
    }

    public function add(int $customerId, array $input): array
    {
        $data = Validator::validate($input, [
            'product_id' => 'required|integer',
            'availability_id' => 'required|integer',
            'quantity' => 'required|numeric|gt:0',
        ]);
        $row = $this->loadAvailability((int) $data['product_id'], (int) $data['availability_id']);
        $cartId = $this->cartId($customerId);

        $stmt = $this->db->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? AND availability_id = ?');
        $stmt->execute([$cartId, $data['product_id'], $data['availability_id']]);
        $existing = $stmt->fetch();
        $qty = round((float) $data['quantity'] + ($existing ? (float) $existing['quantity'] : 0), 2);
        $this->assertQuantity($row, $qty);

        if ($existing) {
            $this->db->prepare('UPDATE cart_items SET quantity = ?, unit_price = ? WHERE id = ?')->execute([$qty, $row['price'], $existing['id']]);
        } else {
            $this->db->prepare('INSERT INTO cart_items (cart_id, product_id, availability_id, quantity, unit_price) VALUES (?, ?, ?, ?, ?)')
                ->execute([$cartId, $data['product_id'], $data['availability_id'], $qty, $row['price']]);
        }
        return $this->get($customerId);
    }

    public function update(int $customerId, int $itemId, array $input): array
    {
        $data = Validator::validate($input, ['quantity' => 'required|numeric|gt:0']);
        $item = $this->ownedItem($customerId, $itemId);
        $row = $this->loadAvailability((int) $item['product_id'], (int) $item['availability_id']);
        $this->assertQuantity($row, round((float) $data['quantity'], 2));
        $this->db->prepare('UPDATE cart_items SET quantity = ?, unit_price = ? WHERE id = ?')
            ->execute([round((float) $data['quantity'], 2), $row['price'], $itemId]);
        return $this->get($customerId);
    }

    public function remove(int $customerId, int $itemId): array
    {
        $this->ownedItem($customerId, $itemId);
        $this->db->prepare('DELETE FROM cart_items WHERE id = ?')->execute([$itemId]);
        return $this->get($customerId);
    }

    public function clear(int $cartId): void
    {
        $this->db->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([$cartId]);
    }

    private function ownedItem(int $customerId, int $itemId): array
    {
        $stmt = $this->db->prepare('SELECT ci.* FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE ci.id = ? AND c.customer_id = ?');
        $stmt->execute([$itemId, $customerId]);
        return $stmt->fetch() ?: throw HttpException::notFound('Cart item not found');
    }

    private function loadAvailability(int $productId, int $availabilityId): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, a.available_date, a.preorder_deadline, (a.quantity_available - a.quantity_reserved) AS remaining
               FROM products p JOIN product_availability a ON a.product_id = p.id
              WHERE p.id = ? AND a.id = ?'
        );
        $stmt->execute([$productId, $availabilityId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw HttpException::notFound('Product availability not found');
        }
        if ($row['status'] !== 'active') {
            throw new HttpException(422, 'This product is not available for pre-order', ['product_id' => 'Product is not active']);
        }
        if ($row['available_date'] < date('Y-m-d')) {
            throw new HttpException(422, 'This availability date has already passed', ['availability_id' => 'Date has passed']);
        }
        if ($row['preorder_deadline'] !== null && strtotime($row['preorder_deadline']) <= time()) {
            throw new HttpException(422, 'The pre-order deadline for this date has passed', ['availability_id' => 'Pre-order deadline passed']);
        }
        return $row;
    }

    private function assertQuantity(array $row, float $qty): void
    {
        $unit = $row['unit'];
        if ($qty < (float) $row['min_order_qty']) {
            throw new HttpException(422, "Minimum order is {$row['min_order_qty']} $unit", ['quantity' => "Minimum is {$row['min_order_qty']} $unit"]);
        }
        if ($row['max_order_qty'] !== null && $qty > (float) $row['max_order_qty']) {
            throw new HttpException(422, "Maximum order is {$row['max_order_qty']} $unit", ['quantity' => "Maximum is {$row['max_order_qty']} $unit"]);
        }
        if ($qty > (float) $row['remaining']) {
            throw new HttpException(422, "Only {$row['remaining']} $unit left for {$row['available_date']}", ['quantity' => 'Not enough supply for this date']);
        }
    }

    private function issues(array $row): array
    {
        $issues = [];
        if ($row['product_status'] !== 'active') {
            $issues[] = 'No longer available';
        }
        if ($row['available_date'] < date('Y-m-d') || ($row['preorder_deadline'] && strtotime($row['preorder_deadline']) <= time())) {
            $issues[] = 'Pre-order deadline passed';
        }
        if ($row['quantity'] > $row['remaining']) {
            $issues[] = "Only {$row['remaining']} {$row['unit']} left";
        }
        return $issues;
    }
}
