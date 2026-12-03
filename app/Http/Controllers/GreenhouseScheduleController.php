<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Services\ActivityLogger;
use App\Services\GreenhouseScheduler;
use App\Support\JalaliDate;
use App\Support\Mobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GreenhouseScheduleController extends Controller
{
    public function store(Request $request, Greenhouse $greenhouse, GreenhouseScheduler $scheduler): RedirectResponse
    {
        Gate::authorize('view', $greenhouse);
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(GreenhouseSchedule::KINDS))]])['kind'];
        $actor = $request->user();
        $isEvent = $kind === 'event';
        $sendNow = $kind === 'sms';
        abort_unless($isEvent
            ? $actor->hasWorkspacePermission(WorkspacePermission::ViewVisits) && $actor->hasWorkspacePermission(WorkspacePermission::RecordVisits)
            : $actor->hasWorkspacePermission(WorkspacePermission::ShareReports) && Gate::allows('viewContact', $greenhouse), 403);

        $data = $request->validate([
            'title' => [$isEvent ? 'required' : 'prohibited', 'string', 'max:120'],
            'message' => [$isEvent ? 'prohibited' : 'required', 'string', 'max:1000'],
            'schedule_date' => [$sendNow ? 'prohibited' : 'required', 'string', 'max:10'],
            'schedule_time' => [$sendNow ? 'prohibited' : 'required', 'date_format:H:i'],
        ]);
        $scheduledAt = $sendNow ? now() : Carbon::parse(
            JalaliDate::toGregorian($data['schedule_date'], 'schedule_date').' '.$data['schedule_time'], 'Asia/Tehran',
        );
        if (! $sendNow && $scheduledAt->isPast()) {
            throw ValidationException::withMessages(['schedule_date' => 'زمان برنامه باید در آینده باشد.']);
        }
        if (! $isEvent && ! Mobile::isValid(Mobile::normalize($greenhouse->customer?->mobile))) {
            throw ValidationException::withMessages(['message' => 'شماره همراه معتبر برای مالک ثبت نشده است.']);
        }

        $item = DB::transaction(function () use ($greenhouse, $actor, $isEvent, $kind, $data, $scheduledAt): GreenhouseSchedule {
            $item = $greenhouse->schedules()->create([
                'actor_id' => $actor->id, 'customer_id' => $isEvent ? null : $greenhouse->customer_id,
                'kind' => $kind, 'status' => $isEvent ? 'recorded' : 'pending', 'title' => $data['title'] ?? null,
                'message' => $data['message'] ?? null, 'scheduled_at' => $scheduledAt->utc(),
            ]);
            app(ActivityLogger::class)->log($greenhouse, match ($kind) {
                'event' => 'greenhouse_event_recorded',
                'reminder' => 'greenhouse_reminder_scheduled',
                'sms' => 'greenhouse_sms_requested',
            }, actor: $actor);

            return $item;
        });
        if ($sendNow) {
            $scheduler->process($item);
        }

        return redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-history')
            ->with('greenhouse_notice', GreenhouseSchedule::KINDS[$kind].' · '.GreenhouseSchedule::STATUSES[$item->refresh()->status]);
    }
}
