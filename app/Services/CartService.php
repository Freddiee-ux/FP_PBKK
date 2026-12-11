<?php

namespace App\Services;

use App\Exceptions\AppError;

class CartService extends BaseService
{
    private const SESSION_KEY = 'cart';

    /**
     * @return array{merchant_id: ?int, items: array<int, array{menu_id: int, quantity: int, note: string}>}
     */
    public function get(): array
    {
        $cart = session()->get(self::SESSION_KEY);
        if (! is_array($cart) || ! isset($cart['items']) || ! is_array($cart['items'])) {
            return ['merchant_id' => null, 'items' => []];
        }

        return $cart;
    }

    public function add(int $menuId, int $quantity, ?string $note = null): array
    {
        $maxQty = (int) setting('max_qty_per_item', 10);
        if ($quantity < 1 || $quantity > $maxQty) {
            throw new AppError("Jumlah harus 1 sampai {$maxQty} porsi", 422);
        }

        $noteStr = trim((string) $note);
        if (mb_strlen($noteStr) > 100) {
            throw new AppError('Catatan maksimal 100 karakter', 422);
        }

        $menu = $this->db->table('menus m')
            ->select('m.id, m.merchant_id, m.is_active, m.archived_at, mc.status AS merchant_status')
            ->join('merchants mc', 'mc.id = m.merchant_id')
            ->where('m.id', $menuId)
            ->get()
            ->getRowArray();

        if (! $menu || (int) $menu['is_active'] !== 1 || $menu['archived_at'] !== null || $menu['merchant_status'] !== 'ACTIVE') {
            throw new AppError('Menu tidak tersedia', 404);
        }

        $merchantId = (int) $menu['merchant_id'];
        $cart       = $this->get();

        if ($cart['items'] !== [] && $cart['merchant_id'] !== $merchantId) {
            throw new AppError('Keranjang hanya boleh berisi menu dari satu tenant', 422);
        }

        $inv = new InventoryService($this->db);
        $inv->ensureDay($merchantId);
        $avail = $inv->available([$menuId])[$menuId] ?? 0;
        if ($avail <= 0) {
            throw new AppError('Menu sedang habis', 422);
        }

        $existingQty = isset($cart['items'][$menuId]) ? (int) $cart['items'][$menuId]['quantity'] : 0;
        $newQty      = $existingQty + $quantity;
        if ($newQty > $maxQty) {
            throw new AppError("Jumlah harus 1 sampai {$maxQty} porsi", 422);
        }

        $cart['merchant_id']    = $merchantId;
        $cart['items'][$menuId] = [
            'menu_id'  => $menuId,
            'quantity' => $newQty,
            'note'     => $noteStr,
        ];

        session()->set(self::SESSION_KEY, $cart);

        return $cart;
    }

    public function updateItem(int $menuId, int $quantity, ?string $note = null): array
    {
        $maxQty = (int) setting('max_qty_per_item', 10);
        if ($quantity < 1 || $quantity > $maxQty) {
            throw new AppError("Jumlah harus 1 sampai {$maxQty} porsi", 422);
        }

        $cart = $this->get();
        if (! isset($cart['items'][$menuId])) {
            throw new AppError('Item tidak ditemukan di keranjang', 404);
        }

        if ($note !== null) {
            $noteStr = trim($note);
            if (mb_strlen($noteStr) > 100) {
                throw new AppError('Catatan maksimal 100 karakter', 422);
            }
            $cart['items'][$menuId]['note'] = $noteStr;
        }

        $cart['items'][$menuId]['quantity'] = $quantity;
        session()->set(self::SESSION_KEY, $cart);

        return $cart;
    }

    public function remove(int $menuId): array
    {
        $cart = $this->get();
        unset($cart['items'][$menuId]);
        if ($cart['items'] === []) {
            $cart['merchant_id'] = null;
        }
        session()->set(self::SESSION_KEY, $cart);

        return $cart;
    }

    public function clear(): void
    {
        session()->remove(self::SESSION_KEY);
    }
}
