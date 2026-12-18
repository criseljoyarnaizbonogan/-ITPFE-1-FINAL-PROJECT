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

final class NotificationController
{
    public function index(Request $r): never
    {
        $user = Auth::require($r);
        $where = 'user_id = ?';
        $args = [$user['id']];
        if ($r->query('filter') === 'unread') {
            $where .= ' AND is_read = 0';
        } elseif ($type = $r->query('type')) {
            $map = ['orders' => "notification_type LIKE 'order%' OR notification_type IN ('new_order','pickup_reminder','out_for_delivery','delivery_assigned')", 'announcements' => "notification_type IN ('announcement','welcome','listing_approved','seller_verified')"];
            if (isset($map[$type])) {
                $where .= " AND ({$map[$type]})";
            }
        }
        $s = Database::connection()->prepare("SELECT n.*, o.order_number FROM notifications n LEFT JOIN orders o ON o.id = n.order_id WHERE $where ORDER BY n.created_at DESC, n.id DESC LIMIT 100");
        $s->execute($args);
        $rows = array_map(static fn ($n) => ['is_read' => (bool) $n['is_read'], 'id' => (int) $n['id']] + $n, $s->fetchAll());
        $c = Database::connection()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $c->execute([$user['id']]);
        Response::json(['items' => $rows, 'unread' => (int) $c->fetchColumn()]);
    }

    /** POST /notifications — admin announcement to a role (or everyone), e.g. supply or schedule changes. */
    public function store(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $data = Validator::validate($r->all(), [
            'title' => 'required|string|max:180',
            'message' => 'required|string|max:2000',
            'audience' => 'required|in:all,customer,seller,delivery',
        ]);
        $sql = "SELECT id FROM users WHERE account_status = 'active'" . ($data['audience'] !== 'all' ? ' AND role = ?' : '');
        $s = Database::connection()->prepare($sql);
        $s->execute($data['audience'] !== 'all' ? [$data['audience']] : []);
        $ids = $s->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            NotificationService::notify((int) $id, null, 'announcement', $data['title'], $data['message']);
        }
        AuditLogger::log($admin['id'], 'announcement.sent', 'notification', null, ['audience' => $data['audience'], 'recipients' => count($ids)]);
        Response::created(['recipients' => count($ids)], 'Announcement sent to ' . count($ids) . ' users');
    }

    public function markRead(Request $r): never
    {
        $user = Auth::require($r);
        $read = $r->has('is_read') ? Validator::toBool($r->input('is_read')) : true;
        $this->owned($r->intParam('id'), $user['id']);
        Database::connection()->prepare('UPDATE notifications SET is_read = ?, read_at = IF(?, NOW(), NULL) WHERE id = ?')->execute([(int) $read, (int) $read, $r->intParam('id')]);
        Response::json(['id' => $r->intParam('id'), 'is_read' => $read], $read ? 'Marked as read' : 'Marked as unread');
    }

    public function markAllRead(Request $r): never
    {
        $user = Auth::require($r);
        Database::connection()->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0')->execute([$user['id']]);
        Response::json(null, 'All notifications marked as read');
    }

    public function destroy(Request $r): never
    {
        $user = Auth::require($r);
        $this->owned($r->intParam('id'), $user['id']);
        Database::connection()->prepare('DELETE FROM notifications WHERE id = ?')->execute([$r->intParam('id')]);
        Response::json(null, 'Notification deleted');
    }

    private function owned(int $id, int $userId): void
    {
        $s = Database::connection()->prepare('SELECT 1 FROM notifications WHERE id = ? AND user_id = ?');
        $s->execute([$id, $userId]);
        if (!$s->fetchColumn()) {
            throw HttpException::notFound('Notification not found');
        }
    }
}
