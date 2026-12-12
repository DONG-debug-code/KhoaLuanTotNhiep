<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AuditLogService
{
    public function record(
        ?int $actorId,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $oldValue = null,
        ?array $newValue = null,
        ?string $reason = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'old_value' => $oldValue ? json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'new_value' => $newValue ? json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'reason' => $reason,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}
