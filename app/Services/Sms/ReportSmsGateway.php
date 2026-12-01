<?php

namespace App\Services\Sms;

interface ReportSmsGateway
{
    /** Returns true for a delivered message, false for a local log simulation. */
    public function sendReport(string $mobile, string $message): bool;
}
