<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Patterns\Structural\AuditLoggingProductRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ProductRepositoryInterface;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\UploadService;

final class ProductController
{
    private function repo(?int $actorId = null): ProductRepositoryInterface
    {
        // Decorator adds audit logging around the plain PDO repository.
        return new AuditLoggingProductRepository(new ProductRepository(Database::connection()), $actorId);
    }

    /** GET /products — public catalog with search, filters and sorting. Sellers/admins can pass mine=1 / status=any. */
    public function index(Request $r): never
    {
        $f = $r->query;
        $user = Auth::user($r);
        if (!empty($f['mine']) && $user && $user['role'] === 'seller') {
            $f['seller_id'] = $user['id'];
            $f['status'] = $f['status'] ?? 'any';
        } elseif (($f['status'] ?? 'active') !== 'active' && ($user['role'] ?? null) !== 'admin') {
            $f['status'] = 'active';
        }
        foreach (['available_on' => 'date', 'min_price' => 'numeric', 'max_price' => 'numeric'] as $k => $rule) {
            if (!empty($f[$k])) {
                Validator::validate([$k => $f[$k]], [$k => $rule]);
            }
        }
        Response::json($this->repo()->search($f));
    }

    public function show(Request $r): never
    {
        $p = $this->repo()->find($r->intParam('id')) ?? throw HttpException::notFound('Product not found');
        $user = Auth::user($r);
        if ($p['status'] !== 'active' && !($user && ($user['role'] === 'admin' || $user['id'] === $p['seller_id']))) {
            throw HttpException::notFound('Product not found');
        }
        $p['availability'] = $this->availabilityRows($p['id'], $user && ($user['role'] === 'admin' || $user['id'] === $p['seller_id']));
        $rev = Database::connection()->prepare("SELECT r.rating, r.comment, r.created_at, u.full_name FROM reviews r JOIN users u ON u.id = r.customer_id WHERE r.product_id = ? AND r.status = 'visible' ORDER BY r.created_at DESC LIMIT 10");
        $rev->execute([$p['id']]);
        $p['reviews'] = $rev->fetchAll();
        $bio = Database::connection()->prepare('SELECT bio FROM seller_profiles WHERE user_id = ?');
        $bio->execute([$p['seller_id']]);
        $p['seller_bio'] = $bio->fetchColumn() ?: null;
        Response::json($p);
    }

    private function rules(bool $create): array
    {
        $req = $create ? 'required|' : '';
        return [
            'category_id' => $req . 'integer',
            'name' => $req . 'string|minlen:2|max:150',
            'description' => 'string|max:2000',
            'price' => $req . 'numeric|min:0|max:1000000',
            'unit' => $req . 'in:kg,piece,pack,bundle,tray,dozen',
            'min_order_qty' => 'numeric|gt:0|max:10000',
            'max_order_qty' => 'nullable|numeric|gt:0|max:10000',
            'fulfillment_options' => 'in:both,delivery,pickup',
            'status' => 'in:active,archived,pending_review',
        ];
    }

    public function store(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $data = Validator::validate($r->all(), $this->rules(true) + ['seller_id' => 'integer']);
        $this->assertCategory((int) $data['category_id']);
        $this->assertQtyRange($data);

        if ($user['role'] === 'seller') {
            $data['seller_id'] = $user['id'];
            // Verified sellers publish immediately; new sellers' listings wait for admin approval.
            $data['status'] = $this->sellerVerified($user['id']) ? 'active' : 'pending_review';
        } else {
            $data['seller_id'] = (int) ($data['seller_id'] ?? 0) ?: throw HttpException::validation(['seller_id' => 'Choose the seller for this product']);
            $data['status'] = $data['status'] ?? 'active';
        }
        $data['image_path'] = UploadService::productImage($r->files['image'] ?? null);
        $id = $this->repo($user['id'])->create($data);

        // Optional first availability row in the same request.
        if ($r->input('available_date')) {
            $this->insertAvailability($id, $r->all());
        }
        Response::created($this->repo()->find($id), $data['status'] === 'active' ? 'Product published' : 'Product saved and sent for admin review');
    }

