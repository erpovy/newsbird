<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    public function test_turning_on_two_factor_asks_for_the_password_first(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('two-factor.enable'))->assertRedirect(route('password.confirm'));
        $this->actingAs($user)->get(route('password.confirm'))->assertOk()->assertSee('Şifrenizi onaylayın');
    }

    public function test_user_sets_up_two_factor_by_scanning_the_qr_code_and_confirming_a_code(): void
    {
        $user = User::factory()->create();
        $confirmed = ['auth.password_confirmed_at' => time()];

        $this->actingAs($user)->withSession($confirmed)->post(route('two-factor.enable'))->assertRedirect();

        $this->actingAs($user)->withSession($confirmed)->get(route('settings'))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('Doğrulama kodu');

        $this->actingAs($user)->withSession($confirmed)
            ->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code', null, 'confirmTwoFactorAuthentication');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->actingAs($user)->withSession($confirmed)
            ->post(route('two-factor.confirm'), ['code' => $this->currentCode($user)])
            ->assertSessionHas('status', 'two-factor-authentication-confirmed');

        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);

        $this->actingAs($user)->withSession([...$confirmed, 'status' => 'two-factor-authentication-confirmed'])
            ->get(route('settings'))
            ->assertSee('Kurtarma kodları')
            ->assertSee($user->recoveryCodes()[0]);
    }

    public function test_login_with_two_factor_requires_a_code_or_a_recovery_code(): void
    {
        $user = $this->userWithTwoFactor();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->get(route('two-factor.login'))->assertOk()->assertSee('İki adımlı doğrulama');

        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['code' => $this->currentCode($user)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_recovery_code_logs_in_once(): void
    {
        $user = $this->userWithTwoFactor();
        $recoveryCode = $user->recoveryCodes()[0];

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_user_turns_two_factor_off(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('two-factor.disable'))
            ->assertSessionHas('status', 'two-factor-authentication-disabled');

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->actingAs($user)->get(route('settings'))->assertSee('İki adımlı doğrulamayı aç');
    }

    private function userWithTwoFactor(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one-1111', 'recovery-two-2222'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    private function currentCode(User $user): string
    {
        return (new Google2FA)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
    }
}
