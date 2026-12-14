<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Notifications\FcmNotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmSenderEnabledTest extends TestCase
{
    use RefreshDatabase;

    private string $credentialsPath = '';

    protected function tearDown(): void
    {
        if ($this->credentialsPath !== '' && is_file($this->credentialsPath)) {
            unlink($this->credentialsPath);
        }

        parent::tearDown();
    }

    public function test_disabled_flag_keeps_stub_and_does_not_call_http(): void
    {
        config([
            'services.fcm.enabled' => false,
            'services.fcm.project_id' => 'demo-project',
            'services.fcm.credentials' => $this->writeCredentials(),
        ]);

        $user = User::factory()->create();
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => 'native-device-token',
            'platform' => 'android',
        ]);

        Http::fake();

        $sent = app(FcmNotificationSender::class)->sendToUsers([$user->id], 'Hello', 'Body', ['kind' => 'test']);

        $this->assertSame(1, $sent);
        Http::assertNothingSent();
    }

    public function test_enabled_without_credentials_stays_on_stub(): void
    {
        config([
            'services.fcm.enabled' => true,
            'services.fcm.project_id' => '',
            'services.fcm.credentials' => '',
        ]);

        $user = User::factory()->create();
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => 'native-device-token',
            'platform' => 'android',
        ]);

        Http::fake();

        $sent = app(FcmNotificationSender::class)->sendToUsers([$user->id], 'Hello', 'Body');

        $this->assertSame(1, $sent);
        Http::assertNothingSent();
    }

    public function test_enabled_with_service_account_posts_fcm_http_v1(): void
    {
        config([
            'services.fcm.enabled' => true,
            'services.fcm.project_id' => 'demo-project',
            'services.fcm.credentials' => $this->writeCredentials(),
        ]);

        $user = User::factory()->create();
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => 'native-device-token',
            'platform' => 'android',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.test-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/demo-project/messages/1',
            ], 200),
        ]);

        $sent = app(FcmNotificationSender::class)->sendToUsers(
            [$user->id],
            'Hello',
            'Body',
            ['kind' => 'test']
        );

        $this->assertSame(1, $sent);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://oauth2.googleapis.com/token'
                && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && is_string($request['assertion'])
                && $request['assertion'] !== '';
        });
        Http::assertSent(function ($request) {
            return $request->url() === 'https://fcm.googleapis.com/v1/projects/demo-project/messages:send'
                && $request['message']['token'] === 'native-device-token'
                && $request['message']['notification']['title'] === 'Hello'
                && $request['message']['data']['kind'] === 'test';
        });
    }

    private function writeCredentials(): string
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ] + $this->opensslConfig());

        $this->assertNotFalse($key, 'OpenSSL could not generate a test service-account key: '.openssl_error_string());
        $this->assertTrue(openssl_pkey_export($key, $private, null, $this->opensslConfig()));

        $this->credentialsPath = storage_path('framework/testing-fcm-'.uniqid('', true).'.json');
        file_put_contents($this->credentialsPath, json_encode([
            'type' => 'service_account',
            'project_id' => 'demo-project',
            'client_email' => 'fcm-test@demo-project.iam.gserviceaccount.com',
            'private_key' => $private,
        ]));

        return $this->credentialsPath;
    }

    /**
     * @return array{config?: string}
     */
    private function opensslConfig(): array
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf',
            dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'openssl.cnf',
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return ['config' => $path];
            }
        }

        return [];
    }
}
