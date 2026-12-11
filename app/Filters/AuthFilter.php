<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = $session->get('user_id');

        if (! $userId) {
            return redirect()->to('/login');
        }

        $user = db_connect()->table('users u')
            ->select('u.id, u.is_active, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', (int) $userId)
            ->get()
            ->getRowArray();

        if (! $user || (int) $user['is_active'] !== 1) {
            $session->remove(['user_id', 'role_name']);
            $session->regenerate(true);
            $session->setFlashdata('error', 'Akun Anda dinonaktifkan');
            return redirect()->to('/login');
        }

        $session->set('role_name', $user['role_name']);
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
