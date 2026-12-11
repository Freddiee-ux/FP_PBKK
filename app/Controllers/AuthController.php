<?php

namespace App\Controllers;

use App\Exceptions\AppError;
use App\Models\UserModel;
use App\Services\AuditLogger;
use App\Services\MerchantService;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends ApiController
{
    public function loginForm(): ResponseInterface
    {
        return $this->respond([
            'message' => 'Silakan login',
            'error'   => session()->getFlashdata('error'),
        ]);
    }

    public function register(): ResponseInterface
    {
        return $this->run(function () {
            $data = $this->input();
            $rules = [
                'name'     => 'required|min_length[2]|max_length[100]',
                'email'    => 'required|valid_email|max_length[150]',
                'phone'    => 'required|min_length[8]|max_length[30]',
                'password' => 'required|min_length[8]|max_length[128]',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data pendaftaran tidak valid', 422, $this->validator->getErrors());
            }

            $email = strtolower(trim((string) $data['email']));
            $users = new UserModel();
            if ($users->where('email', $email)->first() !== null) {
                throw new AppError('Email sudah terdaftar', 422, ['email' => 'Email sudah terdaftar']);
            }

            $role = db_connect()->table('roles')->where('name', 'CUSTOMER')->get()->getRowArray();
            $id   = $users->insert([
                'role_id'       => (int) $role['id'],
                'name'          => trim((string) $data['name']),
                'email'         => $email,
                'phone'         => trim((string) $data['phone']),
                'password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
                'is_active'     => 1,
            ], true);

            return $this->respondCreated([
                'id'    => (int) $id,
                'name'  => trim((string) $data['name']),
                'email' => $email,
                'phone' => trim((string) $data['phone']),
                'role'  => 'CUSTOMER',
            ]);
        });
    }

    public function login(): ResponseInterface
    {
        return $this->run(function () {
            $data     = $this->input();
            $email    = strtolower(trim((string) ($data['email'] ?? '')));
            $password = (string) ($data['password'] ?? '');

            $throttler = service('throttler');
            $key       = 'login_' . md5($this->request->getIPAddress() . '|' . $email);
            if ($throttler->check($key, 5, MINUTE) === false) {
                throw new AppError('Terlalu banyak percobaan, tunggu sebentar', 429);
            }

            if ($email === '' || $password === '') {
                throw new AppError('Email dan kata sandi wajib diisi', 422);
            }

            $user = db_connect()->table('users u')
                ->select('u.*, r.name AS role_name')
                ->join('roles r', 'r.id = u.role_id')
                ->where('u.email', $email)
                ->get()
                ->getRowArray();

            $audit = new AuditLogger();

            if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
                if ($user) {
                    $audit->log('USER_LOGIN_FAILED', 'user', (int) $user['id'], null, ['reason' => 'invalid_credentials'], (int) $user['id']);
                }
                throw new AppError('Email atau kata sandi salah', 401);
            }

            if ((int) $user['is_active'] !== 1) {
                $audit->log('USER_LOGIN_FAILED', 'user', (int) $user['id'], null, ['reason' => 'inactive'], (int) $user['id']);
                throw new AppError('Akun nonaktif', 403);
            }

            $session = session();
            $session->regenerate(true);
            $session->set([
                'user_id'   => (int) $user['id'],
                'role_name' => $user['role_name'],
            ]);

            (new UserModel())->update((int) $user['id'], [
                'last_login_at' => now_wib()->toDateTimeString(),
            ]);

            $audit->log('USER_LOGIN', 'user', (int) $user['id'], null, ['is_active' => 1], (int) $user['id']);

            return $this->respond([
                'id'    => (int) $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role_name'],
            ]);
        });
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();
        return $this->respond(['message' => 'Berhasil keluar']);
    }

    public function me(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $role   = session()->get('role_name');
        $db     = db_connect();

        $user = $db->table('users')
            ->select('name, email, phone')
            ->where('id', $userId)
            ->get()
            ->getRowArray();

        // Merchant owners and staff: the tenant they work for (for the front-end header).
        $merchant = null;
        if (in_array($role, ['MERCHANT', 'STAFF'], true)) {
            $merchantId = (new MerchantService())->resolveMerchantIdForUser($userId, (string) $role);
            if ($merchantId !== null) {
                $merchant = $db->table('merchants')
                    ->select('id, name, slug, stall_number, is_open')
                    ->where('id', $merchantId)
                    ->get()
                    ->getRowArray();
            }
        }

        return $this->respond([
            'user_id'  => session()->get('user_id'),
            'role'     => $role,
            'name'     => $user['name'] ?? null,
            'email'    => $user['email'] ?? null,
            'phone'    => $user['phone'] ?? null,
            'merchant' => $merchant ?: null,
        ]);
    }
}
