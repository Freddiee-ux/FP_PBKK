<?php

namespace App\Services;

use App\Exceptions\AppError;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\I18n\Time;
use Config\Payment as PaymentConfig;
use Config\Services;
use Throwable;

class XenditGateway
{
    private PaymentConfig $config;
    private ?CURLRequest $http;

    public function __construct(?PaymentConfig $config = null, ?CURLRequest $http = null)
    {
        $this->config = $config ?? new PaymentConfig();
        $this->http   = $http;
    }

    /**
     * Create a hosted Xendit Invoice (supports QRIS, VA, e-Wallet, retail, etc.).
     *
     * @param array<string, mixed>       $order
     * @param array<string, mixed>       $payment
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null  $customer
     *
     * @return array{gateway_reference: string, payment_url: string, raw: array<string, mixed>}
     */
    public function createInvoice(array $order, array $payment, array $items = [], ?array $customer = null): array
    {
        $secretKey = $this->config->xenditSecretKey;
        if ($secretKey === '') {
            throw new AppError('Xendit Secret Key belum dikonfigurasi di .env (xendit.secretKey)', 500);
        }

        $now       = now_wib();
        $expiresAt = Time::parse((string) $order['expired_at'], 'Asia/Jakarta');
        $duration  = max(60, $expiresAt->getTimestamp() - $now->getTimestamp());

        $orderCode  = (string) $order['order_code'];
        $frontend   = trim((string) env('FRONTEND_URL', ''));
        $base       = rtrim($frontend !== '' ? $frontend : base_url(), '/');
        $successUrl = $this->config->xenditSuccessRedirectUrl !== ''
            ? $this->config->xenditSuccessRedirectUrl
            : "{$base}/pesanan/" . rawurlencode($orderCode) . '?payment=success';
        $failureUrl = $this->config->xenditFailureRedirectUrl !== ''
            ? $this->config->xenditFailureRedirectUrl
            : "{$base}/pesanan/" . rawurlencode($orderCode) . '?payment=failed';

        $payload = [
            'external_id'          => (string) $payment['payment_reference'],
            'amount'               => (int) round((float) $payment['amount']),
            'currency'             => 'IDR',
            'description'          => "Pesanan {$orderCode} - Antrenol",
            'invoice_duration'     => $duration,
            'success_redirect_url' => $successUrl,
            'failure_redirect_url' => $failureUrl,
        ];

        if ($customer !== null) {
            $custPayload = [];
            if (! empty($customer['name'])) {
                $custPayload['given_names'] = (string) $customer['name'];
            }
            if (! empty($customer['email'])) {
                $custPayload['email'] = (string) $customer['email'];
                $payload['payer_email'] = (string) $customer['email'];
            }
            if (! empty($customer['phone'])) {
                $custPayload['mobile_number'] = (string) $customer['phone'];
            }
            if ($custPayload !== []) {
                $payload['customer'] = $custPayload;
            }
        }

        if ($items !== []) {
            $invoiceItems = [];
            foreach ($items as $it) {
                $invoiceItems[] = [
                    'name'     => (string) ($it['menu_name'] ?? 'Menu'),
                    'quantity' => (int) ($it['quantity'] ?? 1),
                    'price'    => (int) round((float) ($it['unit_price'] ?? 0)),
                ];
            }
            $serviceFee = (int) round((float) ($order['service_fee'] ?? 0));
            if ($serviceFee > 0) {
                $invoiceItems[] = [
                    'name'     => 'Biaya layanan',
                    'quantity' => 1,
                    'price'    => $serviceFee,
                ];
            }
            $payload['items'] = $invoiceItems;
        }

        $data = $this->request('POST', '/v2/invoices', $payload);

        $invoiceId  = (string) ($data['id'] ?? '');
        $invoiceUrl = (string) ($data['invoice_url'] ?? '');

        if ($invoiceId === '' || $invoiceUrl === '') {
            throw new AppError('Respons Xendit tidak menyertakan ID atau URL invoice', 502);
        }

        return [
            'gateway_reference' => $invoiceId,
            'payment_url'       => $invoiceUrl,
            'raw'               => $data,
        ];
    }

    /**
     * Fetch current invoice details from Xendit API (used for manual/localhost status sync).
     *
     * @return array<string, mixed>
     */
    public function getInvoice(string $invoiceId): array
    {
        $invoiceId = trim($invoiceId);
        if ($invoiceId === '') {
            throw new AppError('ID invoice Xendit tidak tersedia', 422);
        }

        return $this->request('GET', '/v2/invoices/' . rawurlencode($invoiceId));
    }

    /**
     * Expire an active Xendit invoice (best-effort when order is cancelled).
     */
    public function expireInvoice(string $invoiceId): void
    {
        $invoiceId = trim($invoiceId);
        if ($invoiceId === '' || $this->config->xenditSecretKey === '') {
            return;
        }

        try {
            $this->request('POST', '/invoices/' . rawurlencode($invoiceId) . '/expire!');
        } catch (Throwable $e) {
            log_message('warning', 'Xendit expireInvoice failed for {id}: {msg}', [
                'id'  => $invoiceId,
                'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Verify Xendit webhook callback token (x-callback-token header).
     */
    public function verifyWebhookToken(?string $token): bool
    {
        $expected = $this->config->xenditWebhookToken;
        if ($expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $jsonBody = null): array
    {
        $secretKey = $this->config->xenditSecretKey;
        if ($secretKey === '') {
            throw new AppError('Xendit Secret Key belum dikonfigurasi di .env (xendit.secretKey)', 500);
        }

        $client = $this->http ?? Services::curlrequest([
            'timeout'     => 15,
            'http_errors' => false,
        ]);

        $url     = $this->config->xenditApiBaseUrl . $path;
        $options = [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($secretKey . ':'),
                'Accept'        => 'application/json',
            ],
            'http_errors' => false,
        ];

        if ($jsonBody !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body']                    = json_encode($jsonBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        try {
            $response = $client->request($method, $url, $options);
        } catch (Throwable $e) {
            log_message('error', 'Xendit HTTP error: {msg}', ['msg' => $e->getMessage()]);
            throw new AppError('Tidak dapat terhubung ke gateway pembayaran Xendit', 502);
        }

        $status = $response->getStatusCode();
        $body   = (string) $response->getBody();
        $parsed = json_decode($body, true);
        $parsed = is_array($parsed) ? $parsed : [];

        if ($status < 200 || $status >= 300) {
            $msg = (string) ($parsed['message'] ?? "Xendit mengembalikan HTTP {$status}");
            log_message('error', 'Xendit API error ({status}): {body}', ['status' => $status, 'body' => $body]);
            throw new AppError('Gateway pembayaran Xendit gagal: ' . $msg, 502);
        }

        return $parsed;
    }
}
