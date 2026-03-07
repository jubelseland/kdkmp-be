<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebaseService
{
    protected string $fcmUrl = 'https://fcm.googleapis.com/v1/projects/';
    protected string $projectId;
    protected string $clientEmail;
    protected string $privateKey;

    public function __construct()
    {
        $this->projectId   = config('firebase.project_id')
            ?? throw new \Exception('FIREBASE_PROJECT_ID not set');

        $this->clientEmail = config('firebase.client_email')
            ?? throw new \Exception('FIREBASE_CLIENT_EMAIL not set');

        $this->privateKey  = config('firebase.private_key')
            ?? throw new \Exception('FIREBASE_PRIVATE_KEY not set');
    }

    /**
     * 🔐 Generate OAuth2 Access Token (FCM HTTP v1)
     */
    protected function getAccessToken(): string
    {
        $jwtHeader = base64_encode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));

        $now = time();

        $jwtPayload = base64_encode(json_encode([
            'iss'   => $this->clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        openssl_sign(
            "$jwtHeader.$jwtPayload",
            $signature,
            $this->privateKey,
            'sha256'
        );

        $jwt = "$jwtHeader.$jwtPayload." . base64_encode($signature);

        $response = Http::asForm()->post(
            'https://oauth2.googleapis.com/token',
            [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]
        );

        if ($response->failed()) {
            Log::error('Firebase OAuth Failed', $response->json());
            throw new \Exception('Failed to get Firebase access token');
        }

        return $response->json()['access_token'];
    }

    /**
     * 🔔 Kirim Notifikasi ke Device
     */
    public function sendNotification(
        string $token,
        string $title,
        string $body,
        array $data = []
    ) {
        $accessToken = $this->getAccessToken();

        $response = Http::withToken($accessToken)
            ->post($this->fcmUrl . $this->projectId . '/messages:send', [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body'  => $body,
                    ],
                    'data' => $data,
                ],
            ]);

        if ($response->failed()) {
            Log::error('FCM Send Failed', $response->json());
        }

        return $response->json();
    }
}