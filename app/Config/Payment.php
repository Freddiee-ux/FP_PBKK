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

        $this->driver                   = strtolower($this->firstEnv(['payment.driver', 'payment_driver', 'PAYMENT_DRIVER'], $this->driver));
        $this->hmacSecret               = $this->firstEnv(['payment.hmacSecret', 'payment_hmacSecret', 'PAYMENT_HMAC_SECRET'], $this->hmacSecret);
        $this->xenditSecretKey          = $this->firstEnv(['xendit.secretKey', 'xendit_secretKey', 'XENDIT_SECRET_KEY'], $this->xenditSecretKey);
        $this->xenditWebhookToken       = $this->firstEnv(['xendit.webhookToken', 'xendit_webhookToken', 'XENDIT_WEBHOOK_TOKEN'], $this->xenditWebhookToken);
        $this->xenditApiBaseUrl         = rtrim($this->firstEnv(['xendit.apiBaseUrl', 'xendit_apiBaseUrl', 'XENDIT_API_BASE_URL'], $this->xenditApiBaseUrl), '/');
        $this->xenditSuccessRedirectUrl = $this->firstEnv(['xendit.successRedirectUrl', 'xendit_successRedirectUrl', 'XENDIT_SUCCESS_REDIRECT_URL'], $this->xenditSuccessRedirectUrl);
        $this->xenditFailureRedirectUrl = $this->firstEnv(['xendit.failureRedirectUrl', 'xendit_failureRedirectUrl', 'XENDIT_FAILURE_REDIRECT_URL'], $this->xenditFailureRedirectUrl);
    }

    /**
     * @param list<string> $keys
     */
    private function firstEnv(array $keys, string $default): string
    {
        foreach ($keys as $key) {
            $val = env($key);
            if ($val !== null && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }

        return $default;
    }

    public function activeMethod(): string
    {
        return $this->driver === 'xendit' ? 'XENDIT' : 'SIMULATOR';
    }
}
