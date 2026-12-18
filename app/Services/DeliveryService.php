<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use App\Core\HttpException;
use App\Core\Validator;
use App\Patterns\Behavioral\OrderEventDispatcher;
use PDO;

/** Delivery assignment (admin) and delivery status updates (assigned rider). */
final class DeliveryService
{
    /** delivery status => [next statuses] */
    private const FLOW = [
        'unassigned' => [],
        'assigned' => ['picked_up'],
        'picked_up' => ['out_for_delivery'],
        'out_for_delivery' => ['delivered', 'failed'],
        'failed' => ['out_for_delivery'],
        'delivered' => [],
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function list(array $user, array $filters): array
    {
        $where = [];
        $args = [];
        if ($user['role'] === 'delivery') {
            $where[] = 'dp.user_id = ?';
            $args[] = $user['id'];
        }
        if (!empty($filters['status'])) {
            $st = explode(',', (string) $filters['status']);
            $where[] = 'd.status IN (' . implode(',', array_fill(0, count($st), '?')) . ')';
            array_push($args, ...$st);
        }
        if (!empty($filters['id'])) {
            $where[] = 'd.id = ?';
            $args[] = (int) $filters['id'];
        }
        if (!empty($filters['date'])) {
            $where[] = 'd.scheduled_date = ?';
            $args[] = $filters['date'];
        }
        $sql = "SELECT d.*, o.order_number, o.status AS order_status, o.total_amount, o.special_instructions, o.preferred_date,
                       c.full_name AS customer_name, c.phone AS customer_phone,
                       ru.full_name AS rider_name, ru.phone AS rider_phone,
                       p.method AS payment_method, p.status AS payment_status,
                       (SELECT GROUP_CONCAT(CONCAT(TRIM(TRAILING '.00' FROM oi.quantity), ' × ', oi.product_name_snapshot) SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_summary,
                       (SELECT GROUP_CONCAT(DISTINCT CONCAT(COALESCE(sp.business_name, su.full_name), ' — ', su.address) SEPARATOR ' | ')
                          FROM order_items oi2 JOIN users su ON su.id = oi2.seller_id LEFT JOIN seller_profiles sp ON sp.user_id = su.id WHERE oi2.order_id = o.id) AS pickup_from
                  FROM delivery_details d
                  JOIN orders o ON o.id = d.order_id
                  JOIN users c ON c.id = o.customer_id
             LEFT JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id
             LEFT JOIN users ru ON ru.id = dp.user_id
             LEFT JOIN payments p ON p.order_id = o.id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY d.scheduled_date IS NULL, d.scheduled_date, d.scheduled_time_start, d.id DESC LIMIT 200';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($args);
        return array_map(function ($r) {
            $r['id'] = (int) $r['id'];
            $r['order_id'] = (int) $r['order_id'];
            $r['total_amount'] = (float) $r['total_amount'];
            $r['latitude'] = $r['latitude'] === null ? null : (float) $r['latitude'];
            $r['longitude'] = $r['longitude'] === null ? null : (float) $r['longitude'];
            $r['allowed_next'] = $this->nextFor($r);
            return $r;
        }, $stmt->fetchAll());
    }

    private function nextFor(array $d): array
    {
        $next = self::FLOW[$d['status']] ?? [];
        // A rider can only pick up once the seller has packed the order.
        if ($d['status'] === 'assigned' && $d['order_status'] !== 'ready_for_pickup') {
            return [];
        }
        if (in_array($d['order_status'], ['cancelled', 'seller_rejected', 'completed'], true)) {
            return [];
        }
        return $next;
    }

    public function personnel(): array
    {
        return $this->db->query(
            "SELECT dp.id, dp.user_id, u.full_name, u.phone, dp.vehicle_type, dp.availability_status, dp.service_area,
                    (SELECT COUNT(*) FROM delivery_details d WHERE d.assigned_personnel_id = dp.id AND d.status IN ('assigned','picked_up','out_for_delivery')) AS active_jobs
               FROM delivery_personnel dp JOIN users u ON u.id = dp.user_id WHERE u.account_status = 'active' ORDER BY u.full_name"
        )->fetchAll();
    }

    /** POST /orders/{id}/delivery — admin assigns (or re-assigns) a rider. */
    public function assign(int $orderId, array $input, array $admin): array
    {
        $data = Validator::validate($input, [
            'personnel_id' => 'required|integer',
            'scheduled_date' => 'date',
            'scheduled_time_start' => 'time',
            'scheduled_time_end' => 'time',
        ]);
        $d = $this->byOrder($orderId);
        if (in_array($d['status'], ['picked_up', 'out_for_delivery', 'delivered'], true)) {
            throw new HttpException(409, 'This delivery has already started and cannot be re-assigned');
        }
        $o = (new OrderService())->row($orderId);
        if (in_array($o['status'], ['cancelled', 'seller_rejected', 'completed'], true)) {
            throw new HttpException(409, 'Cannot assign a rider to a closed order');
        }
        $p = $this->db->prepare("SELECT dp.*, u.full_name FROM delivery_personnel dp JOIN users u ON u.id = dp.user_id WHERE dp.id = ? AND u.account_status = 'active'");
        $p->execute([$data['personnel_id']]);
        $rider = $p->fetch() ?: throw HttpException::validation(['personnel_id' => 'Select an active delivery rider']);

        $this->db->prepare(
            "UPDATE delivery_details SET assigned_personnel_id = ?, status = 'assigned',
                    scheduled_date = COALESCE(?, scheduled_date), scheduled_time_start = COALESCE(?, scheduled_time_start), scheduled_time_end = COALESCE(?, scheduled_time_end)
              WHERE id = ?"
        )->execute([$rider['id'], $data['scheduled_date'] ?? null, $data['scheduled_time_start'] ?? null, $data['scheduled_time_end'] ?? null, $d['id']]);

        NotificationService::notify((int) $rider['user_id'], $orderId, 'delivery_assigned', "New delivery: {$o['order_number']}",
            sprintf('You are assigned to deliver %s on %s (%s-%s).', $o['order_number'], $data['scheduled_date'] ?? $d['scheduled_date'],
                substr((string) ($data['scheduled_time_start'] ?? $d['scheduled_time_start']), 0, 5), substr((string) ($data['scheduled_time_end'] ?? $d['scheduled_time_end']), 0, 5)), true);
        AuditLogger::log($admin['id'], 'delivery.assigned', 'delivery', (int) $d['id'], ['order' => $o['order_number'], 'rider' => $rider['full_name']]);
        return $this->find((int) $d['id']);
    }

    /** DELETE /deliveries/{id} — admin un-assigns a delivery that has not started. */
    public function unassign(int $deliveryId, array $admin): array
    {
        $d = $this->find($deliveryId);
        if ($d['status'] !== 'assigned') {
            throw new HttpException(409, 'Only assigned deliveries that have not started can be un-assigned');
        }
        $this->db->prepare("UPDATE delivery_details SET assigned_personnel_id = NULL, status = 'unassigned' WHERE id = ?")->execute([$deliveryId]);
        AuditLogger::log($admin['id'], 'delivery.unassigned', 'delivery', $deliveryId);
        return $this->find($deliveryId);
    }

    /** PATCH /deliveries/{id} — assigned rider (or admin) updates status and remarks. */
    public function update(int $deliveryId, array $input, array $user): array
    {
        $data = Validator::validate($input, [
            'status' => 'in:picked_up,out_for_delivery,delivered,failed',
            'remarks' => 'string|max:1000',
        ]);
        if (empty($data['status']) && !isset($data['remarks'])) {
            throw HttpException::validation(['status' => 'Provide a status or remarks']);
        }
        if (($data['status'] ?? null) === 'failed' && empty($data['remarks'])) {
            throw HttpException::validation(['remarks' => 'Please describe why the delivery attempt failed']);
        }

        $orders = OrderService::make();
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT d.*, dp.user_id AS rider_user_id, o.status AS order_status FROM delivery_details d
                   JOIN orders o ON o.id = d.order_id LEFT JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id WHERE d.id = ? FOR UPDATE'
            );
            $stmt->execute([$deliveryId]);
            $d = $stmt->fetch() ?: throw HttpException::notFound('Delivery not found');
            if ($user['role'] === 'delivery' && (int) $d['rider_user_id'] !== $user['id']) {
                throw HttpException::notFound('Delivery not found');
            }

            if (!empty($data['status'])) {
                $to = $data['status'];
                if (!in_array($to, $this->nextFor($d), true)) {
                    throw new HttpException(409, sprintf('Delivery cannot move from "%s" to "%s"', $d['status'], $to));
                }
                $this->db->prepare('UPDATE delivery_details SET status = ?, delivered_at = IF(? = "delivered", NOW(), delivered_at) WHERE id = ?')
                    ->execute([$to, $to, $deliveryId]);

                // Keep the order timeline in sync with the delivery.
                $orderTarget = match ($to) {
                    'out_for_delivery' => $d['order_status'] === 'ready_for_pickup' ? 'out_for_delivery' : null,
                    'delivered' => 'completed',
                    'failed' => 'ready_for_pickup',
                    default => null,
                };
                if ($orderTarget) {
                    $orders->changeStatus((int) $d['order_id'], $orderTarget, $user, $data['remarks'] ?? null, true);
                } elseif ($to === 'picked_up') {
                    $o = $orders->row((int) $d['order_id']);
                    NotificationService::notify((int) $o['customer_id'], (int) $o['id'], 'order_status', "Order {$o['order_number']} picked up", 'Your rider has collected your seafood from the seller.');
                }
            }
            if (isset($data['remarks'])) {
                $this->db->prepare('UPDATE delivery_details SET remarks = ? WHERE id = ?')->execute([$data['remarks'], $deliveryId]);
            }
            AuditLogger::log($user['id'], 'delivery.updated', 'delivery', $deliveryId, ['status' => $data['status'] ?? null]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $this->find($deliveryId);
    }

    public function find(int $id): array
    {
        return $this->list(['role' => 'admin', 'id' => 0], ['id' => $id])[0] ?? throw HttpException::notFound('Delivery not found');
    }

    private function byOrder(int $orderId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM delivery_details WHERE order_id = ?');
        $stmt->execute([$orderId]);
        return $stmt->fetch() ?: throw new HttpException(422, 'This is a pickup order and has no delivery record');
    }
}
