<?php

namespace App\Services;

use App\Exceptions\AppError;
use App\Models\MerchantHourModel;
use App\Models\MerchantModel;
use App\Models\MerchantStaffModel;
use App\Models\UserModel;

class MerchantService extends BaseService
{
    public function resolveMerchantIdForUser(int $userId, string $role): ?int
    {
        if ($role === 'MERCHANT') {
            $row = $this->db->table('merchants')
                ->select('id')
                ->where('owner_user_id', $userId)
                ->where('status', 'ACTIVE')
                ->get()
                ->getRowArray();

            return $row ? (int) $row['id'] : null;
        }

        if ($role === 'STAFF') {
            $row = $this->db->table('merchant_staff ms')
                ->select('m.id')
                ->join('merchants m', 'm.id = ms.merchant_id')
                ->where('ms.user_id', $userId)
                ->where('m.status', 'ACTIVE')
                ->get()
                ->getRowArray();

            return $row ? (int) $row['id'] : null;
        }

        return null;
    }

    public function create(array $data, int $actorId): array
    {
        $ownerEmail = strtolower(trim((string) ($data['owner_email'] ?? '')));
        $slug       = strtolower(trim((string) ($data['slug'] ?? '')));
        if ($slug === '') {
            $slug = url_title((string) ($data['name'] ?? ''), '-', true);
        }

        return $this->transactional(function () use ($data, $ownerEmail, $slug, $actorId): array {
            $users = new UserModel();
            if ($users->where('email', $ownerEmail)->first() !== null) {
                throw new AppError('Email sudah terdaftar', 422, ['owner_email' => 'Email sudah terdaftar']);
            }

            $merchants = new MerchantModel();
            if ($merchants->where('slug', $slug)->first() !== null) {
                throw new AppError('Slug tenant sudah dipakai', 422, ['slug' => 'Slug tenant sudah dipakai']);
            }

            $role = $this->db->table('roles')->where('name', 'MERCHANT')->get()->getRowArray();
            $now  = now_wib()->toDateTimeString();

            $this->db->table('users')->insert([
                'role_id'       => (int) $role['id'],
                'name'          => trim((string) $data['owner_name']),
                'email'         => $ownerEmail,
                'phone'         => trim((string) ($data['owner_phone'] ?? '')),
                'password_hash' => password_hash((string) $data['owner_password'], PASSWORD_BCRYPT),
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $ownerId = (int) $this->db->insertID();

            $this->db->table('merchants')->insert([
                'owner_user_id' => $ownerId,
                'name'          => trim((string) $data['name']),
                'slug'          => $slug,
                'description'   => $data['description'] ?? null,
                'stall_number'  => $data['stall_number'] ?? null,
                'is_open'       => 1,
                'status'        => 'ACTIVE',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $merchantId = (int) $this->db->insertID();

            for ($day = 0; $day <= 6; $day++) {
                $this->db->table('merchant_hours')->insert([
                    'merchant_id' => $merchantId,
                    'day_of_week' => $day,
                    'open_time'   => '08:00:00',
                    'close_time'  => '21:00:00',
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            (new AuditLogger($this->db))->log(
                'MERCHANT_CREATED',
                'merchant',
                $merchantId,
                null,
                ['name' => trim((string) $data['name']), 'slug' => $slug, 'owner_user_id' => $ownerId],
                $actorId
            );

            return $merchants->find($merchantId);
        });
    }

    public function archive(int $merchantId, int $actorId): array
    {
        return $this->transactional(function () use ($merchantId, $actorId): array {
            $merchants = new MerchantModel();
            $merchant  = $merchants->find($merchantId);
            if (! $merchant) {
                throw new AppError('Tenant tidak ditemukan', 404);
            }

            $oldStatus = $merchant['status'];
            $merchants->update($merchantId, ['status' => 'ARCHIVED', 'is_open' => 0]);

            (new AuditLogger($this->db))->log(
                'MERCHANT_ARCHIVED',
                'merchant',
                $merchantId,
                ['status' => $oldStatus],
                ['status' => 'ARCHIVED'],
                $actorId
            );

            return $merchants->find($merchantId);
        });
    }

    public function updateProfile(int $merchantId, array $data, int $actorId): array
    {
        return $this->transactional(function () use ($merchantId, $data, $actorId): array {
            $merchants = new MerchantModel();
            $merchant  = $merchants->find($merchantId);
            if (! $merchant) {
                throw new AppError('Tenant tidak ditemukan', 404);
            }

            $allowed = ['name', 'description', 'stall_number', 'logo'];
            $old     = [];
            $new     = [];
            foreach ($allowed as $col) {
                if (array_key_exists($col, $data) && $data[$col] !== $merchant[$col]) {
                    $old[$col] = $merchant[$col];
                    $new[$col] = $data[$col];
                }
            }

            if ($new !== []) {
                $merchants->update($merchantId, $new);
                (new AuditLogger($this->db))->log('MERCHANT_UPDATED', 'merchant', $merchantId, $old, $new, $actorId);
            }

            return $merchants->find($merchantId);
        });
    }

    public function setHours(int $merchantId, array $hours, int $actorId): array
    {
        return $this->transactional(function () use ($merchantId, $hours, $actorId): array {
            $now = now_wib()->toDateTimeString();
            $this->db->table('merchant_hours')->where('merchant_id', $merchantId)->delete();

            foreach ($hours as $h) {
                $day   = (int) ($h['day_of_week'] ?? -1);
                $open  = (string) ($h['open_time'] ?? '');
                $close = (string) ($h['close_time'] ?? '');

                if ($day < 0 || $day > 6 || $open === '' || $close === '' || $open >= $close) {
                    throw new AppError('Format jam buka tidak valid', 422);
                }

                $this->db->table('merchant_hours')->insert([
                    'merchant_id' => $merchantId,
                    'day_of_week' => $day,
                    'open_time'   => $open,
                    'close_time'  => $close,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            (new AuditLogger($this->db))->log('MERCHANT_UPDATED', 'merchant', $merchantId, null, ['hours_updated' => count($hours)], $actorId);

            return (new MerchantHourModel())->where('merchant_id', $merchantId)->orderBy('day_of_week', 'ASC')->findAll();
        });
    }

    public function setOpen(int $merchantId, bool $isOpen, int $actorId): array
    {
        return $this->transactional(function () use ($merchantId, $isOpen, $actorId): array {
            $merchants = new MerchantModel();
            $merchant  = $merchants->find($merchantId);
            if (! $merchant) {
                throw new AppError('Tenant tidak ditemukan', 404);
            }

            $val = $isOpen ? 1 : 0;
            $merchants->update($merchantId, ['is_open' => $val]);

            (new AuditLogger($this->db))->log(
                'MERCHANT_OPEN_CHANGED',
                'merchant',
                $merchantId,
                ['is_open' => (int) $merchant['is_open']],
                ['is_open' => $val],
                $actorId
            );

            return $merchants->find($merchantId);
        });
    }

    public function addStaff(int $merchantId, array $data, int $actorId): array
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));

        return $this->transactional(function () use ($merchantId, $data, $email, $actorId): array {
            $now   = now_wib()->toDateTimeString();
            $users = new UserModel();
            $staffRole = $this->db->table('roles')->where('name', 'STAFF')->get()->getRowArray();

            $existing = $users->where('email', $email)->first();
            if ($existing !== null) {
                $assigned = (new MerchantStaffModel())->where('user_id', (int) $existing['id'])->first();
                if ($assigned !== null) {
                    throw new AppError('Pengguna sudah menjadi staf tenant lain', 422);
                }
                if ((int) $existing['role_id'] !== (int) $staffRole['id']) {
                    throw new AppError('Email sudah terdaftar dengan peran lain', 422);
                }
                $staffUserId = (int) $existing['id'];
            } else {
                $this->db->table('users')->insert([
                    'role_id'       => (int) $staffRole['id'],
                    'name'          => trim((string) $data['name']),
                    'email'         => $email,
                    'phone'         => trim((string) ($data['phone'] ?? '')),
                    'password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
                    'is_active'     => 1,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $staffUserId = (int) $this->db->insertID();
            }

            $this->db->table('merchant_staff')->insert([
                'merchant_id' => $merchantId,
                'user_id'     => $staffUserId,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);

            (new AuditLogger($this->db))->log(
                'STAFF_ADDED',
                'merchant_staff',
                $staffUserId,
                null,
                ['merchant_id' => $merchantId, 'user_id' => $staffUserId],
                $actorId
            );

            $u = $users->find($staffUserId);
            return [
                'user_id'     => $staffUserId,
                'merchant_id' => $merchantId,
                'name'        => $u['name'],
                'email'       => $u['email'],
                'phone'       => $u['phone'],
            ];
        });
    }

    public function removeStaff(int $merchantId, int $staffUserId, int $actorId): void
    {
        $this->transactional(function () use ($merchantId, $staffUserId, $actorId): void {
            $this->db->table('merchant_staff')
                ->where('merchant_id', $merchantId)
                ->where('user_id', $staffUserId)
                ->delete();

            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Staf tidak ditemukan', 404);
            }

            (new AuditLogger($this->db))->log(
                'STAFF_REMOVED',
                'merchant_staff',
                $staffUserId,
                ['merchant_id' => $merchantId, 'user_id' => $staffUserId],
                null,
                $actorId
            );
        });
    }
}
