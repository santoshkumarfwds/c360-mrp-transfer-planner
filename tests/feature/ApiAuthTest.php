<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Firebase\JWT\JWT;

/**
 * JWT login and Bearer authentication through the real routes and filters.
 */
final class ApiAuthTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = null;
    protected $seed      = 'DatabaseSeeder';
    protected $basePath  = APPPATH . 'Database';

    protected function setUp(): void
    {
        parent::setUp();
        \App\Libraries\AuthContext::setBearerUser(null);
        // Failed-login counter for the test client's IP.
        foreach (['0.0.0.0', '127.0.0.1', '::1'] as $ip) {
            \App\Libraries\LoginThrottle::clear('api', $ip);
        }
    }

    private function login(string $employeeId, string $password = 'demo123')
    {
        return $this->withBodyFormat('json')->post('api/auth/login', ['employee_id' => $employeeId, 'password' => $password]);
    }

    private function token(string $employeeId): string
    {
        return json_decode($this->login($employeeId)->getJSON(), true)['token'];
    }

    private function getWith(string $token, string $path)
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}"])->get($path);
    }

    private function claims(array $override = []): array
    {
        return $override + [
            'sub' => '2', 'emp' => 'SC10482', 'name' => 'Demo Planner', 'roles' => ['planner'], 'projects' => [],
            'iat' => time(), 'exp' => time() + 600,
        ];
    }

    public function testLoginReturnsTokenWithRoles(): void
    {
        $res = $this->login('SC20001');
        $res->assertStatus(200);

        $body = json_decode($res->getJSON(), true);
        $this->assertSame('Bearer', $body['tokenType']);
        $this->assertSame(['project_manager'], $body['user']['roles']);
        $this->assertCount(1, $body['user']['projects']);
        $this->assertGreaterThan(0, $body['expiresIn']);
    }

    public function testWrongPasswordIs401(): void
    {
        $this->login('SC10482', 'wrong')->assertStatus(401);
    }

    public function testValidTokenOpensTheApi(): void
    {
        $res = $this->getWith($this->token('SC10482'), 'api/mrp/gaps?week=2026-W49');
        $res->assertStatus(200);
        $this->assertSame(79, json_decode($res->getJSON(), true)['kpis']['short']);
    }

    public function testExpiredTokenIs401(): void
    {
        $jwt = JWT::encode($this->claims(['iat' => time() - 7200, 'exp' => time() - 3600]), env('jwt.secret'), 'HS256');

        $res = $this->getWith($jwt, 'api/mrp/gaps');
        $res->assertStatus(401);
        $this->assertSame('UNAUTHENTICATED', json_decode($res->getJSON(), true)['error']);
    }

    public function testTamperedTokenIs401(): void
    {
        [$h, $p, $s] = explode('.', $this->token('SC20001'));
        // Same signature, payload upgraded to admin.
        $payload = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        $payload['roles'] = ['admin'];
        $forged  = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');

        $this->getWith("{$h}.{$forged}.{$s}", 'api/mrp/gaps')->assertStatus(401);
    }

    public function testTokenSignedWithAnotherSecretIs401(): void
    {
        $jwt = JWT::encode($this->claims(), str_repeat('x', 64), 'HS256');

        $this->getWith($jwt, 'api/mrp/gaps')->assertStatus(401);
    }

    public function testNoCredentialsIs401(): void
    {
        $this->get('api/mrp/gaps')->assertStatus(401);
    }

    public function testRoleFromTokenIsEnforced(): void
    {
        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $this->token('SC20001')])
            ->post('api/mrp/transfers', ['proposal_id' => 1]);

        $res->assertStatus(403);
        $this->assertSame('FORBIDDEN', json_decode($res->getJSON(), true)['error']);
    }

    public function testBearerRequestsSkipCsrfButStillAuthenticate(): void
    {
        // POST without any CSRF token: allowed because it carries a valid Bearer token.
        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $this->token('SC10482')])
            ->post('api/mrp/transfers', ['proposal_id' => 1]);

        $res->assertStatus(201);
        $this->assertMatchesRegularExpression('/TR-\d{4}-0042 raised/', json_decode($res->getJSON(), true)['message']);
    }

    public function testSuccessfulLoginsAreNotLimited(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->login('SC10482')->assertStatus(200);
        }
    }

    public function testLoginIsBlockedAfterFiveFailuresPerMinute(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->login('SC10482', 'wrong')->assertStatus(401);
        }

        $res = $this->login('SC10482'); // even the right password is refused now
        $res->assertStatus(429);
        $this->assertSame('TOO_MANY_ATTEMPTS', json_decode($res->getJSON(), true)['error']);
    }
}
