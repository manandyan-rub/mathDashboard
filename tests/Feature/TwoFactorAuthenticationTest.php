<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function enabledUser(): array
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey(32);

        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return [$user, $secret, $google2fa];
    }

    public function test_user_can_set_up_and_confirm_two_factor(): void
    {
        $user = User::factory()->create();

        $setup = $this->actingAs($user)
            ->postJson(route('profile.two-factor.setup'), ['password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['qr_svg', 'secret', 'otpauth_url']);

        $this->assertStringContainsString('<svg', $setup->json('qr_svg'));
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('otpauth_url'));
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $code = (new Google2FA)->getCurrentOtp($setup->json('secret'));

        $this->actingAs($user)
            ->postJson(route('profile.two-factor.confirm'), ['code' => $code])
            ->assertOk()
            ->assertJsonCount(8, 'recovery_codes');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_setup_requires_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('profile.two-factor.setup'), ['password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_wrong_code_does_not_confirm(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('profile.two-factor.setup'), ['password' => 'password'])
            ->assertOk();

        $this->actingAs($user)
            ->postJson(route('profile.two-factor.confirm'), ['code' => '000000'])
            ->assertStatus(422);

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_secret_is_encrypted_and_hidden(): void
    {
        [$user, $secret] = $this->enabledUser();

        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $raw);
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
    }

    public function test_login_with_two_factor_requires_a_code(): void
    {
        [$user, $secret, $google2fa] = $this->enabledUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');

        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), [
            'code' => $google2fa->getCurrentOtp($secret),
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_code_cannot_be_reused(): void
    {
        [$user, $secret, $google2fa] = $this->enabledUser();
        $code = $google2fa->getCurrentOtp($secret);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.store'), ['code' => $code]);
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        [$user] = $this->enabledUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => 'aaaaa-bbbbb'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['ccccc-ddddd'], $user->fresh()->two_factor_recovery_codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => 'aaaaa-bbbbb'])
            ->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_challenge_page_without_pending_login_redirects(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_challenge_is_rate_limited(): void
    {
        [$user] = $this->enabledUser();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.challenge.store'), ['code' => '000000']);
        }

        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => 60])]);
    }

    public function test_user_can_disable_two_factor(): void
    {
        [$user] = $this->enabledUser();

        $this->actingAs($user)
            ->deleteJson(route('profile.two-factor.destroy'), ['password' => 'password'])
            ->assertOk();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}