    public function update(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $product = $this->owned($r->intParam('id'), $user);
        $data = Validator::validate($r->all(), $this->rules(false));
        if (isset($data['category_id'])) {
            $this->assertCategory((int) $data['category_id']);
        }
        $this->assertQtyRange($data + $product);
        if ($user['role'] === 'seller' && isset($data['status'])) {
            // Sellers can archive or restore; restoring an unverified seller's listing goes back to review.
            if ($data['status'] === 'active' && !$this->sellerVerified($user['id'])) {
                $data['status'] = 'pending_review';
            }
            if ($data['status'] === 'pending_review' && $product['status'] === 'active') {
                unset($data['status']);
            }
        }
        if ($img = UploadService::productImage($r->files['image'] ?? null)) {
            $data['image_path'] = $img;
        }
        $this->repo($user['id'])->update($product['id'], $data);
        if ($user['role'] === 'admin' && ($data['status'] ?? null) === 'active' && $product['status'] === 'pending_review') {
            NotificationService::notify($product['seller_id'], null, 'listing_approved', 'Listing approved', "Your listing \"{$product['name']}\" is now live in the catalog.");
        }
        Response::json($this->repo()->find($product['id']), 'Product updated');
    }

    /** DELETE /products/{id} — archives (never hard-deletes, to keep order history). */
    public function destroy(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $product = $this->owned($r->intParam('id'), $user);
        $this->repo($user['id'])->archive($product['id']);
        Response::json($this->repo()->find($product['id']), 'Product archived');
    }

    // ------------------------------------------------------------ availability CRUD

    public function availability(Request $r): never
    {
        $p = $this->repo()->find($r->intParam('id')) ?? throw HttpException::notFound('Product not found');
        $user = Auth::user($r);
        Response::json($this->availabilityRows($p['id'], $user && ($user['role'] === 'admin' || $user['id'] === $p['seller_id'])));
    }

    public function storeAvailability(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $product = $this->owned($r->intParam('id'), $user);
        $id = $this->insertAvailability($product['id'], $r->all());
        AuditLogger::log($user['id'], 'availability.created', 'product_availability', $id, ['product_id' => $product['id']]);
        Response::created($this->findAvailability($id), 'Availability added');
    }

