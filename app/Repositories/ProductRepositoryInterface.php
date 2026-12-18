<?php
declare(strict_types=1);

namespace App\Repositories;

interface ProductRepositoryInterface
{
    public function search(array $filters): array;

    public function find(int $id): ?array;

    public function create(array $data): int;

    public function update(int $id, array $data): void;

    public function archive(int $id): void;
}
