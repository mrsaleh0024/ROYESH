<?php

namespace App\Livewire\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\OtpSendException;
use App\Livewire\Concerns\HasFarsiValidation;
use App\Models\User;
use App\Services\OtpService;
use App\Support\Mobile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('فراموشی رمز عبور')]
class ForgotPassword extends Component
{
    use HasFarsiValidation;

    #[Locked]
    public string $step = 'mobile';

    #[Locked]
    public string $confirmedMobile = '';

    public string $mobile = '';

    public string $code = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function sendCode(OtpService $otp): void
    {
        $this->mobile = Mobile::normalize($this->mobile);
        $this->validate(['mobile' => ['required', 'regex:/^09\d{9}$/']]);

        $ipKey = 'forgot:'.request()->ip();

        if (RateLimiter::tooManyAttempts($ipKey, 15)) {
            $this->addError('mobile', 'تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.');

            return;
        }

        RateLimiter::hit($ipKey, 3600);

        // Always move to the code step: the response never reveals whether the number is registered.
        if ($this->eligibleUser($this->mobile)) {
            try {
                $otp->send($this->mobile, OtpPurpose::PasswordReset);
            } catch (OtpSendException $e) {
                $this->addError('mobile', $e->getMessage());

                return;
            }
        }

        $this->confirmedMobile = $this->mobile;
        $this->step = 'code';
    }

    public function resetPassword(OtpService $otp): void
    {
        $this->code = Mobile::latinDigits($this->code);
        abort_unless($this->step === 'code', 403);
        $this->validate([
            'code' => ['required', 'digits:'.OtpService::LENGTH],
            'password' => ['required', 'string', 'confirmed', Password::min(8), 'max:72'],
        ], [
            'password.required' => 'رمز عبور جدید را وارد کنید.',
            'password.confirmed' => 'رمز عبور و تکرار آن یکسان نیستند.',
            'password.min' => 'رمز عبور باید حداقل ۸ نویسه باشد.',
            'password.max' => 'رمز عبور بیش از حد بلند است.',
        ]);

        $changed = DB::transaction(function () use ($otp): bool {
            $user = User::where('mobile', $this->confirmedMobile)->lockForUpdate()->first();
            if (! $user?->canUseWorkspace() || ! $otp->verify($this->confirmedMobile, OtpPurpose::PasswordReset, $this->code)) {
                return false;
            }

            $user->forceFill(['password' => $this->password, 'remember_token' => Str::random(60)])->save();
            $user->forgetSessions();

            return true;
        });

        if (! $changed) {
            $this->reset('code', 'password', 'password_confirmation');
            $this->addError('code', 'کد وارد شده اشتباه یا منقضی شده است.');

            return;
        }

        $this->reset('code', 'password', 'password_confirmation');
        session()->regenerate();
        session()->flash('status', 'رمز عبور تغییر کرد. با رمز جدید وارد شوید.');
        $this->redirectRoute('login', navigate: false);
    }

    public function resend(OtpService $otp): void
    {
        if (! $this->eligibleUser($this->confirmedMobile)) {
            return;
        }

        try {
            $otp->send($this->confirmedMobile, OtpPurpose::PasswordReset);
        } catch (OtpSendException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $this->resetErrorBag();
        $this->dispatch('otp-sent', seconds: OtpService::RESEND_COOLDOWN_SECONDS);
    }

    private function eligibleUser(string $mobile): ?User
    {
        $user = User::where('mobile', $mobile)->first();

        return $user && $user->canUseWorkspace() && $user->hasPassword() ? $user : null;
    }

    public function render()
    {
        return view('livewire.auth.forgot-password', [
            'resendIn' => $this->confirmedMobile
                ? app(OtpService::class)->secondsUntilResend($this->confirmedMobile, OtpPurpose::PasswordReset)
                : 0,
        ]);
    }
}
