<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithAuth;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use InteractsWithAuth;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    public function test_login_page_renders(): void
    {
        $this->get(route('login'))->assertOk()->assertSeeLivewire(Login::class);
    }

    public function test_local_admin_alias_requires_its_password_and_signs_in_the_existing_admin(): void
    {
        $this->app->instance('env', 'local');
        $user = $this->userWithRole(Role::SuperAdmin);
        config([
            'auth.senior_expert_mobile' => $user->mobile,
            'auth.local_admin_password_hash' => Hash::make('LocalLoginPassword'),
        ]);

        $login = Livewire::test(Login::class)->set('mobile', 'admin');
        $login->set('password', 'WrongPassword')->call('login')->assertHasErrors('mobile');
        $this->assertGuest();

        $login->set('password', 'LocalLoginPassword')->call('login')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_alias_is_disabled_outside_local_environment(): void
    {
        $this->app->instance('env', 'production');
        $user = $this->userWithRole(Role::SuperAdmin);
        config([
            'auth.senior_expert_mobile' => $user->mobile,
            'auth.local_admin_password_hash' => Hash::make('LocalLoginPassword'),
        ]);

        Livewire::test(Login::class)
            ->set('mobile', 'admin')
            ->set('password', 'LocalLoginPassword')
            ->call('login')
            ->assertHasErrors('mobile');

        $this->assertGuest();
    }

    public function test_senior_and_expert_log_in_with_mobile_and_password_without_otp(): void
    {
        foreach ([Role::SuperAdmin, Role::Expert] as $role) {
            $user = $this->userWithRole($role);

            Livewire::test(Login::class)
                ->set('mobile', $user->mobile)
                ->set('password', 'Password1')
                ->call('login')
                ->assertHasNoErrors()
                ->assertRedirect(route('dashboard'));

            $this->assertAuthenticatedAs($user);
            auth()->logout();
        }
    }

    public function test_persian_digits_in_the_mobile_are_accepted(): void
    {
        $user = $this->userWithRole(Role::Expert, ['mobile' => '09123456789']);

        Livewire::test(Login::class)
            ->set('mobile', '۰۹۱۲۳۴۵۶۷۸۹')
            ->set('password', 'Password1')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_and_unknown_mobile_give_the_same_error(): void
    {
        $user = $this->userWithRole(Role::Expert);

        $wrong = Livewire::test(Login::class)
            ->set('mobile', $user->mobile)
            ->set('password', 'WrongPass1')
            ->call('login');

        $unknown = Livewire::test(Login::class)
            ->set('mobile', '09129999999')
            ->set('password', 'WrongPass1')
            ->call('login');

        $this->assertGuest();
        $this->assertSame($wrong->errors()->first('mobile'), $unknown->errors()->first('mobile'));
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $user = $this->userWithRole(Role::Expert, ['status' => 'inactive']);

        Livewire::test(Login::class)
            ->set('mobile', $user->mobile)
            ->set('password', 'Password1')
            ->call('login')
            ->assertHasErrors('mobile');

        $this->assertGuest();
    }

    public function test_account_without_a_password_cannot_log_in(): void
    {
        $user = User::factory()->withoutPassword()->role(Role::Expert)->create();

        Livewire::test(Login::class)
            ->set('mobile', $user->mobile)
            ->set('password', '')
            ->call('login')
            ->assertHasErrors('password');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->userWithRole(Role::Expert);

        $component = Livewire::test(Login::class)->set('mobile', $user->mobile);

        for ($i = 0; $i < 5; $i++) {
            $component->set('password', 'WrongPass1')->call('login');
        }

        // Even the right password is refused while locked out.
        $component->set('password', 'Password1')->call('login')->assertHasErrors('mobile');

        $this->assertGuest();
    }

    public function test_logout_clears_the_session(): void
    {
        $user = $this->userWithRole(Role::Expert);

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_authenticated_users_are_redirected_away_from_login(): void
    {
        $this->actingAs($this->userWithRole(Role::Expert))
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }
}
