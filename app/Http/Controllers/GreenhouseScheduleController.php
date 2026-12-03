<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Services\ActivityLogger;
use App\Services\GreenhouseScheduler;
use App\Services\WorkspaceRecords;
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
    public function store(Request $request, Greenhouse $greenhouse, GreenhouseScheduler $scheduler, WorkspaceRecords $records): RedirectResponse
    {
        Gate::authorize('view', $greenhouse);
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(GreenhouseSchedule::KINDS))]])['kind'];
        $actor = $request->user();
        $isEvent = $kind === 'event';
        $sendNow = $kind === 'sms';
        $this->authorizeKind($request, $greenhouse, $isEvent);
        [$data, $scheduledAt] = $this->scheduleInput($request, $greenhouse, $isEvent, $sendNow);

        $item = $isEvent ? $records->recordEvent($actor, $greenhouse, $data['title'], $scheduledAt) : DB::transaction(function () use ($greenhouse, $actor, $kind, $data, $scheduledAt): GreenhouseSchedule {
            $item = $greenhouse->schedules()->create([
                'actor_id' => $actor->id, 'customer_id' => $greenhouse->customer_id,
                'kind' => $kind, 'status' => 'pending',
                'message' => $data['message'] ?? null, 'scheduled_at' => $scheduledAt->utc(),
            ]);
            app(ActivityLogger::class)->log($greenhouse, match ($kind) {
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

    public function update(Request $request, Greenhouse $greenhouse, int $schedule): RedirectResponse
    {
        return $this->change($request, $greenhouse, $schedule, cancel: false);
    }

    public function destroy(Request $request, Greenhouse $greenhouse, int $schedule): RedirectResponse
    {
        return $this->change($request, $greenhouse, $schedule, cancel: true);
    }

    private function change(Request $request, Greenhouse $greenhouse, int $schedule, bool $cancel): RedirectResponse
    {
        Gate::authorize('view', $greenhouse);
        DB::transaction(function () use ($request, $greenhouse, $schedule, $cancel): void {
            $item = $greenhouse->schedules()->lockForUpdate()->findOrFail($schedule);
            $isEvent = $item->kind === 'event';
            $this->authorizeKind($request, $greenhouse, $isEvent);
            abort_unless($item->isManageable(), 409, 'این برنامه دیگر قابل تغییر نیست.');

            if ($cancel) {
                $item->update(['status' => 'cancelled', 'processed_at' => now()]);
            } else {
                [$data, $scheduledAt] = $this->scheduleInput($request, $greenhouse, $isEvent, sendNow: false, errorBag: 'schedule'.$item->id);
                $item->update($data + [
                    'scheduled_at' => $scheduledAt->utc(),
                    'actor_id' => $request->user()->id,
                    'customer_id' => $isEvent ? null : $greenhouse->customer_id,
                ]);
            }

            app(ActivityLogger::class)->log($greenhouse, $cancel ? 'greenhouse_schedule_cancelled' : 'greenhouse_schedule_updated', actor: $request->user());
        });

        return redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-history')
            ->with('greenhouse_notice', $cancel ? 'برنامه لغو شد.' : 'برنامه به‌روزرسانی شد.');
    }

    private function authorizeKind(Request $request, Greenhouse $greenhouse, bool $isEvent): void
    {
        abort_unless($isEvent
            ? $request->user()->hasWorkspacePermission(WorkspacePermission::ViewVisits) && $request->user()->hasWorkspacePermission(WorkspacePermission::RecordVisits)
            : $request->user()->hasWorkspacePermission(WorkspacePermission::ShareReports) && Gate::allows('viewContact', $greenhouse), 403);
    }

    /**
     * @return array{array{title?: string, message?: string}, Carbon}
     */
    private function scheduleInput(Request $request, Greenhouse $greenhouse, bool $isEvent, bool $sendNow, string $errorBag = 'default'): array
    {
        $data = $request->validateWithBag($errorBag, [
            'title' => [$isEvent ? 'required' : 'prohibited', 'string', 'max:120'],
            'message' => [$isEvent ? 'prohibited' : 'required', 'string', 'max:1000'],
            'schedule_date' => [$sendNow ? 'prohibited' : 'required', 'string', 'max:10'],
            'schedule_time' => [$sendNow ? 'prohibited' : 'required', 'date_format:H:i'],
        ]);
        try {
            $date = $sendNow ? null : JalaliDate::toGregorian($data['schedule_date'], 'schedule_date');
        } catch (ValidationException $exception) {
            throw $exception->errorBag($errorBag);
        }

        $scheduledAt = $sendNow ? now() : Carbon::parse(
            $date.' '.$data['schedule_time'], 'Asia/Tehran',
        );
        if (! $sendNow && $scheduledAt->isPast()) {
            throw ValidationException::withMessages(['schedule_date' => 'زمان برنامه باید در آینده باشد.'])->errorBag($errorBag);
        }
        if (! $isEvent && ! Mobile::isValid(Mobile::normalize($greenhouse->customer?->mobile))) {
            throw ValidationException::withMessages(['message' => 'شماره همراه معتبر برای مالک ثبت نشده است.'])->errorBag($errorBag);
        }

        return [array_intersect_key($data, array_flip(['title', 'message'])), $scheduledAt];
    }
}
