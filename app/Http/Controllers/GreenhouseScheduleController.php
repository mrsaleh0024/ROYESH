<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\ReportLink;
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

        if ($isEvent) {
            $records->recordEvent($actor, $greenhouse, $data['title'], $scheduledAt);

            return redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-history')
                ->with('greenhouse_notice', 'رویداد ثبت شد.');
        }

        $selection = $request->validate([
            'recipients' => [$request->boolean('sms_workspace') ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:50'],
            'recipients.*' => ['required', 'integer', 'distinct'],
            'visit_label' => ['nullable', 'string', 'max:100'],
            'report_url' => ['nullable', 'url:http,https', 'max:255'],
        ]);
        $greenhouse->loadMissing(['customer', 'additionalOwners']);
        $owners = $greenhouse->additionalOwners->concat([$greenhouse->customer])->filter()->keyBy('id');
        $recipients = $selection['recipients'] ?? [$greenhouse->customer_id];
        if (filled($selection['report_url'] ?? null) && str_contains($data['message'], '{{report}}')) {
            $link = ReportLink::available()->where('token', basename(parse_url($selection['report_url'], PHP_URL_PATH) ?? ''))
                ->whereHas('version.report', fn ($report) => $report->where('greenhouse_id', $greenhouse->id))->first();
            if (! $link || $link->publicUrl() !== $selection['report_url']
                || count($recipients) !== 1 || (int) $recipients[0] !== $link->recipient_id) {
                throw ValidationException::withMessages(['report_url' => 'لینک فعال گزارش همین گلخانه را برای مالک تعیین‌شدهٔ آن انتخاب کنید.']);
            }
        }
        $messages = [];
        foreach ($recipients as $id) {
            $owner = $owners->get($id);
            if (! $owner || ! Mobile::isValid(Mobile::normalize($owner->mobile))) {
                throw ValidationException::withMessages(['recipients' => 'فقط مالک همین گلخانه با شماره همراه معتبر را انتخاب کنید.']);
            }
            $message = strtr($data['message'], [
                '{{customer}}' => $owner->full_name,
                '{{greenhouse}}' => $greenhouse->name,
                '{{visit}}' => $selection['visit_label'] ?? '{{visit}}',
                '{{report}}' => $selection['report_url'] ?? '{{report}}',
            ]);
            if (preg_match('/\{\{[^{}]*\}\}/u', $message) || mb_strlen($message) > 1000) {
                throw ValidationException::withMessages(['message' => 'متغیرهای پیام را تکمیل کنید. متن نهایی حداکثر ۱۰۰۰ نویسه باشد.']);
            }
            $messages[$id] = $message;
        }

        $items = DB::transaction(function () use ($greenhouse, $actor, $kind, $messages, $scheduledAt) {
            $items = $greenhouse->schedules()->createMany(collect($messages)->map(fn ($message, $id) => [
                'actor_id' => $actor->id, 'customer_id' => $id,
                'kind' => $kind, 'status' => 'pending',
                'message' => $message, 'scheduled_at' => $scheduledAt->utc(),
            ])->values()->all());
            app(ActivityLogger::class)->log($greenhouse, match ($kind) {
                'reminder' => 'greenhouse_reminder_scheduled',
                'sms' => 'greenhouse_sms_requested',
            }, actor: $actor);

            return $items;
        });
        if ($sendNow) {
            $items->each($scheduler->process(...));
        }

        return ($request->boolean('sms_workspace')
            ? to_route('sms.index', ['greenhouse' => $greenhouse->id])
            : redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-history'))
            ->with('greenhouse_notice', $sendNow ? 'نتیجهٔ ارسال آزمایشی در تاریخچه ثبت شد.' : 'یادآوری ثبت شد.');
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

        return [array_intersect_key($data, array_flip(['title', 'message'])), $scheduledAt];
    }
}
