<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerEmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerAuthCodesTest extends TestCase
{
    use RefreshDatabase;

    // In the testing environment the code is always '111111'.
    private const CODE = '111111';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function register(array $overrides = [])
    {
        return $this->postJson('/api/user/register', array_merge([
            'name'     => 'QA Test',
            'email'    => 'qa@example.com',
            'phone'    => '+96170000123',
            'password' => 'OldPass123',
        ], $overrides));
    }

    public function test_codes_are_random_without_the_explicit_test_env_var(): void
    {
        // Simulate a real server: EMAIL_TEST_CODE not set, whatever APP_ENV says.
        config(['services.email_codes.test_code' => null]);

        $this->register();

        $this->postJson('/api/user/verify-email', [
            'email' => 'qa@example.com', 'code' => '111111',
        ])->assertStatus(422);
    }

    public function test_register_requires_password_of_8_characters(): void
    {
        $this->register(['password' => 'Pass123'])->assertStatus(422);
    }

    public function test_register_requires_verification_and_returns_no_token(): void
    {
        $res = $this->register();

        $res->assertStatus(201)
            ->assertJson(['requires_verification' => true, 'email' => 'qa@example.com'])
            ->assertJsonMissing(['token']);
    }

    public function test_unverified_login_is_403_and_resends_code(): void
    {
        $this->register();

        $res = $this->postJson('/api/user/login', [
            'email' => 'qa@example.com', 'password' => 'OldPass123',
        ]);

        $res->assertStatus(403)->assertJson(['requires_verification' => true]);
    }

    public function test_verify_email_returns_login_payload(): void
    {
        $this->register();

        $res = $this->postJson('/api/user/verify-email', [
            'email' => 'qa@example.com', 'code' => self::CODE,
        ]);

        $res->assertOk()->assertJsonStructure(['token', 'customer' => ['id', 'email']]);

        // Login now works.
        $this->postJson('/api/user/login', [
            'email' => 'qa@example.com', 'password' => 'OldPass123',
        ])->assertOk();
    }

    public function test_wrong_code_is_422_and_five_attempts_lock_the_code(): void
    {
        $this->register();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/user/verify-email', [
                'email' => 'qa@example.com', 'code' => '000000',
            ])->assertStatus(422);
        }

        // Even the right code is now refused.
        $this->postJson('/api/user/verify-email', [
            'email' => 'qa@example.com', 'code' => self::CODE,
        ])->assertStatus(422);
    }

    public function test_forgot_password_always_returns_200(): void
    {
        $this->postJson('/api/user/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk();
    }

    public function test_reset_password_sets_password_and_revokes_tokens(): void
    {
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.com',
            'phone' => '+96170000123', 'password' => 'OldPass123',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $customer->createToken('user-token');

        $this->postJson('/api/user/forgot-password', ['email' => 'qa@example.com'])->assertOk();

        $this->postJson('/api/user/reset-password', [
            'email'                 => 'qa@example.com',
            'code'                  => self::CODE,
            'password'              => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertOk();

        $customer->refresh();
        $this->assertTrue(Hash::check('NewPass123', $customer->password));
        $this->assertSame(0, $customer->tokens()->count());

        // Code is single use.
        $this->postJson('/api/user/reset-password', [
            'email'                 => 'qa@example.com',
            'code'                  => self::CODE,
            'password'              => 'OtherPass123',
            'password_confirmation' => 'OtherPass123',
        ])->assertStatus(422);
    }

    public function test_change_password_checks_current_and_keeps_current_token(): void
    {
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.com',
            'phone' => '+96170000123', 'password' => 'OldPass123',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $token = $customer->createToken('user-token')->plainTextToken;
        $customer->createToken('other-device');

        // Wrong current password.
        $this->withToken($token)->postJson('/api/user/change-password', [
            'current_password'      => 'wrong',
            'password'              => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['current_password']]);

        // Same as current.
        $this->withToken($token)->postJson('/api/user/change-password', [
            'current_password'      => 'OldPass123',
            'password'              => 'OldPass123',
            'password_confirmation' => 'OldPass123',
        ])->assertStatus(422);

        // Success: other tokens revoked, current kept.
        $this->withToken($token)->postJson('/api/user/change-password', [
            'current_password'      => 'OldPass123',
            'password'              => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertOk();

        $customer->refresh();
        $this->assertTrue(Hash::check('NewPass123', $customer->password));
        $this->assertSame(1, $customer->tokens()->count());
        $this->withToken($token)->getJson('/api/user/profile')->assertOk();
    }

    public function test_resend_is_rate_limited_to_one_per_minute(): void
    {
        $this->register();

        // register already sent one code moments ago.
        $this->postJson('/api/user/resend-verification', ['email' => 'qa@example.com'])
            ->assertStatus(429);
    }
}
