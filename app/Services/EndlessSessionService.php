<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Throwable;

class EndlessSessionService
{
    /**
     * Sign a generated Endless board into a stateless HMAC-SHA256 token + encrypted hint token.
     * Zero database bloat while remaining 100% tamper-proof.
     *
     * @param  array<string, mixed>  $generated
     * @return array{endless_token: string, hint_token: string, issued_at_ms: int, expires_in_seconds: int}
     */
    public function issue(array $generated, string $clientIp): array
    {
        $issuedAtMs = (int) round(microtime(true) * 1000);
        $ttlSeconds = (int) config('packetflow.run_token_ttl_seconds', 7200);

        $payload = [
            'stage' => (int) $generated['stage'],
            'grid_size' => (int) $generated['grid_size'],
            'difficulty' => (string) $generated['difficulty'],
            'optimal_coverage' => (int) $generated['optimal_coverage'],
            'board_config' => $generated['board_config'],
            'iat' => $issuedAtMs,
            'exp' => $issuedAtMs + ($ttlSeconds * 1000),
            'nonce' => bin2hex(random_bytes(8)),
            'iph' => substr(hash('sha256', $clientIp.'|'.$this->signingSecret()), 0, 16),
        ];

        $encodedPayload = $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $encodedPayload, $this->signingSecret());

        $hintToken = Crypt::encryptString((string) json_encode([
            'stage' => (int) $generated['stage'],
            'solution' => $generated['verified_solution'],
            'exp' => $issuedAtMs + ($ttlSeconds * 1000),
        ], JSON_UNESCAPED_SLASHES));

        return [
            'endless_token' => $encodedPayload.'.'.$signature,
            'hint_token' => $hintToken,
            'issued_at_ms' => $issuedAtMs,
            'expires_in_seconds' => $ttlSeconds,
        ];
    }

    /**
     * Verify HMAC signature & expiration of an endless_token and recover the authoritative board.
     *
     * @return array{
     *   valid: bool,
     *   reason: ?string,
     *   stage: ?int,
     *   grid_size: ?int,
     *   difficulty: ?string,
     *   optimal_coverage: ?int,
     *   board_config: ?array<string, mixed>,
     *   server_elapsed_ms: ?int,
     *   nonce: ?string
     * }
     */
    public function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return $this->fail('Malformed endless token format.');
        }

        [$encodedPayload, $providedSig] = $parts;
        $expectedSig = hash_hmac('sha256', $encodedPayload, $this->signingSecret());
        if (! hash_equals($expectedSig, $providedSig)) {
            return $this->fail('Invalid HMAC signature on endless token.');
        }

        $payload = json_decode($this->base64UrlDecode($encodedPayload), true);
        if (! is_array($payload) || ! isset($payload['board_config'], $payload['grid_size'])) {
            return $this->fail('Corrupted endless token payload.');
        }

        $nowMs = (int) round(microtime(true) * 1000);
        $issuedAtMs = (int) ($payload['iat'] ?? 0);
        $expiresAtMs = (int) ($payload['exp'] ?? 0);

        if ($issuedAtMs <= 0 || $issuedAtMs > $nowMs + 5000) {
            return $this->fail('Invalid endless token timestamp.');
        }

        if ($expiresAtMs < $nowMs) {
            return $this->fail('Endless session expired. Generate a fresh map.');
        }

        return [
            'valid' => true,
            'reason' => null,
            'stage' => (int) ($payload['stage'] ?? 1),
            'grid_size' => (int) $payload['grid_size'],
            'difficulty' => (string) ($payload['difficulty'] ?? 'medium'),
            'optimal_coverage' => (int) ($payload['optimal_coverage'] ?? 100),
            'board_config' => $payload['board_config'],
            'server_elapsed_ms' => max(100, $nowMs - $issuedAtMs),
            'nonce' => (string) ($payload['nonce'] ?? ''),
        ];
    }

    /**
     * Decrypt an opaque hint_token and return ONLY ONE color path.
     *
     * @param  array<int, string>  $excludeColors
     * @return array{valid: bool, color?: string, path?: array<int, array{0: int, 1: int}>, reason?: string}
     */
    public function extractOneHint(string $hintToken, array $excludeColors = []): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($hintToken), true);
        } catch (Throwable) {
            return ['valid' => false, 'reason' => 'Hint token tidak valid atau kedaluwarsa.'];
        }

        if (! is_array($decoded) || ! is_array($decoded['solution'] ?? null)) {
            return ['valid' => false, 'reason' => 'Data hint tidak terbaca.'];
        }

        $solution = $decoded['solution'];
        $exclude = array_map('strtolower', $excludeColors);

        $chosenColor = null;
        foreach (array_keys($solution) as $color) {
            if (! in_array(strtolower((string) $color), $exclude, true)) {
                $chosenColor = (string) $color;
                break;
            }
        }
        if ($chosenColor === null && count($solution) > 0) {
            $chosenColor = (string) array_key_first($solution);
        }

        if ($chosenColor === null) {
            return ['valid' => false, 'reason' => 'Tidak ada hint tersedia.'];
        }

        return [
            'valid' => true,
            'color' => $chosenColor,
            'path' => $solution[$chosenColor],
        ];
    }

    private function fail(string $reason): array
    {
        return [
            'valid' => false,
            'reason' => $reason,
            'stage' => null,
            'grid_size' => null,
            'difficulty' => null,
            'optimal_coverage' => null,
            'board_config' => null,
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
