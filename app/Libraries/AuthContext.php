<?php

namespace App\Libraries;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * Who is calling: the session user (browser pages) or the user in a Bearer JWT (API clients).
 * Shape: ['id', 'employee_id', 'name', 'role', 'via', 'projects' => list<int>].
 */
final class AuthContext
{
    private static ?array $bearerUser = null;

    public static function user(): ?array
    {
        return self::$bearerUser ?? session('user');
    }

    public static function setBearerUser(?array $user): void
    {
        self::$bearerUser = $user;
    }

    public static function ttl(): int
    {
        return (int) (env('jwt.ttlSeconds') ?: 3600);
    }

    /** HS256 token with the user's id, role and managed projects. */
    public static function issue(array $user): string
    {
        $now = time();

        return JWT::encode([
            'iss'      => base_url(),
            'sub'      => (string) $user['id'],
            'emp'      => $user['employee_id'],
            'name'     => $user['name'],
            'roles'    => [$user['role']],
            'projects' => $user['projects'],
            'iat'      => $now,
            'exp'      => $now + self::ttl(),
        ], self::secret(), 'HS256');
    }

    /** User array from a valid token, or null if missing, expired or tampered. */
    public static function fromToken(string $jwt): ?array
    {
        try {
            $c = JWT::decode($jwt, new Key(self::secret(), 'HS256'));
        } catch (Throwable) {
            return null;
        }

        return [
            'id'          => (int) $c->sub,
            'employee_id' => (string) $c->emp,
            'name'        => (string) $c->name,
            'role'        => (string) ($c->roles[0] ?? ''),
            'via'         => 'API token',
            'projects'    => array_map('intval', (array) ($c->projects ?? [])),
        ];
    }

    public static function bearer(\CodeIgniter\HTTP\RequestInterface $request): ?string
    {
        $h = $request->getHeaderLine('Authorization');

        return preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : null;
    }

    private static function secret(): string
    {
        $s = (string) (env('jwt.secret') ?? '');
        if (strlen($s) < 32) {
            throw new \RuntimeException('Set jwt.secret (32+ characters) in .env');
        }

        return $s;
    }
}
