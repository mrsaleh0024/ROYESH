<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\User;
use App\Services\Sms\LogReportSmsGateway;
use App\Support\Mobile;
use Illuminate\Support\Facades\Gate;
use Throwable;

class GreenhouseScheduler
{
    public function __construct(private LogReportSmsGateway $gateway) {}

    public function processDue(): void
    {
        GreenhouseSchedule::where('status', 'processing')->where('updated_at', '<', now()->subHour())
            ->update(['status' => 'unknown', 'processed_at' => now()]);

        GreenhouseSchedule::where('status', 'pending')->where('scheduled_at', '<=', now())
            ->chunkById(100, fn ($items) => $items->each($this->process(...)));
    }

    public function process(GreenhouseSchedule $item): void
    {
        $claimed = GreenhouseSchedule::whereKey($item->id)->where('status', 'pending')
            ->where('scheduled_at', '<=', now())->update(['status' => 'processing']);
        if (! $claimed) {
            return;
        }

        $item->refresh();
        $greenhouse = Greenhouse::with('customer')->find($item->greenhouse_id);
        $actor = User::find($item->actor_id);
        $mobile = Mobile::normalize($greenhouse?->customer?->mobile);
        $status = 'cancelled';
        if ($greenhouse && $actor && $actor->hasWorkspacePermission(WorkspacePermission::ShareReports)
            && Gate::forUser($actor)->allows('viewContact', $greenhouse) && $greenhouse->customer_id === $item->customer_id
            && Mobile::isValid($mobile)) {
            try {
                $this->gateway->simulate($mobile);
                $status = 'simulated';
            } catch (Throwable) {
                $status = 'failed';
            }
        }

        $item->update(['status' => $status, 'processed_at' => now()]);
    }
}
