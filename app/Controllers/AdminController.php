<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use PDO;

final class AdminController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    private function q(string $sql, array $args = []): \PDOStatement
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    /** GET /admin/dashboard — headline numbers for screen 9. */
    public function dashboard(Request $r): never
    {
        Auth::require($r, ['admin']);
        $users = $this->q("SELECT role, COUNT(*) c FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
        $orders = $this->q("SELECT status, COUNT(*) c FROM orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
        $sales = $this->q("SELECT COALESCE(SUM(total_amount),0) total,
                                  COALESCE(SUM(CASE WHEN updated_at >= CURDATE() - INTERVAL 29 DAY THEN total_amount END),0) month,
                                  COALESCE(SUM(CASE WHEN DATE(updated_at) = CURDATE() THEN total_amount END),0) today
                             FROM orders WHERE status = 'completed'")->fetch();
        Response::json([
            'total_users' => array_sum(array_map('intval', $users)),
            'users_by_role' => array_map('intval', $users),
            'active_sellers' => (int) $this->q("SELECT COUNT(*) FROM users u JOIN seller_profiles s ON s.user_id = u.id WHERE u.account_status = 'active' AND s.verification_status = 'verified'")->fetchColumn(),
            'pending_sellers' => (int) $this->q("SELECT COUNT(*) FROM seller_profiles WHERE verification_status = 'pending'")->fetchColumn(),
            'pending_products' => (int) $this->q("SELECT COUNT(*) FROM products WHERE status = 'pending_review'")->fetchColumn(),
            'orders_by_status' => array_map('intval', $orders),
            'pending_orders' => (int) ($orders['pending'] ?? 0),
            'completed_orders' => (int) ($orders['completed'] ?? 0),
            'in_progress_orders' => (int) (($orders['seller_confirmed'] ?? 0) + ($orders['preparing'] ?? 0) + ($orders['ready_for_pickup'] ?? 0) + ($orders['out_for_delivery'] ?? 0)),
            'unassigned_deliveries' => (int) $this->q("SELECT COUNT(*) FROM delivery_details d JOIN orders o ON o.id = d.order_id WHERE d.status IN ('unassigned','failed') AND o.status NOT IN ('cancelled','seller_rejected','completed')")->fetchColumn(),
            'open_support' => (int) $this->q("SELECT COUNT(*) FROM support_requests WHERE status IN ('open','in_progress')")->fetchColumn(),
            'sales' => array_map('floatval', $sales),
        ]);
    }

    // ------------------------------------------------------------------ users

    public function users(Request $r): never
    {
        Auth::require($r, ['admin']);
        $where = [];
        $args = [];
        if ($role = $r->query('role')) {
            $where[] = 'u.role = ?';
            $args[] = $role;
        }
        if ($status = $r->query('status')) {
            $where[] = 'u.account_status = ?';
            $args[] = $status;
        }
        if ($s = $r->query('search')) {
            $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            array_push($args, "%$s%", "%$s%", "%$s%");
        }
        $sql = 'SELECT u.id, u.full_name, u.email, u.phone, u.address, u.role, u.account_status, u.last_login_at, u.created_at,
                       sp.business_name, sp.verification_status, dp.id AS personnel_id, dp.vehicle_type, dp.availability_status
                  FROM users u LEFT JOIN seller_profiles sp ON sp.user_id = u.id LEFT JOIN delivery_personnel dp ON dp.user_id = u.id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY u.created_at DESC LIMIT 200';
        Response::json($this->q($sql, $args)->fetchAll());
    }

    /** POST /admin/users — admin creates any account type (e.g. delivery personnel). */
    public function storeUser(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $data = Validator::validate($r->all(), [
            'full_name' => 'required|string|minlen:2|max:150',
            'email' => 'required|email|max:190',
            'phone' => 'required|phone',
            'address' => 'string|max:500',
            'role' => 'required|in:customer,seller,delivery,admin',
            'password' => 'required|string|minlen:8|max:72',
            'business_name' => 'string|max:150',
            'vehicle_type' => 'string|max:80',
            'service_area' => 'string|max:190',
        ]);
        if ($this->q('SELECT 1 FROM users WHERE email = ?', [strtolower($data['email'])])->fetchColumn()) {
            throw HttpException::validation(['email' => 'An account with this email already exists']);
        }
        if ($data['role'] === 'seller' && empty($data['business_name'])) {
            throw HttpException::validation(['business_name' => 'Business name is required for sellers']);
        }
        $this->db->beginTransaction();
        $this->q('INSERT INTO users (full_name, email, password_hash, phone, address, role, account_status) VALUES (?, ?, ?, ?, ?, ?, "active")',
            [$data['full_name'], strtolower($data['email']), password_hash($data['password'], PASSWORD_DEFAULT), $data['phone'], $data['address'] ?? null, $data['role']]);
        $id = (int) $this->db->lastInsertId();
        if ($data['role'] === 'seller') {
            $this->q("INSERT INTO seller_profiles (user_id, business_name, verification_status) VALUES (?, ?, 'verified')", [$id, $data['business_name']]);
        }
        if ($data['role'] === 'delivery') {
            $this->q("INSERT INTO delivery_personnel (user_id, vehicle_type, service_area, availability_status) VALUES (?, ?, ?, 'available')", [$id, $data['vehicle_type'] ?? null, $data['service_area'] ?? null]);
        }
        if ($data['role'] === 'customer') {
            $this->q('INSERT INTO carts (customer_id) VALUES (?)', [$id]);
        }
        $this->db->commit();
        AuditLogger::log($admin['id'], 'user.created', 'user', $id, ['role' => $data['role']]);
        Response::created(Auth::publicFields(Auth::find($id)), 'User created');
    }

    /** PATCH /admin/users/{id} — change status (active/blocked), role details, seller verification. */
    public function updateUser(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $id = $r->intParam('id');
        $user = Auth::find($id) ?? throw HttpException::notFound('User not found');
        $data = Validator::validate($r->all(), [
            'full_name' => 'string|minlen:2|max:150',
            'phone' => 'phone',
            'address' => 'string|max:500',
            'account_status' => 'in:active,pending,blocked',
            'verification_status' => 'in:pending,verified,rejected',
            'vehicle_type' => 'string|max:80',
            'availability_status' => 'in:available,busy,offline',
        ]);
        if ($id === $admin['id'] && ($data['account_status'] ?? 'active') !== 'active') {
            throw HttpException::validation(['account_status' => 'You cannot block your own account']);
        }
        $fields = array_intersect_key($data, array_flip(['full_name', 'phone', 'address', 'account_status']));
        if ($fields) {
            $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($fields)));
            $this->q("UPDATE users SET $sets WHERE id = ?", [...array_values($fields), $id]);
        }
        if (($data['account_status'] ?? null) === 'blocked') {
            // Blocking signs the user out everywhere.
            $this->q('UPDATE api_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$id]);
            $this->q('DELETE FROM remember_tokens WHERE user_id = ?', [$id]);
        }
        if (isset($data['verification_status']) && $user['role'] === 'seller') {
            $this->q('UPDATE seller_profiles SET verification_status = ? WHERE user_id = ?', [$data['verification_status'], $id]);
            if ($data['verification_status'] === 'verified') {
                $this->q("UPDATE users SET account_status = 'active' WHERE id = ? AND account_status = 'pending'", [$id]);
                $n = $this->q("UPDATE products SET status = 'active' WHERE seller_id = ? AND status = 'pending_review'", [$id])->rowCount();
                NotificationService::notify($id, null, 'seller_verified', 'Seller account verified', "You are now a verified IsdaDiretso seller. $n pending listing(s) are now live.");
            } elseif ($data['verification_status'] === 'rejected') {
                NotificationService::notify($id, null, 'seller_verified', 'Seller application not approved', 'Please contact support for details on your seller application.');
            }
        }
        if ($user['role'] === 'delivery' && (isset($data['vehicle_type']) || isset($data['availability_status']))) {
            $this->q('UPDATE delivery_personnel SET vehicle_type = COALESCE(?, vehicle_type), availability_status = COALESCE(?, availability_status) WHERE user_id = ?',
                [$data['vehicle_type'] ?? null, $data['availability_status'] ?? null, $id]);
        }
        AuditLogger::log($admin['id'], 'user.updated', 'user', $id, $data);
        Response::json(Auth::publicFields(Auth::find($id)), 'User updated');
    }

    /** DELETE /admin/users/{id} — accounts with history are blocked, not deleted. */
    public function destroyUser(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $id = $r->intParam('id');
        if ($id === $admin['id']) {
            throw HttpException::validation(['id' => 'You cannot remove your own account']);
        }
        Auth::find($id) ?? throw HttpException::notFound('User not found');
        $this->q("UPDATE users SET account_status = 'blocked' WHERE id = ?", [$id]);
        $this->q('UPDATE api_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$id]);
        $this->q('DELETE FROM remember_tokens WHERE user_id = ?', [$id]);
        AuditLogger::log($admin['id'], 'user.blocked', 'user', $id);
        Response::json(null, 'User account deactivated');
    }

    // ------------------------------------------------------------------ reports

    /** GET /admin/reports/{type}?from=&to=&format=csv */
    public function report(Request $r): never
    {
        Auth::require($r, ['admin']);
        $type = $r->param('type');
        $from = $r->query('from', date('Y-m-d', strtotime('-29 days')));
        $to = $r->query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'date', 'to' => 'date']);
        $range = [$from . ' 00:00:00', $to . ' 23:59:59'];

        [$header, $rows] = match ($type) {
            'sales' => [
                ['Date', 'Completed orders', 'Gross sales (PHP)', 'Delivery fees (PHP)'],
                $this->q("SELECT DATE(updated_at) date, COUNT(*) orders, SUM(total_amount) gross, SUM(delivery_fee) fees
                            FROM orders WHERE status = 'completed' AND updated_at BETWEEN ? AND ? GROUP BY DATE(updated_at) ORDER BY date", $range)->fetchAll(),
            ],
            'popular-products' => [
                ['Product', 'Seller', 'Quantity ordered', 'Orders', 'Sales (PHP)'],
                $this->q("SELECT oi.product_name_snapshot product, COALESCE(sp.business_name, u.full_name) seller, SUM(oi.quantity) qty, COUNT(DISTINCT oi.order_id) orders, SUM(oi.subtotal) sales
                            FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN users u ON u.id = oi.seller_id LEFT JOIN seller_profiles sp ON sp.user_id = u.id
                           WHERE o.status NOT IN ('cancelled','seller_rejected') AND o.created_at BETWEEN ? AND ?
                        GROUP BY oi.product_id, oi.product_name_snapshot, seller ORDER BY qty DESC LIMIT 20", $range)->fetchAll(),
            ],
            'orders' => [
                ['Order #', 'Customer', 'Status', 'Fulfillment', 'Preferred date', 'Total (PHP)', 'Payment', 'Placed'],
                $this->q("SELECT o.order_number, u.full_name, o.status, o.fulfillment_type, o.preferred_date, o.total_amount, p.status pay, o.created_at
                            FROM orders o JOIN users u ON u.id = o.customer_id LEFT JOIN payments p ON p.order_id = o.id
                           WHERE o.created_at BETWEEN ? AND ? ORDER BY o.created_at DESC", $range)->fetchAll(),
            ],
            'cancelled' => [
                ['Order #', 'Customer', 'Status', 'Total (PHP)', 'Reason', 'Date'],
                $this->q("SELECT o.order_number, u.full_name, o.status, o.total_amount,
                                 (SELECT h.note FROM order_status_history h WHERE h.order_id = o.id AND h.new_status = o.status ORDER BY h.id DESC LIMIT 1) reason, o.updated_at
                            FROM orders o JOIN users u ON u.id = o.customer_id
                           WHERE o.status IN ('cancelled','seller_rejected') AND o.updated_at BETWEEN ? AND ? ORDER BY o.updated_at DESC", $range)->fetchAll(),
            ],
            'deliveries' => [
                ['Rider', 'Assigned', 'Delivered', 'Failed', 'In progress', 'Success rate %'],
                $this->q("SELECT u.full_name rider, COUNT(d.id) assigned, SUM(d.status = 'delivered') delivered, SUM(d.status = 'failed') failed,
                                 SUM(d.status IN ('assigned','picked_up','out_for_delivery')) in_progress,
                                 ROUND(100 * SUM(d.status = 'delivered') / NULLIF(SUM(d.status IN ('delivered','failed')), 0), 1) rate
                            FROM delivery_personnel dp JOIN users u ON u.id = dp.user_id
                       LEFT JOIN delivery_details d ON d.assigned_personnel_id = dp.id AND d.created_at BETWEEN ? AND ?
                        GROUP BY dp.id, u.full_name ORDER BY delivered DESC", $range)->fetchAll(),
            ],
            'inventory' => [
                ['Seller', 'Product', 'Date', 'Available', 'Reserved', 'Remaining', 'Unit', 'Deadline'],
                $this->q("SELECT COALESCE(sp.business_name, u.full_name) seller, p.name, a.available_date, a.quantity_available, a.quantity_reserved,
                                 a.quantity_available - a.quantity_reserved remaining, p.unit, a.preorder_deadline
                            FROM product_availability a JOIN products p ON p.id = a.product_id JOIN users u ON u.id = p.seller_id LEFT JOIN seller_profiles sp ON sp.user_id = u.id
                           WHERE a.available_date >= CURDATE() AND p.status = 'active' ORDER BY a.available_date, seller, p.name")->fetchAll(),
            ],
            default => throw HttpException::notFound('Unknown report. Use sales, popular-products, orders, cancelled, deliveries or inventory.'),
        };

        if ($r->query('format') === 'csv') {
            Response::csv("isdadiretso-$type-$from-to-$to.csv", $header, $rows);
        }
        Response::json(['type' => $type, 'from' => $from, 'to' => $to, 'columns' => $header, 'rows' => $rows]);
    }

    public function auditLogs(Request $r): never
    {
        Auth::require($r, ['admin']);
        Response::json($this->q('SELECT a.*, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_user_id ORDER BY a.id DESC LIMIT 100')->fetchAll());
    }
}
