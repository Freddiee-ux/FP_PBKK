<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Filters\MerchantFilter;
use App\Models\MenuCategoryModel;
use App\Models\MenuModel;
use App\Services\AuditLogger;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;

class MenuController extends ApiController
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $rows = (new MenuModel())
                ->where('merchant_id', (int) MerchantFilter::$merchantId)
                ->where('archived_at', null)
                ->orderBy('id', 'DESC')
                ->findAll();

            return $this->respond($rows);
        });
    }

    public function show(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $menu = $this->findOwned($id);
            return $this->respond($menu);
        });
    }

    public function create(): ResponseInterface
    {
        return $this->run(function () {
            $merchantId = (int) MerchantFilter::$merchantId;
            $data       = $this->input();

            $rules = [
                'category_id'         => 'required|is_natural_no_zero',
                'name'                => 'required|min_length[2]|max_length[120]',
                'price'               => 'required|decimal|greater_than_equal_to[0]',
                'description'         => 'permit_empty|max_length[2000]',
                'prep_minutes'        => 'permit_empty|is_natural_no_zero|less_than_equal_to[180]',
                'default_daily_stock' => 'permit_empty|is_natural',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data menu tidak valid', 422, $this->validator->getErrors());
            }

            if (! (new MenuCategoryModel())->find((int) $data['category_id'])) {
                throw new AppError('Kategori tidak ditemukan', 422);
            }

            $photoPath = $this->handlePhotoUpload();

            $baseSlug = url_title((string) $data['name'], '-', true) ?: 'menu';
            $slug     = $baseSlug;
            $menus    = new MenuModel();
            if ($menus->where('merchant_id', $merchantId)->where('slug', $slug)->first() !== null) {
                $slug .= '-' . bin2hex(random_bytes(3));
            }

            $defaultStock = array_key_exists('default_daily_stock', $data) && $data['default_daily_stock'] !== '' && $data['default_daily_stock'] !== null
                ? (int) $data['default_daily_stock']
                : null;

            $insertData = [
                'merchant_id'         => $merchantId,
                'category_id'         => (int) $data['category_id'],
                'name'                => trim((string) $data['name']),
                'slug'                => $slug,
                'price'               => number_format((float) $data['price'], 2, '.', ''),
                'photo'               => $photoPath,
                'description'         => $data['description'] ?? null,
                'prep_minutes'        => (int) ($data['prep_minutes'] ?? 10),
                'default_daily_stock' => $defaultStock,
                'is_active'           => 1,
            ];

            $id = (int) $menus->insert($insertData, true);

            (new AuditLogger())->log('MENU_CREATED', 'menu', $id, null, $insertData, (int) session()->get('user_id'));

            return $this->respondCreated($menus->find($id));
        });
    }

    public function update(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $menu = $this->findOwned($id);
            $data = $this->input();

            $rules = [
                'category_id'         => 'if_exist|is_natural_no_zero',
                'name'                => 'if_exist|min_length[2]|max_length[120]',
                'price'               => 'if_exist|decimal|greater_than_equal_to[0]',
                'description'         => 'permit_empty|max_length[2000]',
                'prep_minutes'        => 'if_exist|is_natural_no_zero|less_than_equal_to[180]',
                'default_daily_stock' => 'permit_empty|is_natural',
                'is_active'           => 'if_exist|in_list[0,1]',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data menu tidak valid', 422, $this->validator->getErrors());
            }

            $photoPath = $this->handlePhotoUpload();
            if ($photoPath !== null) {
                $data['photo'] = $photoPath;
            }

            if (array_key_exists('price', $data)) {
                $data['price'] = number_format((float) $data['price'], 2, '.', '');
            }

            $allowed = ['category_id', 'name', 'price', 'photo', 'description', 'prep_minutes', 'default_daily_stock', 'is_active'];
            $old     = [];
            $new     = [];
            foreach ($allowed as $col) {
                if (array_key_exists($col, $data) && (string) $data[$col] !== (string) $menu[$col]) {
                    $old[$col] = $menu[$col];
                    $new[$col] = $data[$col];
                }
            }

            $menus = new MenuModel();
            if ($new !== []) {
                $menus->update($id, $new);
                (new AuditLogger())->log('MENU_UPDATED', 'menu', $id, $old, $new, (int) session()->get('user_id'));
            }

            return $this->respond($menus->find($id));
        });
    }

    public function archive(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $this->findOwned($id);
            $now   = now_wib()->toDateTimeString();
            $menus = new MenuModel();
            $menus->update($id, ['archived_at' => $now, 'is_active' => 0]);

            (new AuditLogger())->log('MENU_ARCHIVED', 'menu', $id, ['archived_at' => null], ['archived_at' => $now], (int) session()->get('user_id'));

            return $this->respond($menus->find($id));
        });
    }

    private function findOwned(int $id): array
    {
        $menu = (new MenuModel())
            ->where('id', $id)
            ->where('merchant_id', (int) MerchantFilter::$merchantId)
            ->first();

        if (! $menu) {
            throw new AppError('Menu tidak ditemukan', 404);
        }

        return $menu;
    }

    private function handlePhotoUpload(): ?string
    {
        $file = $this->request->getFile('photo');
        if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $this->storeUploadedPhoto($file);
    }

    public function storeUploadedPhoto(UploadedFile $file): string
    {
        if (! $file->isValid()) {
            throw new AppError('Unggahan foto tidak valid', 422);
        }

        if ($file->getSize() > 2 * 1024 * 1024) {
            throw new AppError('Ukuran foto maksimal 2 MB', 422);
        }

        // Check real file content MIME via finfo (not client-supplied extension/header)
        $realMime = $file->getMimeType();
        if (! isset(self::ALLOWED_MIMES[$realMime])) {
            throw new AppError('Format foto harus JPG, PNG, atau WEBP', 422);
        }

        $ext      = self::ALLOWED_MIMES[$realMime];
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $dir      = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'menus';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file->move($dir, $filename);

        return 'uploads/menus/' . $filename;
    }
}
