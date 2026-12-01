<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Livewire\Auth\ForgotPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithAuth;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use InteractsWithAuth;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    public function test_wrong_code_and_mismatched_password_cannot_change_the_account(): void
    {
        $user = $this->userWithRole(Role::Expert);
        $form = Livewire::test(ForgotPassword::class)->set('mobile', $user->mobile)->call('sendCode');
        $code = $this->sms->lastCode($user->mobile);

        $form->set('code', $code === '000000' ? '111111' : '000000')
            ->set('password', 'NewPassword42')->set('password_confirmation', 'NewPassword42')
            ->call('resetPassword')->assertHasErrors('code');

        $form->set('code', $code)->set('password', 'NewPassword42')->set('password_confirmation', 'OtherPassword42')
            ->call('resetPassword')->assertHasErrors('password');

        $this->assertTrue(Hash::check('Password1', $user->fresh()->password));

        $form->set('password_confirmation', 'NewPassword42')->call('resetPassword')->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewPassword42', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_unknown_number_shows_the_same_form_without_an_sms(): void
    {
        Livewire::test(ForgotPassword::class)->set('mobile', '09128888888')
            ->call('sendCode')->assertSet('step', 'code')->assertHasNoErrors();

        $this->assertSame([], $this->sms->codes);
    }
}
