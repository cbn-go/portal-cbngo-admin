<?php

declare(strict_types=1);

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging HTTP v1 (Android + iOS via APNs no console Firebase).
 */
final class FcmPushSender implements PushSender
{
    public function send(string $deviceToken, PushMessage $message): PushSendResult
    {
        try {
            $credentials = $this->credentials();
            $projectId = (string) (config('push.fcm.project_id') ?: ($credentials['project_id'] ?? ''));

            if ($projectId === '') {
                throw new RuntimeException('FCM_PROJECT_ID (ou project_id no JSON) não configurado.');
            }

            $accessToken = $this->accessToken($credentials);
            $stringData = [];
            foreach ($message->data as $key => $value) {
                $stringData[(string) $key] = (string) $value;
            }

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $deviceToken,
                        'notification' => [
                            'title' => $message->title,
                            'body' => $message->body,
                        ],
                        'data' => $stringData,
                    ],
                ]);

            if ($response->successful()) {
                return PushSendResult::success('fcm');
            }

            /** @var array<string, mixed> $body */
            $body = $response->json() ?? [];
            $error = is_array($body['error'] ?? null) ? $body['error'] : [];
            $status = is_string($error['status'] ?? null) ? $error['status'] : 'UNKNOWN';
            $errorMessage = is_string($error['message'] ?? null)
                ? $error['message']
                : ('HTTP '.$response->status());

            $invalidate = in_array($status, [
                'NOT_FOUND',
                'INVALID_ARGUMENT',
                'UNREGISTERED',
                'PERMISSION_DENIED',
            ], true) || str_contains(strtolower($errorMessage), 'registration-token-not-registered')
                || str_contains(strtolower($errorMessage), 'requested entity was not found');

            return PushSendResult::failure('fcm', $status, $errorMessage, $invalidate);
        } catch (\Throwable $e) {
            return PushSendResult::failure('fcm', 'exception', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $raw = config('push.fcm.credentials');

        if (! is_string($raw) || trim($raw) === '') {
            throw new RuntimeException('FCM_CREDENTIALS não configurado.');
        }

        $raw = trim($raw);

        if (is_file($raw)) {
            $json = file_get_contents($raw);
            if ($json === false) {
                throw new RuntimeException("Não foi possível ler FCM_CREDENTIALS em {$raw}.");
            }
        } elseif (str_starts_with($raw, '{')) {
            $json = $raw;
        } else {
            $decoded = base64_decode($raw, true);
            if ($decoded === false) {
                throw new RuntimeException('FCM_CREDENTIALS inválido (nem path, nem JSON, nem base64).');
            }
            $json = $decoded;
        }

        /** @var mixed $data */
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException('FCM_CREDENTIALS não é um JSON válido.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function accessToken(array $credentials): string
    {
        $cacheKey = 'push.fcm.access_token.'.hash('sha256', (string) ($credentials['client_email'] ?? 'unknown'));

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $clientEmail = (string) ($credentials['client_email'] ?? '');
        $privateKey = (string) ($credentials['private_key'] ?? '');
        if ($clientEmail === '' || $privateKey === '') {
            throw new RuntimeException('Service account sem client_email/private_key.');
        }

        $now = time();
        $jwtHeader = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $jwtClaim = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $unsigned = $jwtHeader.'.'.$jwtClaim;
        $signature = '';
        $ok = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $ok) {
            throw new RuntimeException('Falha ao assinar JWT FCM.');
        }

        $assertion = $unsigned.'.'.$this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->timeout(15)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Falha ao obter access token FCM: '.$response->body());
        }

        $accessToken = (string) $response->json('access_token');
        if ($accessToken === '') {
            throw new RuntimeException('Access token FCM vazio.');
        }

        Cache::put($cacheKey, $accessToken, now()->addMinutes(50));

        return $accessToken;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
