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

final class CategoryController
{
    public function index(Request $r): never
    {
        $all = $r->query('include_archived') && (Auth::user($r)['role'] ?? null) === 'admin';
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = "active") AS product_count FROM categories c'
            . ($all ? '' : " WHERE c.status = 'active'") . ' ORDER BY c.name';
        Response::json(Database::connection()->query($sql)->fetchAll());
    }

    public function store(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $data = Validator::validate($r->all(), ['name' => 'required|string|max:100', 'description' => 'string|max:500']);
        $this->assertUnique($data['name']);
        $db = Database::connection();
        $db->prepare('INSERT INTO categories (name, description) VALUES (?, ?)')->execute([$data['name'], $data['description'] ?? null]);
        $id = (int) $db->lastInsertId();
        AuditLogger::log($admin['id'], 'category.created', 'category', $id, $data);
        Response::created($this->find($id), 'Category created');
    }

    public function update(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $id = $r->intParam('id');
        $this->find($id);
        $data = Validator::validate($r->all(), ['name' => 'string|max:100', 'description' => 'string|max:500', 'status' => 'in:active,archived']);
        if (isset($data['name'])) {
            $this->assertUnique($data['name'], $id);
        }
        if ($data) {
            $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($data)));
            Database::connection()->prepare("UPDATE categories SET $sets WHERE id = ?")->execute([...array_values($data), $id]);
        }
        AuditLogger::log($admin['id'], 'category.updated', 'category', $id, $data);
        Response::json($this->find($id), 'Category updated');
    }

    public function destroy(Request $r): never
    {
        $admin = Auth::require($r, ['admin']);
        $id = $r->intParam('id');
        $this->find($id);
        $db = Database::connection();
        $used = $db->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            // Categories in use are archived instead of deleted (keeps product history intact).
            $db->prepare("UPDATE categories SET status = 'archived' WHERE id = ?")->execute([$id]);
            AuditLogger::log($admin['id'], 'category.archived', 'category', $id);
            Response::json($this->find($id), 'Category has products, so it was archived instead of deleted');
        }
        $db->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        AuditLogger::log($admin['id'], 'category.deleted', 'category', $id);
        Response::json(null, 'Category deleted');
    }

    private function find(int $id): array
    {
        $s = Database::connection()->prepare('SELECT * FROM categories WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: throw HttpException::notFound('Category not found');
    }

    private function assertUnique(string $name, int $exceptId = 0): void
    {
        $s = Database::connection()->prepare('SELECT 1 FROM categories WHERE name = ? AND id <> ?');
        $s->execute([$name, $exceptId]);
        if ($s->fetchColumn()) {
            throw HttpException::validation(['name' => 'A category with this name already exists']);
        }
    }
}
