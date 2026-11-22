<?php

namespace App\Services;

class RunTokenService
{
    /**
     * Issue a stateless HMAC-SHA256 signed run token for anti-cheat timing & origin checks.
     *
     * @return array{run_token: string, issued_at_ms: int, expires_in_seconds: int}
     */
    public function issue(string $shareCode, string $clientIp): array
    {
        $issuedAtMs = (int) round(microtime(true) * 1000);
        $ttlSeconds = (int) config('packetflow.run_token_ttl_seconds', 7200);

        $payload = [
            'sc' => strtoupper($shareCode),
            'iat' => $issuedAtMs,
            'exp' => $issuedAtMs + ($ttlSeconds * 1000),
            'nonce' => bin2hex(random_bytes(8)),
            'iph' => substr(hash('sha256', $clientIp.'|'.$this->signingSecret()), 0, 16),
        ];

        $encodedPayload = $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $encodedPayload, $this->signingSecret());

        return [
            'run_token' => $encodedPayload.'.'.$signature,
            'issued_at_ms' => $issuedAtMs,
            'expires_in_seconds' => $ttlSeconds,
        ];
    }

    /**
     * Verify HMAC signature, share_code binding, and expiration window.
     *
     * @return array{
     *   valid: bool,
     *   reason: ?string,
     *   issued_at_ms: ?int,
     *   server_elapsed_ms: ?int,
     *   nonce: ?string
     * }
     */
    public function verify(string $token, string $expectedShareCode): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return $this->fail('Malformed run token format.');
        }

        [$encodedPayload, $providedSignature] = $parts;
        if ($encodedPayload === '' || $providedSignature === '') {
            return $this->fail('Empty run token segment.');
        }

        $expectedSignature = hash_hmac('sha256', $encodedPayload, $this->signingSecret());
        if (! hash_equals($expectedSignature, $providedSignature)) {
            return $this->fail('Invalid HMAC signature on run token.');
        }

        $rawJson = $this->base64UrlDecode($encodedPayload);
        $payload = json_decode($rawJson, true);
        if (! is_array($payload)) {
            return $this->fail('Unreadable run token payload.');
        }

        $tokenShareCode = strtoupper((string) ($payload['sc'] ?? ''));
        if ($tokenShareCode !== strtoupper($expectedShareCode)) {
            return $this->fail('Run token was issued for a different level.');
        }

        $nowMs = (int) round(microtime(true) * 1000);
        $issuedAtMs = (int) ($payload['iat'] ?? 0);
        $expiresAtMs = (int) ($payload['exp'] ?? 0);

        if ($issuedAtMs <= 0 || $issuedAtMs > $nowMs + 5000) {
            return $this->fail('Run token timestamp is invalid.');
        }

        if ($expiresAtMs < $nowMs) {
            return $this->fail('Run token has expired. Please restart the level.');
        }

        return [
            'valid' => true,
            'reason' => null,
            'issued_at_ms' => $issuedAtMs,
            'server_elapsed_ms' => max(100, $nowMs - $issuedAtMs),
            'nonce' => (string) ($payload['nonce'] ?? ''),
        ];
    }

    private function fail(string $reason): array
    {
        return [
            'valid' => false,
            'reason' => $reason,
            'issued_at_ms' => null,
            'server_elapsed_ms' => null,
            'nonce' => null,
        ];
    }

    private function signingSecret(): string
    {
        return (string) config('app.key', 'packetflow-fallback-secret');
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
