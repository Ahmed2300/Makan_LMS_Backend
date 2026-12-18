<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Config::set('makan.captcha.enabled', true);
        Config::set('services.turnstile.secret_key', 'test-turnstile-secret');
        Config::set('services.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
    }

    /**
     * @return array<string, array{uri: string, payload: callable(int): array<string, mixed>}>
     */
    private function registrationEndpoints(): array
    {
        return [
            'agent' => [
                'uri' => '/api/v1/auth/register/agent',
                'payload' => fn (int $n): array => [
                    'name' => "Agent {$n}",
                    'email' => "agent{$n}@example.com",
                    'phone' => '+20105551'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                    'password' => 'Secret#2026!',
                    'terms_accepted' => true,
                ],
            ],
            'teacher' => [
                'uri' => '/api/v1/auth/register/teacher',
                'payload' => fn (int $n): array => [
                    'name' => "Teacher {$n}",
                    'email' => "teacher{$n}@example.com",
                    'phone' => '+20105552'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                    'password' => 'Secret#2026!',
                    'terms_accepted' => true,
                ],
            ],
            'parent' => [
                'uri' => '/api/v1/auth/register/parent',
                'payload' => fn (int $n): array => [
                    'name' => "Parent {$n}",
                    'email' => "parent{$n}@example.com",
                    'phone' => '+20105553'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                    'password' => 'Secret#2026!',
                    'terms_accepted' => true,
                ],
            ],
            'student' => [
                'uri' => '/api/v1/auth/register/student',
                'payload' => fn (int $n): array => [
                    'name' => "Student {$n}",
                    'email' => "student{$n}@example.com",
                    'phone' => '+20105554'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                    'password' => 'Secret#2026!',
                    'birth_date' => '2007-01-15',
                    'grade_level' => 'الصف الثاني الثانوي',
                    'terms_accepted' => true,
                ],
            ],
        ];
    }

    public function test_missing_or_empty_turnstile_token_is_rejected_on_all_4_endpoints(): void
    {
        Http::fake();

        $i = 1;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $this->postJson($ep['uri'], $payload)->assertStatus(422);

            $payloadEmpty = ($ep['payload'])($i++);
            $payloadEmpty['cf_turnstile_response'] = '   ';
            $this->postJson($ep['uri'], $payloadEmpty)->assertStatus(422);
        }

        Http::assertNothingSent();
    }

    public function test_invalid_turnstile_token_is_rejected_on_all_4_endpoints(): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false], 200),
        ]);

        $i = 10;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $payload['cf_turnstile_response'] = 'bad-token';
            $this->postJson($ep['uri'], $payload)->assertStatus(422);
        }
    }

    public function test_cloudflare_http_error_or_timeout_fails_closed_on_all_4_endpoints(): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['error' => 'upstream'], 500),
        ]);

        $i = 20;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $payload['cf-turnstile-response'] = 'valid-looking-token';
            $this->postJson($ep['uri'], $payload)->assertStatus(422);
        }

        Http::fake([
            'challenges.cloudflare.com/*' => function (): void {
                throw new ConnectionException('cURL timeout');
            },
        ]);

        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $payload['cf_turnstile_response'] = 'valid-looking-token';
            $this->postJson($ep['uri'], $payload)->assertStatus(422);
        }
    }

    public function test_missing_secret_key_fails_closed_when_captcha_enabled(): void
    {
        Config::set('services.turnstile.secret_key', '');
        Http::fake();

        $i = 30;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $payload['cf_turnstile_response'] = 'any-token';
            $this->postJson($ep['uri'], $payload)->assertStatus(422);
        }

        Http::assertNothingSent();
    }

    public function test_valid_turnstile_token_succeeds_with_underscore_and_hyphen_keys_on_all_4_endpoints(): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => true], 200),
        ]);

        $i = 40;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload1 = ($ep['payload'])($i++);
            $payload1['cf_turnstile_response'] = 'good-token-1';
            $this->postJson($ep['uri'], $payload1)->assertStatus(201);

            $payload2 = ($ep['payload'])($i++);
            $payload2['cf-turnstile-response'] = 'good-token-2';
            $this->postJson($ep['uri'], $payload2)->assertStatus(201);
        }
    }

    public function test_captcha_can_be_explicitly_disabled_for_local_testing(): void
    {
        Config::set('makan.captcha.enabled', false);
        Http::fake();

        $i = 60;
        foreach ($this->registrationEndpoints() as $ep) {
            $payload = ($ep['payload'])($i++);
            $this->postJson($ep['uri'], $payload)->assertStatus(201);
        }

        Http::assertNothingSent();
    }
}