    public function updateAvailability(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $a = $this->findAvailability($r->intParam('id'));
        $this->owned((int) $a['product_id'], $user);
        $data = Validator::validate($r->all(), [
            'available_date' => 'date',
            'quantity_available' => 'numeric|min:0|max:100000',
            'preorder_deadline' => 'nullable|datetime',
        ]);
        if (isset($data['quantity_available']) && (float) $data['quantity_available'] < (float) $a['quantity_reserved']) {
            throw HttpException::validation(['quantity_available' => "Cannot go below the {$a['quantity_reserved']} already reserved by customers"]);
        }
        if (isset($data['available_date']) && (float) $a['quantity_reserved'] > 0 && $data['available_date'] !== $a['available_date']) {
            throw HttpException::validation(['available_date' => 'This date already has reservations; add a new date instead']);
        }
        if (array_key_exists('preorder_deadline', $data) && $data['preorder_deadline']) {
            $data['preorder_deadline'] = date('Y-m-d H:i:s', strtotime($data['preorder_deadline']));
        }
        if ($data) {
            $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($data)));
            try {
                Database::connection()->prepare("UPDATE product_availability SET $sets WHERE id = ?")->execute([...array_values($data), $a['id']]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw HttpException::validation(['available_date' => 'This product already has availability on that date']);
                }
                throw $e;
            }
        }
        AuditLogger::log($user['id'], 'availability.updated', 'product_availability', (int) $a['id'], $data);
        Response::json($this->findAvailability((int) $a['id']), 'Availability updated');
    }

    public function destroyAvailability(Request $r): never
    {
        $user = Auth::require($r, ['seller', 'admin']);
        $a = $this->findAvailability($r->intParam('id'));
        $this->owned((int) $a['product_id'], $user);
        $db = Database::connection();
        $used = $db->prepare('SELECT (SELECT COUNT(*) FROM order_items WHERE availability_id = ?) + (SELECT COUNT(*) FROM cart_items WHERE availability_id = ?)');
        $used->execute([$a['id'], $a['id']]);
        if ((int) $used->fetchColumn() > 0) {
            // Close the date instead of deleting it when orders or carts reference it.
            $db->prepare('UPDATE product_availability SET quantity_available = quantity_reserved, preorder_deadline = NOW() WHERE id = ?')->execute([$a['id']]);
            AuditLogger::log($user['id'], 'availability.closed', 'product_availability', (int) $a['id']);
            Response::json($this->findAvailability((int) $a['id']), 'This date has orders, so it was closed to new pre-orders instead of deleted');
        }
        $db->prepare('DELETE FROM product_availability WHERE id = ?')->execute([$a['id']]);
        AuditLogger::log($user['id'], 'availability.deleted', 'product_availability', (int) $a['id']);
        Response::json(null, 'Availability deleted');
    }

    // ------------------------------------------------------------ helpers

    private function insertAvailability(int $productId, array $in): int
    {
        $data = Validator::validate($in, [
            'available_date' => 'required|date',
            'quantity_available' => 'required|numeric|gt:0|max:100000',
            'preorder_deadline' => 'datetime',
        ]);
        if ($data['available_date'] < date('Y-m-d')) {
            throw HttpException::validation(['available_date' => 'Availability date cannot be in the past']);
        }
        $deadline = !empty($data['preorder_deadline']) ? date('Y-m-d H:i:s', strtotime($data['preorder_deadline'])) : null;
        if ($deadline && $deadline > $data['available_date'] . ' 23:59:59') {
            throw HttpException::validation(['preorder_deadline' => 'Pre-order deadline must be on or before the availability date']);
        }
        $db = Database::connection();
        try {
            $db->prepare('INSERT INTO product_availability (product_id, available_date, quantity_available, preorder_deadline) VALUES (?, ?, ?, ?)')
                ->execute([$productId, $data['available_date'], $data['quantity_available'], $deadline]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw HttpException::validation(['available_date' => 'This product already has availability on that date; edit it instead']);
            }
            throw $e;
        }
        return (int) $db->lastInsertId();
    }

    private function availabilityRows(int $productId, bool $includePast): array
    {
        $sql = 'SELECT id, product_id, available_date, quantity_available, quantity_reserved, (quantity_available - quantity_reserved) AS remaining, preorder_deadline,
                       (preorder_deadline IS NOT NULL AND preorder_deadline <= NOW()) AS deadline_passed
                  FROM product_availability WHERE product_id = ?' . ($includePast ? '' : ' AND available_date >= CURDATE()') . ' ORDER BY available_date';
        $s = Database::connection()->prepare($sql);
        $s->execute([$productId]);
        return array_map(static function ($a) {
            foreach (['quantity_available', 'quantity_reserved', 'remaining'] as $k) {
                $a[$k] = (float) $a[$k];
            }
            $a['id'] = (int) $a['id'];
            $a['deadline_passed'] = (bool) $a['deadline_passed'];
            $a['orderable'] = !$a['deadline_passed'] && $a['remaining'] > 0 && $a['available_date'] >= date('Y-m-d');
            return $a;
        }, $s->fetchAll());
    }

    private function findAvailability(int $id): array
    {
        $s = Database::connection()->prepare('SELECT *, (quantity_available - quantity_reserved) AS remaining FROM product_availability WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: throw HttpException::notFound('Availability not found');
    }

    private function owned(int $productId, array $user): array
    {
        $p = (new ProductRepository(Database::connection()))->find($productId) ?? throw HttpException::notFound('Product not found');
        if ($user['role'] !== 'admin' && $p['seller_id'] !== $user['id']) {
            throw HttpException::notFound('Product not found');
        }
        return $p;
    }

    private function sellerVerified(int $sellerId): bool
    {
        $s = Database::connection()->prepare("SELECT 1 FROM seller_profiles WHERE user_id = ? AND verification_status = 'verified'");
        $s->execute([$sellerId]);
        return (bool) $s->fetchColumn();
    }

    private function assertCategory(int $id): void
    {
        $s = Database::connection()->prepare("SELECT 1 FROM categories WHERE id = ? AND status = 'active'");
        $s->execute([$id]);
        if (!$s->fetchColumn()) {
            throw HttpException::validation(['category_id' => 'Choose a valid category']);
        }
    }

    private function assertQtyRange(array $d): void
    {
        if (!empty($d['max_order_qty']) && (float) $d['max_order_qty'] < (float) ($d['min_order_qty'] ?? 1)) {
            throw HttpException::validation(['max_order_qty' => 'Maximum order must be greater than or equal to the minimum']);
        }
    }
}
