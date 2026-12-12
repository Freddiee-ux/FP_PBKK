<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Payment extends BaseConfig
{
    /**
     * Active online payment driver: 'xendit' or 'simulator'.
     * Defaults to 'simulator' when unset so existing local tests work without API keys.
     */
    public string $driver = 'simulator';

    /**
     * Shared HMAC secret for the generic/simulator webhook (/webhooks/payment).
     */
    public string $hmacSecret = 'dev-secret';

    /**
     * Xendit API secret key (xnd_development_... or xnd_production_...).
     */
    public string $xenditSecretKey = '';

    /**
     * Xendit Webhook Verification Token (header: x-callback-token).
     */
    public string $xenditWebhookToken = '';

    /**
     * Xendit API base URL.
     */
    public string $xenditApiBaseUrl = 'https://api.xendit.co';

    /**
     * Optional override for redirect URLs after Xendit checkout.
     * Leave empty to automatically redirect back to /pesanan/{order_code}.
     */
    public string $xenditSuccessRedirectUrl = '';
    public string $xenditFailureRedirectUrl = '';

    public function __construct()
    {
        parent::__construct();

        $this->driver                   = strtolower(trim((string) env('payment.driver', $this->driver)));
        $this->hmacSecret               = (string) env('payment.hmacSecret', $this->hmacSecret);
        $this->xenditSecretKey          = trim((string) env('xendit.secretKey', $this->xenditSecretKey));
        $this->xenditWebhookToken       = trim((string) env('xendit.webhookToken', $this->xenditWebhookToken));
        $this->xenditApiBaseUrl         = rtrim(trim((string) env('xendit.apiBaseUrl', $this->xenditApiBaseUrl)), '/');
        $this->xenditSuccessRedirectUrl = trim((string) env('xendit.successRedirectUrl', $this->xenditSuccessRedirectUrl));
        $this->xenditFailureRedirectUrl = trim((string) env('xendit.failureRedirectUrl', $this->xenditFailureRedirectUrl));
    }

    public function activeMethod(): string
    {
        return $this->driver === 'xendit' ? 'XENDIT' : 'SIMULATOR';
    }
}
