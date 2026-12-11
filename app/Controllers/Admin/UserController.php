<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Models\UserModel;
use App\Services\AuditLogger;
use CodeIgniter\HTTP\ResponseInterface;

class UserController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $q       = trim((string) $this->request->getGet('q'));
            $builder = db_connect()->table('users u')
                ->select('u.id, u.name, u.email, u.phone, u.is_active, u.last_login_at, r.name AS role')
                ->join('roles r', 'r.id = u.role_id');

            if ($q !== '') {
                $builder->groupStart()
                    ->like('u.name', $q)
                    ->orLike('u.email', $q)
                    ->groupEnd();
            }

            return $this->respond($builder->orderBy('u.id', 'DESC')->get()->getResultArray());
        });
    }

    public function activate(int $id): ResponseInterface
    {
        return $this->setActive($id, true);
    }

    public function deactivate(int $id): ResponseInterface
    {
        return $this->setActive($id, false);
    }

    private function setActive(int $id, bool $active): ResponseInterface
    {
        return $this->run(function () use ($id, $active) {
            $users = new UserModel();
            $user  = $users->find($id);
            if (! $user) {
                throw new AppError('Pengguna tidak ditemukan', 404);
            }

            $val = $active ? 1 : 0;
            $users->update($id, ['is_active' => $val]);

            (new AuditLogger())->log(
                $active ? 'USER_ACTIVATED' : 'USER_DEACTIVATED',
                'user',
                $id,
                ['is_active' => (int) $user['is_active']],
                ['is_active' => $val],
                (int) session()->get('user_id')
            );

            return $this->respond([
                'id'        => $id,
                'is_active' => $val,
            ]);
        });
    }
}
