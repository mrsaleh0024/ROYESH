<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\HasFarsiValidation;
use App\Models\User;
use App\Support\Mobile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\IpUtils;

#[Layout('layouts.guest')]
#[Title('ورود به سامانه')]
class Login extends Component
{
    use HasFarsiValidation;

    /** Verified against when the mobile is unknown, so timing does not reveal it. */
    private const DUMMY_HASH = '$2y$12$Wr.71r9JhVZtpxFM9lFwWOij6zqGWJ90Ye9aARDuAGwABBrqmnHOO';

    public string $mobile = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $localAdminHash = trim($this->mobile) === 'admin' ? $this->localAdminPasswordHash() : null;
        $this->mobile = $localAdminHash === null ? Mobile::normalize($this->mobile) : 'admin';

        $this->validate([
            'mobile' => $localAdminHash === null ? ['required', 'regex:/^09\d{9}$/'] : ['required'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited();

        $accountMobile = $localAdminHash === null ? $this->mobile : config('auth.senior_expert_mobile');
        $user = User::where('mobile', $accountMobile)->first();
        $passwordOk = Hash::check($this->password, $localAdminHash ?? ($user?->password ?: self::DUMMY_HASH));

        if (! $user || ! $user->hasPassword() || ! $passwordOk || ($localAdminHash !== null && ! $user->isSeniorExpert())) {
            RateLimiter::hit($this->throttleKey(), 60);
            RateLimiter::hit($this->mobileKey(), 3600);

            throw ValidationException::withMessages(['mobile' => 'شماره موبایل یا رمز عبور اشتباه است.']);
        }

        RateLimiter::clear($this->throttleKey());

        if (! $user->canUseWorkspace()) {
            throw ValidationException::withMessages([
                'mobile' => 'حساب کاربری شما فعال نیست. با کارشناس ارشد تماس بگیرید.',
            ]);
        }

        Auth::login($user, $this->remember);
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'), navigate: false);
    }

    private function ensureIsNotRateLimited(): void
    {
        $limits = [$this->throttleKey() => 5, $this->mobileKey() => 20];

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'mobile' => "تعداد تلاش‌های ناموفق زیاد است. {$seconds} ثانیه دیگر دوباره تلاش کنید.",
                ]);
            }
        }
    }

    private function throttleKey(): string
    {
        return 'login:'.$this->mobile.'|'.request()->ip();
    }

    private function mobileKey(): string
    {
        return 'login:mobile:'.$this->mobile;
    }

    private function localAdminPasswordHash(): ?string
    {
        if (! app()->environment('local')) {
            return null;
        }

        $address = (string) request()->server('REMOTE_ADDR');
        $network = config('auth.local_admin_network');

        if (! IpUtils::checkIp($address, ['127.0.0.1', '::1'])
            && (! $network || ! IpUtils::checkIp($address, $network))) {
            return null;
        }

        $hash = config('auth.local_admin_password_hash');

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    public function render()
    {
        return view('livewire.auth.login', [
            'allowsLocalAdmin' => $this->localAdminPasswordHash() !== null,
        ]);
    }
}
