<?php
declare(strict_types=1);

namespace App\Patterns\Structural;

use App\Repositories\ProductRepositoryInterface;
use App\Services\AuditLogger;

/**
 * STRUCTURAL PATTERN: Decorator.
 * Wraps any ProductRepositoryInterface and adds audit logging to writes,
 * without changing the base ProductRepository. Reads pass straight through.
 */
final class AuditLoggingProductRepository implements ProductRepositoryInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $inner,
        private readonly ?int $actorId
    ) {
    }

    public function search(array $filters): array
    {
        return $this->inner->search($filters);
    }

    public function find(int $id): ?array
    {
        return $this->inner->find($id);
    }

    public function create(array $data): int
    {
        $id = $this->inner->create($data);
        AuditLogger::log($this->actorId, 'product.created', 'product', $id, ['name' => $data['name'], 'status' => $data['status'] ?? null]);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $this->inner->update($id, $data);
        AuditLogger::log($this->actorId, 'product.updated', 'product', $id, ['fields' => array_keys($data)]);
    }

    public function archive(int $id): void
    {
        $this->inner->archive($id);
        AuditLogger::log($this->actorId, 'product.archived', 'product', $id);
    }
}
