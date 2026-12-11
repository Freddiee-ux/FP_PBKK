<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Models\MenuCategoryModel;
use CodeIgniter\HTTP\ResponseInterface;

class CategoryController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $rows = db_connect()->table('menu_categories c')
                ->select('c.*, COUNT(m.id) AS menu_count')
                ->join('menus m', 'm.category_id = c.id', 'left')
                ->groupBy('c.id')
                ->orderBy('c.sort_order', 'ASC')
                ->orderBy('c.id', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($rows as &$row) {
                $row['menu_count'] = (int) $row['menu_count'];
            }

            return $this->respond($rows);
        });
    }

    public function create(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $rules = [
                'name'       => 'required|min_length[2]|max_length[80]',
                'sort_order' => 'permit_empty|integer',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data kategori tidak valid', 422, $this->validator->getErrors());
            }

            helper('url');
            $name = trim((string) $data['name']);
            $slug = url_title($name, '-', true);
            if ($slug === '') {
                throw new AppError('Nama kategori tidak valid', 422);
            }

            $model = new MenuCategoryModel();
            if ($model->where('slug', $slug)->first() !== null) {
                throw new AppError('Kategori sudah ada', 422);
            }

            $id = $model->insert([
                'name'       => $name,
                'slug'       => $slug,
                'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
            ], true);

            return $this->respondCreated($model->find($id));
        });
    }

    public function update(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $model    = new MenuCategoryModel();
            $existing = $model->find($id);
            if (! $existing) {
                throw new AppError('Kategori tidak ditemukan', 404);
            }

            $data  = $this->input();
            $rules = [
                'name'       => 'permit_empty|min_length[2]|max_length[80]',
                'sort_order' => 'permit_empty|integer',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data kategori tidak valid', 422, $this->validator->getErrors());
            }

            $updates = [];
            if (array_key_exists('name', $data)) {
                helper('url');
                $name = trim((string) $data['name']);
                $slug = url_title($name, '-', true);
                if ($slug === '') {
                    throw new AppError('Nama kategori tidak valid', 422);
                }
                $dup = $model->where('slug', $slug)->where('id !=', $id)->first();
                if ($dup !== null) {
                    throw new AppError('Kategori sudah ada', 422);
                }
                $updates['name'] = $name;
                $updates['slug'] = $slug;
            }

            if (array_key_exists('sort_order', $data)) {
                $updates['sort_order'] = (int) $data['sort_order'];
            }

            if ($updates !== []) {
                $model->update($id, $updates);
            }

            return $this->respond($model->find($id));
        });
    }

    public function delete(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $model    = new MenuCategoryModel();
            $existing = $model->find($id);
            if (! $existing) {
                throw new AppError('Kategori tidak ditemukan', 404);
            }

            $usedCount = db_connect()->table('menus')->where('category_id', $id)->countAllResults();
            if ($usedCount > 0) {
                throw new AppError('Kategori masih dipakai oleh menu dan tidak dapat dihapus', 409);
            }

            $model->delete($id);
            return $this->respond(['deleted' => true, 'id' => $id]);
        });
    }
}
