<?php

namespace App\Services\Sms;

use App\Support\Mobile;
use Illuminate\Support\Facades\Log;

class LogReportSmsGateway implements ReportSmsGateway
{
    public function test(): void
    {
        Log::info('[SMS:log] Settings test');
    }

    public function sendReport(string $mobile, string $message): bool
    {
        Log::info('[SMS:log] Report', ['mobile' => Mobile::mask($mobile)]);

        return false;
    }

    public function simulate(string $mobile): void
    {
        Log::info('[SMS:log] Simulated greenhouse message', ['mobile' => Mobile::mask($mobile)]);
    }
}
