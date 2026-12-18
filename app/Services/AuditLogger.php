<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

/** Writes rows to audit_logs for logins, product changes, status changes, admin actions and payments. */
final class AuditLogger
{
    public static function log(?int $actorId, string $action, string $entityType, ?int $entityId = null, array $metadata = []): void
    {
        Database::connection()->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, metadata, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $actorId,
            $action,
            $entityType,
            $entityId,
            $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
