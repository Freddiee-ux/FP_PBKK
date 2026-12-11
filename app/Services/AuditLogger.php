<?php

namespace App\Services;

class AuditLogger extends BaseService
{
    public function log(
        string $eventType,
        string $entityType,
        int $entityId,
        ?array $oldValue = null,
        ?array $newValue = null,
        ?int $actorUserId = null,
    ): void {
        $ip = is_cli() ? null : service('request')->getIPAddress();

        $this->db->table('audit_logs')->insert([
            'actor_user_id' => $actorUserId,
            'event_type'    => $eventType,
            'entity_type'   => $entityType,
            'entity_id'     => $entityId,
            'old_value'     => $oldValue !== null ? json_encode($oldValue, JSON_UNESCAPED_UNICODE) : null,
            'new_value'     => $newValue !== null ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : null,
            'ip_address'    => $ip,
            'created_at'    => now_wib()->toDateTimeString(),
        ]);
    }
}
