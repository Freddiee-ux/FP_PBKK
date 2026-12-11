<?php

namespace App\Controllers;

use App\Services\CartService;
use App\Services\OrderService;
use CodeIgniter\HTTP\ResponseInterface;

class CheckoutController extends ApiController
{
    public function checkout(): ResponseInterface
    {
        return $this->run(function () {
            $data   = $this->input();
            $method = (string) ($data['payment_method'] ?? 'ONLINE');

            $cart  = new CartService();
            $items = array_values($cart->get()['items']);
            if ($items === [] && isset($data['items']) && is_array($data['items'])) {
                $items = $data['items'];
            }

            $result = (new OrderService())->checkout((int) session()->get('user_id'), $items, $method);
            $cart->clear();

            return $this->respondCreated($result);
        });
    }
}
