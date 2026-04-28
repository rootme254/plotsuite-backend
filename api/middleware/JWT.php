<?php
// =============================================================
// Lightweight JWT helper — no Composer required
// Supports HS256 only (sufficient for this project)
// =============================================================

class JWT
{
    // ---- Encode -------------------------------------------
    public static function encode(array $payload, string $secret): string
    {
        $header  = self::base64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64url(json_encode($payload));
        $sig     = self::base64url(hash_hmac('sha256', "$header.$payload", $secret, true));
        return "$header.$payload.$sig";
    }

    // ---- Decode (throws on failure) -----------------------
    public static function decode(string $token, string $secret): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Invalid token structure');
        }

        [$header, $payload, $sig] = $parts;

        $expected = self::base64url(hash_hmac('sha256', "$header.$payload", $secret, true));
        if (!hash_equals($expected, $sig)) {
            throw new RuntimeException('Invalid token signature');
        }

        $data = json_decode(self::base64url_decode($payload), true);
        if (!$data) {
            throw new RuntimeException('Invalid token payload');
        }

        if (isset($data['exp']) && $data['exp'] < time()) {
            throw new RuntimeException('Token expired');
        }

        return $data;
    }

    // ---- Helpers ------------------------------------------
    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64url_decode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
    }
}
