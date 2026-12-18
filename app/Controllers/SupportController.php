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
use App\Services\OrderService;

final class SupportController
{
    public function index(Request $r): never
    {
        $user = Auth::require($r);
        $admin = $user['role'] === 'admin';
        $sql = 'SELECT s.*, u.full_name, u.email, u.role, o.order_number FROM support_requests s JOIN users u ON u.id = s.user_id LEFT JOIN orders o ON o.id = s.order_id'
            . ($admin ? '' : ' WHERE s.user_id = ?') . ($admin && $r->query('status') ? ' WHERE s.status = ?' : '') . ' ORDER BY s.created_at DESC LIMIT 100';
        $args = $admin ? ($r->query('status') ? [$r->query('status')] : []) : [$user['id']];
        $s = Database::connection()->prepare($sql);
        $s->execute($args);
        Response::json($s->fetchAll());
    }

    /** POST /support-requests — returns a reference number for the concern. */
    public function store(Request $r): never
    {
        $user = Auth::require($r);
        $data = Validator::validate($r->all(), [
            'subject' => 'required|string|minlen:3|max:180',
            'message' => 'required|string|minlen:10|max:3000',
            'order_number' => 'string|max:30',
        ]);
        $orderId = null;
        if (!empty($data['order_number'])) {
            $s = Database::connection()->prepare('SELECT * FROM orders WHERE order_number = ?');
            $s->execute([strtoupper($data['order_number'])]);
            $order = $s->fetch();
            if (!$order) {
                throw HttpException::validation(['order_number' => 'Order number not found']);
            }
            try {
                OrderService::make()->assertCanView($order, $user);
            } catch (HttpException) {
                throw HttpException::validation(['order_number' => 'Order number not found']);
            }
            $orderId = (int) $order['id'];
        }
        $ref = 'SR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $db = Database::connection();
        $db->prepare('INSERT INTO support_requests (reference_number, user_id, order_id, subject, message) VALUES (?, ?, ?, ?, ?)')
            ->execute([$ref, $user['id'], $orderId, $data['subject'], $data['message']]);
        $id = (int) $db->lastInsertId();
        NotificationService::notify($user['id'], $orderId, 'support', "Support request $ref received", 'Our team will reply within 24 hours. Keep this reference number for follow-ups.');
        foreach ($db->query("SELECT id FROM users WHERE role = 'admin' AND account_status = 'active'")->fetchAll(\PDO::FETCH_COLUMN) as $adminId) {
            NotificationService::notify((int) $adminId, $orderId, 'support', "New support request $ref", $user['full_name'] . ': ' . $data['subject']);
        }
        AuditLogger::log($user['id'], 'support.created', 'support_request', $id, ['reference' => $ref]);
        Response::created(['id' => $id, 'reference_number' => $ref], "Concern submitted. Reference number: $ref");
    }

    /** PATCH /support-requests/{id} — admin updates status (no hard delete; close instead). */
    public function update(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $data = Validator::validate($r->all(), ['status' => 'required|in:open,in_progress,resolved,closed', 'reply' => 'string|max:2000']);
        $s = Database::connection()->prepare('SELECT * FROM support_requests WHERE id = ?');
        $s->execute([$r->intParam('id')]);
        $req = $s->fetch() ?: throw HttpException::notFound('Support request not found');
        Database::connection()->prepare('UPDATE support_requests SET status = ? WHERE id = ?')->execute([$data['status'], $req['id']]);
        NotificationService::notify((int) $req['user_id'], $req['order_id'] ? (int) $req['order_id'] : null, 'support',
            "Support request {$req['reference_number']}: " . str_replace('_', ' ', $data['status']), $data['reply'] ?? 'Your support request was updated.');
        AuditLogger::log($admin['id'], 'support.updated', 'support_request', (int) $req['id'], ['status' => $data['status']]);
        Response::json(['id' => (int) $req['id'], 'status' => $data['status']], 'Support request updated');
    }
}
