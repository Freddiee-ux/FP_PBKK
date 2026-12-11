<?php

namespace Tests\Support;

use App\Database\Seeds\DatabaseSeeder;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

abstract class ApiTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;
    protected $seed        = DatabaseSeeder::class;

    protected string $csrfToken = 'test_csrf_token_1234567890abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        \Config\Services::resetSingle('throttler');
        \Config\Services::resetSingle('security');
        Time::setTestNow();
        $this->db->table('system_settings')
            ->where('setting_key', 'service_fee')
            ->update(['value' => '2000']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    protected function userByEmail(string $email): array
    {
        return $this->db->table('users u')
            ->select('u.*, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.email', $email)
            ->get()
            ->getRowArray();
    }

    /**
     * @return array<string, mixed>
     */
    protected function sessionFor(?string $email): array
    {
        $sess = ['csrf_test_name' => $this->csrfToken];
        if ($email !== null) {
            $u = $this->userByEmail($email);
            $sess['user_id']   = (int) $u['id'];
            $sess['role_name'] = $u['role_name'];
        }
        return $sess;
    }

    protected function postAs(?string $email, string $uri, array $params = []): TestResponse
    {
        \Config\Services::resetSingle('security');
        $params['csrf_test_name'] = $this->csrfToken;
        return $this->withSession($this->sessionFor($email))
            ->withHeaders(['X-CSRF-TOKEN' => $this->csrfToken])
            ->post($uri, $params);
    }

    protected function putAs(?string $email, string $uri, array $params = []): TestResponse
    {
        \Config\Services::resetSingle('security');
        return $this->withSession($this->sessionFor($email))
            ->withHeaders(['X-CSRF-TOKEN' => $this->csrfToken, 'Content-Type' => 'application/json'])
            ->withBody(json_encode($params))
            ->put($uri);
    }

    protected function deleteAs(?string $email, string $uri): TestResponse
    {
        \Config\Services::resetSingle('security');
        return $this->withSession($this->sessionFor($email))
            ->withHeaders(['X-CSRF-TOKEN' => $this->csrfToken])
            ->delete($uri);
    }

    protected function postJsonAs(?string $email, string $uri, array $params = []): TestResponse
    {
        \Config\Services::resetSingle('security');
        return $this->withSession($this->sessionFor($email))
            ->withHeaders(['X-CSRF-TOKEN' => $this->csrfToken, 'Content-Type' => 'application/json'])
            ->withBody(json_encode($params))
            ->post($uri);
    }

    protected function postWebhook(string $rawBody, ?string $signature): TestResponse
    {
        \Config\Services::resetSingle('security');
        $headers = ['Content-Type' => 'application/json'];
        if ($signature !== null) {
            $headers['X-Signature'] = $signature;
        }
        return $this->withHeaders($headers)
            ->withBody($rawBody)
            ->post('/webhooks/payment');
    }

    protected function getAs(?string $email, string $uri): TestResponse
    {
        return $this->withSession($this->sessionFor($email))->get($uri);
    }
}
