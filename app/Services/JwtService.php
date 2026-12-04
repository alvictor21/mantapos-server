<?php

namespace App\Services;

class JwtService
{
    /**
     * Get the secret key for signing tokens.
     */
    private static function getSecret(): string
    {
        return config('app.key') ?: 'MantaPOS-Supreme-Secret-Key-2026';
    }

    /**
     * Generate standard RFC 7519 JSON Web Token (HS256).
     *
     * @param array $payload
     * @param int $ttlSeconds (default 24 hours / 86400s)
     * @return string
     */
    public static function encode(array $payload, int $ttlSeconds = 86400): string
    {
        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256',
        ];

        $issuedAt = time();
        $expireAt = $issuedAt + $ttlSeconds;

        $payload['iat'] = $issuedAt;
        $payload['exp'] = $expireAt;

        $base64UrlHeader = self::base64UrlEncode(json_encode($header));
        $base64UrlPayload = self::base64UrlEncode(json_encode($payload));

        $signature = hash_hmac('sha256', "{$base64UrlHeader}.{$base64UrlPayload}", self::getSecret(), true);
        $base64UrlSignature = self::base64UrlEncode($signature);

        return "{$base64UrlHeader}.{$base64UrlPayload}.{$base64UrlSignature}";
    }

    /**
     * Decode and verify JWT token.
     *
     * @param string $token
     * @return array|null
     */
    public static function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        // Verify Signature
        $expectedSignature = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", self::getSecret(), true);
        $expectedSignatureB64 = self::base64UrlEncode($expectedSignature);

        if (!hash_equals($expectedSignatureB64, $signatureB64)) {
            return null;
        }

        // Decode Payload
        $payloadJson = self::base64UrlDecode($payloadB64);
        $payload = json_decode($payloadJson, true);

        if (!$payload || !is_array($payload)) {
            return null;
        }

        // Check Expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return null; // Token expired
        }

        return $payload;
    }

    /**
     * Helper: Base64Url encode.
     */
    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Helper: Base64Url decode.
     */
    private static function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
