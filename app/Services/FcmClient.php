<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Minimal FCM HTTP v1 client using a Firebase service-account JSON.
 *
 * Put the key file (Firebase console → Project settings → Service accounts →
 * Generate new private key) on the server and point FCM_CREDENTIALS at it.
 * It must never be committed or shipped in the app.
 */
class FcmClient
{
    /** Result markers for send(). */
    public const SENT         = 'sent';
    public const UNREGISTERED = 'unregistered'; // caller should delete the token
    public const FAILED       = 'failed';

    private ?array $credentials = null;

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * Send one message to one device token.
     *
     * @return array{status: string, message_id?: string, error?: string}
     */
    public function send(
        string $token,
        string $title,
        string $body,
        array $data = [],
        string $channelId = 'orders',
        bool $highPriority = false
    ): array {
        if (! $this->configured()) {
            return ['status' => self::FAILED, 'error' => 'FCM credentials not configured'];
        }

        $accessToken = $this->accessToken();
        if (! $accessToken) {
            return ['status' => self::FAILED, 'error' => 'Could not obtain FCM access token'];
        }

        // FCM rule: every data value must be a string.
        $data = array_map('strval', $data);

        $message = [
            'token'        => $token,
            'notification' => ['title' => $title, 'body' => $body],
            'data'         => $data,
            'android'      => [
                'priority'     => $highPriority ? 'HIGH' : 'NORMAL',
                'notification' => ['channel_id' => $channelId],
            ],
            'apns'         => [
                'payload' => ['aps' => ['sound' => 'default']],
            ],
        ];

        $projectId = $this->credentials()['project_id'];

        try {
            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => $message,
                ]);
        } catch (\Throwable $e) {
            return ['status' => self::FAILED, 'error' => $e->getMessage()];
        }

        if ($response->successful()) {
            return ['status' => self::SENT, 'message_id' => $response->json('name')];
        }

        $errorStatus = $response->json('error.status');

        if (in_array($errorStatus, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)) {
            return ['status' => self::UNREGISTERED, 'error' => $errorStatus];
        }

        return [
            'status' => self::FAILED,
            'error'  => $errorStatus ?: ('HTTP ' . $response->status()),
        ];
    }

    private function credentials(): ?array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }

        $path = config('services.fcm.credentials');

        if (! $path || ! is_file($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json) || empty($json['project_id']) || empty($json['private_key']) || empty($json['client_email'])) {
            return null;
        }

        return $this->credentials = $json;
    }

    /** OAuth2 access token via a signed service-account JWT, cached ~50 minutes. */
    private function accessToken(): ?string
    {
        return Cache::remember('fcm_access_token', now()->addMinutes(50), function () {
            $creds = $this->credentials();
            $now   = time();

            $header = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->b64(json_encode([
                'iss'   => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => 'https://oauth2.googleapis.com/token',
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

            $signature = '';
            if (! openssl_sign("{$header}.{$claims}", $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
                logger()->error('FCM: could not sign service-account JWT.');
                return null;
            }

            $jwt = "{$header}.{$claims}." . $this->b64($signature);

            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);

            if (! $response->successful()) {
                logger()->error('FCM: token exchange failed: ' . $response->body());
                return null;
            }

            return $response->json('access_token');
        });
    }

    private function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
