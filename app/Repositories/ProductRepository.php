<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** PDO repository for products. Every query uses prepared statements. */
final class ProductRepository implements ProductRepositoryInterface
{
    private const UPDATABLE = ['category_id', 'name', 'description', 'price', 'unit', 'image_path', 'min_order_qty', 'max_order_qty', 'fulfillment_options', 'status'];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Filters: search, category_id, min_price, max_price, available_on, seller_id,
     * availability (available|sold_out|upcoming), fulfillment (delivery|pickup), status, sort, limit, offset.
     */
    public function search(array $filters): array
    {
        $where = [];
        $args = [];

        $status = $filters['status'] ?? 'active';
        if ($status !== 'any') {
            $where[] = 'p.status = ?';
            $args[] = $status;
        }
        if (!empty($filters['search'])) {
            $where[] = '(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR sp.business_name LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            array_push($args, $like, $like, $like, $like);
        }
        foreach (['category_id' => 'p.category_id', 'seller_id' => 'p.seller_id'] as $key => $col) {
            if (!empty($filters[$key])) {
                $where[] = "$col = ?";
                $args[] = (int) $filters[$key];
            }
        }
        if (isset($filters['min_price']) && $filters['min_price'] !== '') {
            $where[] = 'p.price >= ?';
            $args[] = (float) $filters['min_price'];
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '') {
            $where[] = 'p.price <= ?';
            $args[] = (float) $filters['max_price'];
        }
        if (!empty($filters['fulfillment'])) {
            $where[] = "p.fulfillment_options IN ('both', ?)";
            $args[] = $filters['fulfillment'];
        }
        if (!empty($filters['available_on'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_availability a2 WHERE a2.product_id = p.id AND a2.available_date = ?
                         AND a2.quantity_available - a2.quantity_reserved > 0)';
            $args[] = $filters['available_on'];
        }
        $availability = $filters['availability'] ?? null;
        if ($availability === 'available') {
            $where[] = 'nx.next_date IS NOT NULL';
        } elseif ($availability === 'sold_out') {
            $where[] = 'nx.next_date IS NULL';
        } elseif ($availability === 'upcoming') {
            $where[] = 'nx.next_date > CURDATE() + INTERVAL 1 DAY';
        }

        $order = match ($filters['sort'] ?? 'availability') {
            'price_asc' => 'p.price ASC',
            'price_desc' => 'p.price DESC',
            'newest' => 'p.created_at DESC',
            'name' => 'p.name ASC',
            default => 'nx.next_date IS NULL, nx.next_date ASC, p.name ASC',
        };
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 48)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $sql = $this->baseSelect() . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY $order LIMIT $limit OFFSET $offset";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($args);
        return array_map([$this, 'cast'], $stmt->fetchAll());
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE p.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->cast($row) : null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products (seller_id, category_id, name, description, price, unit, image_path, min_order_qty, max_order_qty, fulfillment_options, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['seller_id'], $data['category_id'], $data['name'], $data['description'] ?? null, $data['price'],
            $data['unit'] ?? 'kg', $data['image_path'] ?? null, $data['min_order_qty'] ?? 1, $data['max_order_qty'] ?? null,
            $data['fulfillment_options'] ?? 'both', $data['status'] ?? 'pending_review',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $sets = [];
        $args = [];
        foreach (self::UPDATABLE as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "$col = ?";
                $args[] = $data[$col];
            }
        }
        if (!$sets) {
            return;
        }
        $args[] = $id;
        $this->db->prepare('UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
    }

    public function archive(int $id): void
    {
        // Products in order history are archived, never hard-deleted.
        $this->db->prepare("UPDATE products SET status = 'archived' WHERE id = ?")->execute([$id]);
    }

    private function baseSelect(): string
    {
        return "SELECT p.*, c.name AS category_name, u.full_name AS seller_name, sp.business_name AS seller_business,
                       sp.verification_status AS seller_verification, u.address AS seller_address,
                       nx.next_date, nx.next_remaining, nx.next_deadline, nx.next_availability_id,
                       (SELECT COALESCE(SUM(a3.quantity_available - a3.quantity_reserved), 0) FROM product_availability a3
                         WHERE a3.product_id = p.id AND a3.available_date >= CURDATE()) AS total_remaining,
                       (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.product_id = p.id AND r.status = 'visible') AS avg_rating
                  FROM products p
                  JOIN categories c ON c.id = p.category_id
                  JOIN users u ON u.id = p.seller_id
             LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id
             LEFT JOIN (
                    SELECT a.product_id, a.id AS next_availability_id, a.available_date AS next_date,
                           a.quantity_available - a.quantity_reserved AS next_remaining, a.preorder_deadline AS next_deadline
                      FROM product_availability a
                     WHERE a.id = (SELECT a1.id FROM product_availability a1
                                    WHERE a1.product_id = a.product_id AND a1.available_date >= CURDATE()
                                      AND a1.quantity_available - a1.quantity_reserved > 0
                                      AND (a1.preorder_deadline IS NULL OR a1.preorder_deadline > NOW())
                                 ORDER BY a1.available_date ASC LIMIT 1)
                  ) nx ON nx.product_id = p.id";
    }

    private function cast(array $row): array
    {
        foreach (['id', 'seller_id', 'category_id', 'next_availability_id'] as $k) {
            $row[$k] = $row[$k] === null ? null : (int) $row[$k];
        }
        foreach (['price', 'min_order_qty', 'max_order_qty', 'next_remaining', 'total_remaining', 'avg_rating'] as $k) {
            $row[$k] = $row[$k] === null ? null : (float) $row[$k];
        }
        $row['availability_status'] = $row['next_date'] === null ? 'sold_out' : 'available';
        return $row;
    }
}
