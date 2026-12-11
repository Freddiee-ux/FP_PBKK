<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

class AuditLogController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $db      = db_connect();
            $builder = $db->table('audit_logs al')
                ->select('al.*, u.name AS actor_name, u.email AS actor_email')
                ->join('users u', 'u.id = al.actor_user_id', 'left');

            $eventType = trim((string) $this->request->getGet('event_type'));
            if ($eventType !== '') {
                $builder->where('al.event_type', $eventType);
            }

            $entityType = trim((string) $this->request->getGet('entity_type'));
            if ($entityType !== '') {
                $builder->where('al.entity_type', $entityType);
            }

            $entityId = $this->request->getGet('entity_id');
            if ($entityId !== null && $entityId !== '' && is_numeric($entityId)) {
                $builder->where('al.entity_id', (int) $entityId);
            }

            $actorId = $this->request->getGet('actor_user_id');
            if ($actorId !== null && $actorId !== '' && is_numeric($actorId)) {
                $builder->where('al.actor_user_id', (int) $actorId);
            }

            $from = trim((string) $this->request->getGet('from'));
            if ($from !== '') {
                $builder->where('al.created_at >=', $from . ' 00:00:00');
            }

            $to = trim((string) $this->request->getGet('to'));
            if ($to !== '') {
                $builder->where('al.created_at <=', $to . ' 23:59:59');
            }

            $total  = (int) $builder->countAllResults(false);
            $limit  = (int) ($this->request->getGet('limit') ?? 50);
            $limit  = max(1, min(200, $limit));
            $offset = max(0, (int) ($this->request->getGet('offset') ?? 0));

            $rows = $builder
                ->orderBy('al.id', 'DESC')
                ->limit($limit, $offset)
                ->get()
                ->getResultArray();

            foreach ($rows as &$row) {
                $row['old_value'] = $row['old_value'] !== null ? json_decode((string) $row['old_value'], true) : null;
                $row['new_value'] = $row['new_value'] !== null ? json_decode((string) $row['new_value'], true) : null;
            }

            return $this->respond([
                'items'  => $rows,
                'total'  => $total,
                'limit'  => $limit,
                'offset' => $offset,
            ]);
        });
    }
}
