<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

final class SellerController
{
    /** GET /seller/summary — sales summary and counters for the seller dashboard. */
    public function summary(Request $r): never
    {
        $seller = Auth::require($r, ['seller']);
        $db = Database::connection();
        $id = $seller['id'];

        $q = fn (string $sql, array $a = []) => (function () use ($db, $sql, $a) {
            $s = $db->prepare($sql);
            $s->execute($a);
            return $s;
        })();

        $counts = $q("SELECT o.status, COUNT(DISTINCT o.id) c FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE oi.seller_id = ? GROUP BY o.status", [$id])->fetchAll(\PDO::FETCH_KEY_PAIR);
        $sales = $q("SELECT COALESCE(SUM(oi.subtotal),0) total, COALESCE(SUM(CASE WHEN o.created_at >= CURDATE() - INTERVAL 6 DAY THEN oi.subtotal END),0) week,
                            COALESCE(SUM(CASE WHEN DATE(o.created_at) = CURDATE() THEN oi.subtotal END),0) today
                       FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.seller_id = ? AND o.status = 'completed'", [$id])->fetch();
        $daily = $q("SELECT DATE(o.updated_at) d, SUM(oi.subtotal) total FROM order_items oi JOIN orders o ON o.id = oi.order_id
                      WHERE oi.seller_id = ? AND o.status = 'completed' AND o.updated_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(o.updated_at) ORDER BY d", [$id])->fetchAll();
        $top = $q("SELECT oi.product_name_snapshot name, SUM(oi.quantity) qty, SUM(oi.subtotal) total FROM order_items oi JOIN orders o ON o.id = oi.order_id
                    WHERE oi.seller_id = ? AND o.status NOT IN ('cancelled','seller_rejected') GROUP BY oi.product_name_snapshot ORDER BY total DESC LIMIT 5", [$id])->fetchAll();
        $products = $q("SELECT COUNT(*) total, SUM(status='active') active, SUM(status='pending_review') pending, SUM(status='archived') archived FROM products WHERE seller_id = ?", [$id])->fetch();
        $lowStock = $q("SELECT p.name, a.available_date, (a.quantity_available - a.quantity_reserved) remaining, p.unit FROM product_availability a JOIN products p ON p.id = a.product_id
                         WHERE p.seller_id = ? AND p.status = 'active' AND a.available_date >= CURDATE() AND (a.quantity_available - a.quantity_reserved) <= GREATEST(2, a.quantity_available * 0.15)
                      ORDER BY a.available_date LIMIT 5", [$id])->fetchAll();
        $profile = $q('SELECT business_name, verification_status FROM seller_profiles WHERE user_id = ?', [$id])->fetch();

        Response::json([
            'profile' => $profile ?: null,
            'order_counts' => array_map('intval', $counts),
            'pending_orders' => (int) ($counts['pending'] ?? 0),
            'active_orders' => (int) (($counts['seller_confirmed'] ?? 0) + ($counts['preparing'] ?? 0) + ($counts['ready_for_pickup'] ?? 0) + ($counts['out_for_delivery'] ?? 0)),
            'sales' => array_map('floatval', $sales),
            'daily_sales' => $daily,
            'top_products' => $top,
            'products' => array_map('intval', $products),
            'low_stock' => $lowStock,
        ]);
    }
}
