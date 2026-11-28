<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class SignedToken
{
    /**
     * Issue an HMAC-signed, expiring token for service-to-service use.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function issue(array $payload, string $secret, int $ttlSeconds): string
    {
        $payload['iat'] = now()->timestamp;
        $payload['exp'] = now()->addSeconds($ttlSeconds)->timestamp;

        $encoded = static::base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = static::base64UrlEncode(hash_hmac('sha256', $encoded, $secret, true));

        return 'v1.'.$encoded.'.'.$signature;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function verify(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3 || $parts[0] !== 'v1') {
            return null;
        }

        [, $encoded, $signature] = $parts;

        $expected = static::base64UrlEncode(hash_hmac('sha256', $encoded, $secret, true));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(static::base64UrlDecode($encoded), true);

        if (! is_array($payload)) {
            return null;
        }

        if (! isset($payload['exp']) || Carbon::now()->timestamp > (int) $payload['exp']) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
