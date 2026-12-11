<?php

namespace App\Controllers;

use App\Services\PaymentService;
use CodeIgniter\HTTP\ResponseInterface;

class WebhookController extends ApiController
{
    public function payment(): ResponseInterface
    {
        $rawBody   = (string) $this->request->getBody();
        $signature = $this->request->getHeaderLine('X-Signature');
        $res       = (new PaymentService())->handleCallback($rawBody, $signature !== '' ? $signature : null);

        return $this->respond($res['body'], $res['code']);
    }
}
