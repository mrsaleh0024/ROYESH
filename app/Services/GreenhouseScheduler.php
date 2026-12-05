<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\User;
use App\Services\Sms\LogReportSmsGateway;
use App\Support\Mobile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class GreenhouseScheduler
{
    public function __construct(private LogReportSmsGateway $gateway, private ActivityLogger $audit) {}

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
        $greenhouse = Greenhouse::find($item->greenhouse_id);
        $actor = User::find($item->actor_id);
        $owner = Customer::find($item->customer_id);
        $mobile = Mobile::normalize($owner?->mobile);
        $status = 'cancelled';
        if ($greenhouse && $actor && $actor->hasWorkspacePermission(WorkspacePermission::ShareReports)
            && $owner && Gate::forUser($actor)->allows('viewContact', $greenhouse)
            && ($greenhouse->customer_id === $owner->id || $greenhouse->additionalOwners()->whereKey($owner->id)->exists())
            && Mobile::isValid($mobile)) {
            try {
                $this->gateway->simulate($mobile);
                $status = 'simulated';
            } catch (Throwable) {
                $status = 'failed';
            }
        }

        DB::transaction(function () use ($item, $status, $greenhouse, $actor): void {
            $item->update(['status' => $status, 'processed_at' => now()]);
            if ($greenhouse) {
                $this->audit->log($greenhouse, 'greenhouse_sms_'.$status, actor: $actor, anonymous: $actor === null);
            }
        });
    }
}
