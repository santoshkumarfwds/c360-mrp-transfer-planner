<?php

namespace App\Libraries;

/**
 * Brute-force guard: after 5 failed sign-ins from one IP within a minute, further
 * attempts (even correct ones) are refused until the minute passes.
 * Successful sign-ins are not counted, so normal use never trips it.
 */
final class LoginThrottle
{
    public const MAX_FAILURES = 5;
    public const WINDOW       = MINUTE;

    public static function tooMany(string $scope, string $ip): bool
    {
        return (int) (cache(self::key($scope, $ip)) ?? 0) >= self::MAX_FAILURES;
    }

    public static function fail(string $scope, string $ip): void
    {
        $key = self::key($scope, $ip);
        cache()->save($key, (int) (cache($key) ?? 0) + 1, self::WINDOW);
    }

    public static function clear(string $scope, string $ip): void
    {
        cache()->delete(self::key($scope, $ip));
    }

    private static function key(string $scope, string $ip): string
    {
        return 'loginfail_' . $scope . '_' . md5($ip);
    }
}
