<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends FCM HTTP v1 when services.fcm.enabled is true and a Google service-account
 * JSON is present. Otherwise logs the payload (stub) and does not call Google.
 */
class FcmNotificationSender
{
    public function sendToUsers(array $userIds, string $title, string $body, array $data = []): int
    {
        if ($userIds === []) {
            return 0;
        }

        $tokens = DeviceToken::query()
            ->whereIn('user_id', $userIds)
            ->whereNull('revoked_at')
            ->pluck('token')
            ->unique()
            ->values()
            ->all();

        if ($tokens === []) {
            Log::info('FCM (stub): no device tokens', ['user_ids' => $userIds, 'title' => $title]);

            return 0;
        }

        $live = $this->liveCredentials();
        if ($live === null) {
            Log::info('FCM (stub): would send', [
                'token_count' => count($tokens),
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);

            return count($tokens);
        }

        $accessToken = $this->accessToken($live['client_email'], $live['private_key']);
        if ($accessToken === null) {
            Log::warning('FCM access token unavailable; skipping send', [
                'token_count' => count($tokens),
                'title' => $title,
            ]);

            return 0;
        }

        $sent = 0;
        $url = 'https://fcm.googleapis.com/v1/projects/'.$live['project_id'].'/messages:send';

        foreach ($tokens as $token) {
            $message = [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'android' => [
                    'notification' => [
                        'channel_id' => 'default',
                    ],
                ],
            ];

            $stringData = $this->stringData($data);
            if ($stringData !== []) {
                $message['data'] = $stringData;
            }

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->post($url, ['message' => $message]);

            if ($response->successful()) {
                $sent++;

                continue;
            }

            Log::warning('FCM HTTP v1 send failed', [
                'status' => $response->status(),
                'title' => $title,
            ]);
        }

        return $sent;
    }

    public function sendToUser(User $user, string $title, string $body, array $data = []): int
    {
        return $this->sendToUsers([$user->id], $title, $body, $data);
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    private function liveCredentials(): ?array
    {
        if (! filter_var(config('services.fcm.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $projectId = config('services.fcm.project_id');
        $credentials = config('services.fcm.credentials');
        if (! is_string($projectId) || $projectId === '' || ! is_string($credentials) || $credentials === '') {
            return null;
        }

        $path = $this->credentialsPath($credentials);
        if (! is_file($path)) {
            Log::warning('FCM enabled but credentials file is missing; using stub');

            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json)) {
            Log::warning('FCM credentials JSON is unreadable; using stub');

            return null;
        }

        $clientEmail = $json['client_email'] ?? null;
        $privateKey = $json['private_key'] ?? null;
        if (! is_string($clientEmail) || $clientEmail === '' || ! is_string($privateKey) || $privateKey === '') {
            Log::warning('FCM credentials are missing client_email or private_key; using stub');

            return null;
        }

        return [
            'project_id' => $projectId,
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
        ];
    }

    private function credentialsPath(string $credentials): string
    {
        if (str_starts_with($credentials, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $credentials) === 1) {
            return $credentials;
        }

        return base_path($credentials);
    }

    private function accessToken(string $clientEmail, string $privateKey): ?string
    {
        $now = time();
        $header = $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64Url((string) json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $unsigned = $header.'.'.$claims;

        $signature = '';
        $signed = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $signed) {
            Log::warning('FCM service-account JWT could not be signed');

            return null;
        }

        $jwt = $unsigned.'.'.$this->base64Url($signature);

        $response = Http::asForm()
            ->acceptJson()
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful()) {
            Log::warning('FCM OAuth token exchange failed', ['status' => $response->status()]);

            return null;
        }

        $token = $response->json('access_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, string>
     */
    private function stringData(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $out[(string) $key] = (string) json_encode($value);

                continue;
            }
            if ($value === null) {
                continue;
            }
            $out[(string) $key] = (string) $value;
        }

        return $out;
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
