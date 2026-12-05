<?php

namespace Tests\Feature\Auth;

use App\Exceptions\OtpSendException;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InteractsWithAuth;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use InteractsWithAuth;
    use RefreshDatabase;

    private const MOBILE = '09123456789';

    private OtpService $otp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        $this->otp = app(OtpService::class);
    }

    public function test_a_sent_code_verifies_once(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($this->otp->verify(self::MOBILE, $code));
        $this->assertFalse($this->otp->verify(self::MOBILE, $code), 'A code must be single-use.');
    }

    public function test_the_plain_code_is_never_stored(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);

        $stored = Cache::get('otp:code:password_reset:'.self::MOBILE);

        $this->assertArrayNotHasKey('code', $stored);
        $this->assertNotSame($code, $stored['hash']);
    }

    public function test_a_code_is_bound_to_its_mobile(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);

        $this->assertFalse($this->otp->verify('09120000000', $code));
    }

    public function test_a_code_is_destroyed_after_too_many_wrong_guesses(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < OtpService::MAX_VERIFY_ATTEMPTS; $i++) {
            $this->assertFalse($this->otp->verify(self::MOBILE, $wrong));
        }

        $this->assertFalse($this->otp->verify(self::MOBILE, $code));
    }

    public function test_a_code_expires(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);

        $this->travel(OtpService::EXPIRY_SECONDS + 1)->seconds();

        $this->assertFalse($this->otp->verify(self::MOBILE, $code));
    }

    public function test_an_expired_code_is_rejected_even_if_it_remains_in_cache(): void
    {
        $this->otp->send(self::MOBILE);
        $code = $this->sms->lastCode(self::MOBILE);
        $key = 'otp:code:password_reset:'.self::MOBILE;
        Cache::put($key, Cache::get($key), OtpService::EXPIRY_SECONDS * 2);

        $this->travel(OtpService::EXPIRY_SECONDS)->seconds();

        $this->assertFalse($this->otp->verify(self::MOBILE, $code));
        $this->assertNull(Cache::get($key));
    }

    public function test_resend_is_throttled_until_the_cooldown_passes(): void
    {
        $this->otp->send(self::MOBILE);

        try {
            $this->otp->send(self::MOBILE);
            $this->fail('Second send inside the cooldown should be refused.');
        } catch (OtpSendException $e) {
            $this->assertGreaterThan(0, $e->retryAfter);
            $this->assertGreaterThan(0, $this->otp->secondsUntilResend(self::MOBILE));
        }

        $this->travel(OtpService::RESEND_COOLDOWN_SECONDS + 1)->seconds();

        $this->otp->send(self::MOBILE);
        $this->assertNotNull($this->sms->lastCode(self::MOBILE));
    }

    public function test_gateway_failure_leaves_no_usable_code(): void
    {
        $this->sms->fail = true;

        try {
            $this->otp->send(self::MOBILE);
            $this->fail('A gateway failure should surface as OtpSendException.');
        } catch (OtpSendException) {
            // expected
        }

        $this->assertNull(Cache::get('otp:code:password_reset:'.self::MOBILE));
        $this->assertSame(0, $this->otp->secondsUntilResend(self::MOBILE));
    }
}
