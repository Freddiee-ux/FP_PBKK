<?php

namespace App\Controllers;

use App\Services\CartService;
use CodeIgniter\HTTP\ResponseInterface;

class CartController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new CartService())->get()));
    }

    public function add(): ResponseInterface
    {
        return $this->run(function () {
            $data = $this->input();
            $cart = (new CartService())->add(
                (int) ($data['menu_id'] ?? 0),
                (int) ($data['quantity'] ?? 0),
                isset($data['note']) ? (string) $data['note'] : null
            );

            return $this->respond($cart);
        });
    }

    public function update(int $menuId): ResponseInterface
    {
        return $this->run(function () use ($menuId) {
            $data = $this->input();
            $cart = (new CartService())->updateItem(
                $menuId,
                (int) ($data['quantity'] ?? 0),
                array_key_exists('note', $data) ? (string) $data['note'] : null
            );

            return $this->respond($cart);
        });
    }

    public function remove(int $menuId): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new CartService())->remove($menuId)));
    }

    public function clear(): ResponseInterface
    {
        return $this->run(function () {
            (new CartService())->clear();
            return $this->respond(['merchant_id' => null, 'items' => []]);
        });
    }
}
