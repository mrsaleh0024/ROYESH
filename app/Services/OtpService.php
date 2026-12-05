<?php

namespace App\Services;

use App\Exceptions\OtpSendException;
use App\Services\Sms\SmsGateway;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class OtpService
{
    public const LENGTH = 6;

    public const EXPIRY_SECONDS = 120;

    public const MAX_VERIFY_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_SENDS_PER_MOBILE_PER_HOUR = 8;

    public const MAX_SENDS_PER_IP_PER_HOUR = 30;

    public function __construct(private readonly SmsGateway $sms) {}

    /**
     * Generate and send a code. Only a keyed hash of the code is stored.
     *
     * @throws OtpSendException when throttled or when delivery fails
     */
    public function send(string $mobile): void
    {
        try {
            Cache::lock("otp:send:{$mobile}", 15)->block(3, fn () => $this->deliver($mobile));
        } catch (LockTimeoutException) {
            throw new OtpSendException('ارسال کد در حال انجام است. لحظه‌ای صبر کنید.', 3);
        }
    }

    private function deliver(string $mobile): void
    {
        $this->ensureCanSend($mobile);

        $code = str_pad((string) random_int(0, (10 ** self::LENGTH) - 1), self::LENGTH, '0', STR_PAD_LEFT);
        $codeKey = $this->codeKey($mobile);

        Cache::put($codeKey, [
            'hash' => $this->hash($mobile, $code),
            'attempts' => 0,
            'expires_at' => now()->getTimestamp() + self::EXPIRY_SECONDS,
        ], self::EXPIRY_SECONDS);

        try {
            $this->sms->sendOtp($mobile, $code);
        } catch (Throwable $e) {
            Cache::forget($codeKey);
            report($e);

            throw new OtpSendException('ارسال پیامک با خطا مواجه شد. کمی بعد دوباره تلاش کنید.', 30);
        }

        RateLimiter::hit($this->cooldownKey($mobile), self::RESEND_COOLDOWN_SECONDS);
        RateLimiter::hit($this->mobileKey($mobile), 3600);
        RateLimiter::hit($this->ipKey(), 3600);
    }

    /**
     * Check a code. Wrong guesses are counted without extending the expiry;
     * after MAX_VERIFY_ATTEMPTS the code is destroyed. A code works only once.
     */
    public function verify(string $mobile, string $code): bool
    {
        $key = $this->codeKey($mobile);

        try {
            return Cache::lock($key.':lock', 5)->block(3, function () use ($key, $mobile, $code): bool {
                $data = Cache::get($key);

                if (! is_array($data)) {
                    return false;
                }

                $remainingSeconds = $data['expires_at'] - now()->getTimestamp();
                if ($remainingSeconds <= 0) {
                    Cache::forget($key);

                    return false;
                }

                if (hash_equals($data['hash'], $this->hash($mobile, $code))) {
                    Cache::forget($key);

                    return true;
                }

                $attempts = ($data['attempts'] ?? 0) + 1;

                if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
                    Cache::forget($key);

                    return false;
                }

                $data['attempts'] = $attempts;
                Cache::put($key, $data, $remainingSeconds);

                return false;
            });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public function secondsUntilResend(string $mobile): int
    {
        $key = $this->cooldownKey($mobile);

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    private function ensureCanSend(string $mobile): void
    {
        $cooldown = $this->cooldownKey($mobile);

        if (RateLimiter::tooManyAttempts($cooldown, 1)) {
            $seconds = RateLimiter::availableIn($cooldown);

            throw new OtpSendException("برای دریافت کد جدید {$seconds} ثانیه صبر کنید.", $seconds);
        }

        $limits = [
            $this->mobileKey($mobile) => self::MAX_SENDS_PER_MOBILE_PER_HOUR,
            $this->ipKey() => self::MAX_SENDS_PER_IP_PER_HOUR,
        ];

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new OtpSendException(
                    'تعداد درخواست‌های ارسال کد بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.',
                    RateLimiter::availableIn($key),
                );
            }
        }
    }

    private function hash(string $mobile, string $code): string
    {
        return hash_hmac('sha256', 'password_reset|'.$mobile.'|'.$code, (string) config('app.key'));
    }

    private function codeKey(string $mobile): string
    {
        return "otp:code:password_reset:{$mobile}";
    }

    private function cooldownKey(string $mobile): string
    {
        return "otp:cooldown:password_reset:{$mobile}";
    }

    private function mobileKey(string $mobile): string
    {
        return "otp:sends:mobile:{$mobile}";
    }

    private function ipKey(): string
    {
        return 'otp:sends:ip:'.request()->ip();
    }
}
