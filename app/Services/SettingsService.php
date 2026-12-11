<?php

namespace App\Services;

use App\Exceptions\AppError;

class SettingsService extends BaseService
{
    public const EDITABLE_KEYS = [
        'service_fee',
        'payment_timeout_minutes',
        'not_collected_minutes',
        'max_qty_per_item',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function listEditable(): array
    {
        return $this->db->table('system_settings')
            ->whereIn('setting_key', self::EDITABLE_KEYS)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Update editable system settings and write SETTING_CHANGED audit logs.
     *
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    public function update(array $input, int $actorUserId): array
    {
        $payload = isset($input['settings']) && is_array($input['settings']) ? $input['settings'] : $input;
        unset($payload['csrf_test_name'], $payload['_method']);

        if ($payload === []) {
            throw new AppError('Tidak ada pengaturan yang dikirim', 422);
        }

        $normalized = [];
        foreach ($payload as $key => $value) {
            if (! in_array((string) $key, self::EDITABLE_KEYS, true)) {
                throw new AppError('Pengaturan tidak dikenal atau tidak dapat diubah', 422);
            }
            $normalized[(string) $key] = $this->validateSetting((string) $key, $value);
        }

        $this->transactional(function () use ($normalized, $actorUserId): void {
            $now    = now_wib()->toDateTimeString();
            $logger = new AuditLogger($this->db);

            foreach ($normalized as $key => $newVal) {
                $row = $this->db->table('system_settings')
                    ->where('setting_key', $key)
                    ->get()
                    ->getRowArray();

                if (! $row) {
                    throw new AppError("Pengaturan {$key} tidak ditemukan", 404);
                }

                if ((string) $row['value'] === $newVal) {
                    continue;
                }

                $this->db->table('system_settings')
                    ->where('id', (int) $row['id'])
                    ->update([
                        'value'      => $newVal,
                        'updated_by' => $actorUserId,
                        'updated_at' => $now,
                    ]);

                $logger->log(
                    'SETTING_CHANGED',
                    'system_setting',
                    (int) $row['id'],
                    ['setting_key' => $key, 'value' => (string) $row['value']],
                    ['setting_key' => $key, 'value' => $newVal],
                    $actorUserId
                );
            }
        });

        return $this->listEditable();
    }

    private function validateSetting(string $key, mixed $value): string
    {
        if (is_array($value) || is_object($value)) {
            throw new AppError("Nilai {$key} tidak valid", 422);
        }

        $str = trim((string) $value);
        if ($str === '' || ! is_numeric($str)) {
            throw new AppError("Nilai {$key} harus berupa angka", 422);
        }

        if ($key === 'service_fee') {
            $num = (float) $str;
            if ($num < 0) {
                throw new AppError('Biaya layanan tidak boleh negatif', 422);
            }
            return (string) (floor($num) == $num ? (int) $num : $num);
        }

        if (filter_var($str, FILTER_VALIDATE_INT) === false) {
            throw new AppError("Nilai {$key} harus berupa bilangan bulat", 422);
        }

        $intVal = (int) $str;
        $max    = $key === 'max_qty_per_item' ? 100 : 1440;
        if ($intVal < 1 || $intVal > $max) {
            throw new AppError("Nilai {$key} harus antara 1 dan {$max}", 422);
        }

        return (string) $intVal;
    }
}
