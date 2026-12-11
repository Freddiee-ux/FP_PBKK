<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Throwable;

abstract class BaseService
{
    protected BaseConnection $db;
    private static ?int $tzConnId = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
        $id       = spl_object_id($this->db);
        if (self::$tzConnId !== $id) {
            $this->db->query("SET time_zone = '+07:00'");
            self::$tzConnId = $id;
        }
    }

    /**
     * Run callback inside an InnoDB transaction; optionally retry once on MySQL deadlock (1213).
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    protected function transactional(callable $fn, bool $retryDeadlock = false): mixed
    {
        $attempts = 0;

        while (true) {
            $attempts++;
            $this->db->transBegin();

            try {
                $result = $fn();
                if ($this->db->transStatus() === false) {
                    $err = $this->db->error();
                    $this->db->transRollback();
                    throw new \RuntimeException($err['message'] ?: 'Database transaction failed', (int) ($err['code'] ?? 0));
                }
                $this->db->transCommit();
                return $result;
            } catch (Throwable $e) {
                $this->db->transRollback();
                $isDeadlock = ((int) $e->getCode() === 1213) || str_contains($e->getMessage(), '1213');
                if ($retryDeadlock && $isDeadlock && $attempts === 1) {
                    continue;
                }
                throw $e;
            }
        }
    }
}
