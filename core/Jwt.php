<?php
declare(strict_types=1);

namespace App\Core;

final class Jwt
{
    public static function encode(array $claims): string
    {
        $secret = Env::get('JWT_SECRET', '');
        if ($secret === '') throw new \RuntimeException('JWT_SECRET belum diatur di .env.');
        $header = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_UNICODE));
        $signature = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));
        return "$header.$payload.$signature";
    }

    public static function decode(string $token): ?array
    {
        $secret = Env::get('JWT_SECRET', '');
        $parts = explode('.', $token);
        if ($secret === '' || count($parts) !== 3) return null;
        [$header, $payload, $signature] = $parts;
        $expected = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));
        if (!hash_equals($expected, $signature)) return null;
        $claims = json_decode((string) self::unb64($payload), true);
        if (!is_array($claims) || !isset($claims['exp']) || (int) $claims['exp'] < time()) return null;
        return $claims;
    }

    private static function b64(string|false $value): string
    {
        if ($value === false) throw new \RuntimeException('Gagal membuat token.');
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function unb64(string $value): string|false
    {
        return base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }
}
