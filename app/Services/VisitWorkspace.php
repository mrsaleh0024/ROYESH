<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitAction;
use App\Models\VisitEntry;
use App\Models\VisitIssue;
use App\Support\JalaliDate;
use App\Support\Mobile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class VisitWorkspace
{
    public function canView(User $user, Greenhouse $greenhouse): bool
    {
        return Gate::forUser($user)->allows('view', $greenhouse) && $this->canSeeHistory($user);
    }

    public function canSeeHistory(User $user): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::ViewVisits);
    }

    public function canEdit(User $user, Visit $visit): bool
    {
        return match ($visit->status) {
            'completed' => $user->hasWorkspacePermission(WorkspacePermission::EditFinalVisits),
            'cancelled' => false,
            default => $user->hasWorkspacePermission(WorkspacePermission::RecordVisits),
        };
    }

    public function experts(Greenhouse $greenhouse, User $actor): Builder
    {
        $query = User::query()->where('status', 'active')->where(function (Builder $users) use ($greenhouse): void {
            $users->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'super_admin'))
                ->orWhere(function (Builder $experts) use ($greenhouse): void {
                    $experts->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'expert'))
                        ->where(function (Builder $eligible) use ($greenhouse): void {
                            $eligible->whereHas('assignedGreenhouses', fn (Builder $records) => $records->whereKey($greenhouse->id))
                                ->orWhereJsonContains('workspace_permissions', WorkspacePermission::AllGreenhouses->value);
                        });
                });
        });

        return $actor->isSeniorExpert() ? $query : $query->whereKey($actor->id);
    }

    public function save(Request $request, Greenhouse $greenhouse, ?Visit $visit = null): Visit
    {
        $actor = $request->user();
        if ($request->input('mode') === 'scheduled') {
            return $this->schedule($request, $greenhouse, $visit);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Visit::TYPES))],
            'mode' => ['nullable', Rule::in(['completed'])],
            'expert_id' => ['nullable', 'integer'],
            'visit_date' => ['nullable', 'string', 'max:10'],
            'visit_time' => ['nullable', 'string', 'max:5'],
            'urgency_reason' => ['nullable', 'required_if:type,emergency', 'string', 'max:3000'],
            'summary' => ['nullable', 'string', 'max:6000'],
            'recommendation' => ['nullable', 'string', 'max:6000'],
            'follow_up_issue_id' => ['nullable', 'required_if:type,follow_up', 'integer'],
            'follow_up_action_id' => ['nullable', 'integer'],
            'zones' => ['nullable', 'array', 'max:100'],
            'zones.*' => ['integer', 'distinct', Rule::exists('zones', 'id')->where('greenhouse_id', $greenhouse->id)],
            'cycles' => ['nullable', 'array', 'max:100'],
            'cycles.*' => ['integer', 'distinct', Rule::exists('cultivation_cycles', 'id')->where('greenhouse_id', $greenhouse->id)],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*' => ['array'],
            'items.*.kind' => ['required', Rule::in(['observation', 'sample', 'issue'])],
        ], $this->messages());

        return $this->writeWithPhotos(function (array &$paths) use ($request, $greenhouse, $visit, $actor, $data): Visit {
            if ($visit) {
                $visit = $greenhouse->visits()->lockForUpdate()->findOrFail($visit->id);
                abort_unless($this->canEdit($actor, $visit), 403);
            } else {
                abort_unless($actor->hasWorkspacePermission(WorkspacePermission::RecordVisits), 403);
            }

            $before = $visit ? $this->snapshot($visit) : null;
            $expertId = $this->responsibleExpert($greenhouse, $actor, $data['expert_id'] ?? null, $visit?->expert_id);
            $visitedAt = $this->timestamp($data);
            if (blank($data['summary'] ?? null)) {
                throw ValidationException::withMessages(['summary' => 'جمع‌بندی بازدید نهایی را وارد کنید.']);
            }
            if ($visitedAt && $visitedAt->isFuture()) {
                throw ValidationException::withMessages(['visit_date' => 'زمان انجام بازدید نمی‌تواند در آینده باشد.']);
            }

            $issue = null;
            $action = null;
            if ($data['type'] === 'follow_up') {
                $issue = $greenhouse->visitIssues()->whereKey($data['follow_up_issue_id'])->first();
                if (! $issue || ($visit && $issue->visit_id >= $visit->id)) {
                    throw ValidationException::withMessages(['follow_up_issue_id' => 'مشکلی از بازدیدهای قبلی همین گلخانه انتخاب کنید.']);
                }
                if (! empty($data['follow_up_action_id'])) {
                    $action = $issue->actions()->find($data['follow_up_action_id']);
                    if (! $action) {
                        throw ValidationException::withMessages(['follow_up_action_id' => 'اقدام باید به مشکل انتخاب‌شده مربوط باشد.']);
                    }
                }
            }

            $visit ??= $greenhouse->visits()->make();
            $visit->fill([
                'expert_id' => $expertId, 'type' => $data['type'], 'status' => 'completed',
                'visited_at' => $visitedAt, 'finalized_at' => $visit->finalized_at ?? now(),
                'urgency_reason' => $data['type'] === 'emergency' ? $data['urgency_reason'] : null,
                'summary' => $data['summary'] ?? null, 'recommendation' => $data['recommendation'] ?? null,
                'follow_up_issue_id' => $issue?->id, 'follow_up_action_id' => $action?->id,
            ])->save();
            $visit->zones()->sync($data['zones'] ?? []);
            $visit->cycles()->sync($data['cycles'] ?? []);
            $this->revision($visit, $actor, $before ? 'visit_updated' : 'visit_created', $before, $this->snapshot($visit));

            foreach ($data['items'] ?? [] as $index => $item) {
                $itemRequest = new Request(
                    request: array_replace($item, $request->input("items.$index", []), ['status' => 'open']),
                    files: $request->file("items.$index", []),
                    server: ['REQUEST_METHOD' => 'POST'],
                );
                $itemRequest->setUserResolver($request->getUserResolver());
                try {
                    if ($item['kind'] === 'issue') {
                        $this->issue($itemRequest, $greenhouse, $visit, sharedPaths: $paths);
                    } else {
                        $this->entry($itemRequest, $greenhouse, $visit, sharedPaths: $paths);
                    }
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $field => $messages) {
                        $errors["items.$index.$field"] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }

            return $visit;
        });
    }

    private function schedule(Request $request, Greenhouse $greenhouse, ?Visit $visit): Visit
    {
        $actor = $request->user();
        abort_unless($actor->hasWorkspacePermission(WorkspacePermission::RecordVisits), 403);
        $data = $request->validate([
            'scheduled_date' => ['required', 'string', 'max:10'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'schedule_note' => ['nullable', 'string', 'max:3000'],
        ], $this->messages());
        $date = Carbon::parse(JalaliDate::toGregorian($data['scheduled_date'], 'scheduled_date').' '.($data['scheduled_time'] ?? '00:00'), 'Asia/Tehran');
        if ($date->lt(today('Asia/Tehran'))) {
            throw ValidationException::withMessages(['scheduled_date' => 'تاریخ برنامه باید امروز یا بعد از آن باشد.']);
        }

        return DB::transaction(function () use ($greenhouse, $visit, $actor, $data, $date): Visit {
            if ($visit) {
                $visit = $greenhouse->visits()->lockForUpdate()->findOrFail($visit->id);
                abort_unless($visit->status === 'scheduled', 403);
            }
            $before = $visit ? $this->snapshot($visit) : null;
            $visit ??= $greenhouse->visits()->make(['expert_id' => $actor->id, 'type' => 'initial', 'status' => 'scheduled']);
            $visit->fill(['scheduled_at' => $date->utc(), 'schedule_note' => $data['schedule_note'] ?? null])->save();
            $this->revision($visit, $actor, $before ? 'visit_updated' : 'visit_created', $before, $this->snapshot($visit));

            return $visit;
        });
    }

    public function transition(Request $request, Visit $visit): void
    {
        $data = $request->validate(['status' => ['required', Rule::in(['completed', 'cancelled'])]], $this->messages());
        DB::transaction(function () use ($request, $visit, $data): void {
            $visit = Visit::lockForUpdate()->findOrFail($visit->id);
            $actor = $request->user();
            $before = $this->snapshot($visit);
            $status = $data['status'];
            if ($status === 'completed') {
                abort_unless($actor->hasWorkspacePermission(WorkspacePermission::FinalizeVisits) && $visit->status === 'draft', 403);
                if (! $visit->visited_at || blank($visit->summary)) {
                    throw ValidationException::withMessages(['status' => 'پیش از نهایی‌سازی، زمان انجام بازدید و جمع‌بندی کارشناسی را ثبت کنید.']);
                }
                $visit->finalized_at = now();
            } else {
                abort_unless($this->canEdit($actor, $visit) && in_array($visit->status, ['scheduled', 'draft'], true), 403);
            }
            $visit->status = $status;
            $visit->save();
            $this->revision($visit, $actor, 'visit_'.$status, $before, $this->snapshot($visit));
        });
    }

    public function entry(Request $request, Greenhouse $greenhouse, Visit $visit, ?int $entryId = null, ?array &$sharedPaths = null): void
    {
        $canWriteLab = $request->input('kind') === 'sample' && Gate::allows('viewLabResults', $greenhouse);
        $data = $request->validate(array_replace($this->itemRules($greenhouse), [
            'kind' => ['required', Rule::in(array_keys(VisitEntry::KINDS))],
            'sample_code' => ['nullable', 'required_if:kind,sample', 'string', 'max:80'],
            'description' => ['nullable', 'required_if:kind,observation', 'string', 'max:6000'],
            'lab_test' => [$canWriteLab ? 'required_with:lab_result' : 'prohibited', 'nullable', Rule::in(array_keys(VisitEntry::LAB_TESTS))],
            'lab_result' => [$canWriteLab ? 'required_with:lab_test' : 'prohibited', 'nullable', Rule::in(array_keys(VisitEntry::LAB_RESULTS))],
        ]), $this->messages());
        $this->checkLocation($greenhouse, $data);
        $write = function (array &$paths) use ($request, $visit, $data, $entryId, $sharedPaths, $canWriteLab): void {
            $visit = Visit::lockForUpdate()->findOrFail($visit->id);
            abort_unless(($sharedPaths !== null || $this->canEdit($request->user(), $visit)) && in_array($visit->status, ['draft', 'completed'], true), 403);
            $entry = $entryId ? $visit->entries()->lockForUpdate()->findOrFail($entryId) : $visit->entries()->make();
            abort_if($entryId && $entry->kind !== $data['kind'], 422);
            $fields = $this->itemFields($data) + [
                'kind' => $data['kind'], 'sample_code' => $data['kind'] === 'sample' ? $data['sample_code'] : null,
            ];
            if ($canWriteLab) {
                $fields += array_intersect_key($data, array_flip(['lab_test', 'lab_result']));
            }
            $before = $entry->exists ? $entry->only(array_keys($fields)) : null;
            $entry->fill($fields)->save();
            $photoIds = $this->photos($request, $visit, $entry, $data['kind'] === 'sample' ? 'samples' : 'observations', $paths);
            $this->revision($visit, $request->user(), $data['kind'].($entryId ? '_updated' : '_created'), $before, $fields + ['id' => $entry->id, 'added_photo_ids' => $photoIds]);
        };
        $sharedPaths === null ? $this->writeWithPhotos($write) : $write($sharedPaths);
    }

    public function issue(Request $request, Greenhouse $greenhouse, Visit $visit, ?int $issueId = null, ?array &$sharedPaths = null): void
    {
        $actor = $request->user();
        abort_unless($actor->hasWorkspacePermission(WorkspacePermission::ManageVisitIssues), 403);
        $data = $request->validate(array_replace($this->itemRules($greenhouse), [
            'description' => ['required', 'string', 'max:6000'],
            'status' => ['required', Rule::in(array_keys(VisitIssue::STATUSES))],
        ]), $this->messages());
        $this->checkLocation($greenhouse, $data);
        $write = function (array &$paths) use ($request, $greenhouse, $visit, $data, $issueId): void {
            $visit = Visit::lockForUpdate()->findOrFail($visit->id);
            abort_unless(in_array($visit->status, ['draft', 'completed'], true), 403);
            $issue = $issueId ? $visit->issues()->lockForUpdate()->findOrFail($issueId) : $visit->issues()->make();
            $fields = $this->itemFields($data) + ['status' => $data['status']];
            $before = $issue->exists ? $issue->only(array_keys($fields)) : null;
            $issue->fill($fields)->forceFill(['greenhouse_id' => $greenhouse->id])->save();
            $photoIds = $this->photos($request, $visit, $issue, 'issues', $paths);
            $this->revision($visit, $request->user(), $issueId ? 'issue_updated' : 'issue_created', $before, $fields + ['id' => $issue->id, 'added_photo_ids' => $photoIds]);
        };
        $sharedPaths === null ? $this->writeWithPhotos($write) : $write($sharedPaths);
    }

    public function action(Request $request, Greenhouse $greenhouse, Visit $visit, int $issueId, ?int $actionId = null): void
    {
        $actor = $request->user();
        abort_unless($actor->hasWorkspacePermission(WorkspacePermission::ManageVisitIssues), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:6000'],
            'expert_id' => ['nullable', 'integer'],
            'due_on' => ['nullable', 'string', 'max:10'],
            'performed_on' => ['nullable', 'string', 'max:10', 'required_with:evaluated_on'],
            'evaluated_on' => ['nullable', 'string', 'max:10'],
            'outcome' => ['nullable', Rule::in(array_keys(VisitAction::OUTCOMES))],
            'status' => ['required', Rule::in(array_keys(VisitAction::STATUSES))],
            'result' => ['nullable', 'required_if:status,completed', 'string', 'max:6000'],
        ], $this->messages());

        DB::transaction(function () use ($greenhouse, $visit, $issueId, $actionId, $actor, $data): void {
            $visit = Visit::lockForUpdate()->findOrFail($visit->id);
            abort_unless(in_array($visit->status, ['draft', 'completed'], true), 403);
            $issue = $visit->issues()->lockForUpdate()->findOrFail($issueId);
            $action = $actionId ? $issue->actions()->findOrFail($actionId) : $issue->actions()->make();
            $fields = [
                'title' => $data['title'], 'description' => $data['description'] ?? null,
                'expert_id' => $this->responsibleExpert($greenhouse, $actor, $data['expert_id'] ?? null, $action->expert_id),
                'due_on' => empty($data['due_on']) ? null : JalaliDate::toGregorian($data['due_on'], 'due_on'),
                'status' => $data['status'], 'result' => $data['result'] ?? null,
            ];
            foreach (['performed_on', 'evaluated_on'] as $dateField) {
                if (array_key_exists($dateField, $data)) {
                    $fields[$dateField] = filled($data[$dateField]) ? JalaliDate::toGregorian($data[$dateField], $dateField) : null;
                }
            }
            if (array_key_exists('outcome', $data)) {
                $fields['outcome'] = $data['outcome'];
            }
            $performed = array_key_exists('performed_on', $fields) ? $fields['performed_on'] : $action->performed_on?->toDateString();
            $evaluated = array_key_exists('evaluated_on', $fields) ? $fields['evaluated_on'] : $action->evaluated_on?->toDateString();
            if ($evaluated && (! $performed || $evaluated < $performed)) {
                throw ValidationException::withMessages(['evaluated_on' => 'تاریخ ارزیابی باید در روز اجرا یا پس از آن باشد.']);
            }
            $before = $action->exists ? $action->only(array_keys($fields)) : null;
            $action->fill($fields)->save();
            $this->revision($visit, $actor, $actionId ? 'action_updated' : 'action_created', $before, $fields + ['id' => $action->id, 'issue_id' => $issue->id]);
        });
    }

    private function responsibleExpert(Greenhouse $greenhouse, User $actor, ?int $requested, ?int $existing): int
    {
        $id = $requested ?? $existing ?? $actor->id;
        if ($id !== $existing && ! $this->experts($greenhouse, $actor)->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['expert_id' => 'کارشناس مسئول باید به این گلخانه دسترسی داشته باشد.']);
        }

        return $id;
    }

    private function timestamp(array $data): Carbon
    {
        $date = $data['visit_date'] ?? null;
        $time = $data['visit_time'] ?? null;
        if (! $date || ($time && ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', Mobile::latinDigits($time)))) {
            throw ValidationException::withMessages(['visit_date' => 'تاریخ بازدید را انتخاب کنید.']);
        }

        return Carbon::parse(JalaliDate::toGregorian($date, 'visit_date').' '.($time ? Mobile::latinDigits($time) : '00:00'), 'Asia/Tehran')->utc();
    }

    private function itemRules(Greenhouse $greenhouse): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:6000'],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')->where('greenhouse_id', $greenhouse->id)],
            'cycle_id' => ['nullable', 'integer', Rule::exists('cultivation_cycles', 'id')->where('greenhouse_id', $greenhouse->id)],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
            'camera_photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
        ];
    }

    private function checkLocation(Greenhouse $greenhouse, array $data): void
    {
        if (! empty($data['zone_id']) && ! empty($data['cycle_id'])) {
            $cycle = $greenhouse->cycles()->withTrashed()->findOrFail($data['cycle_id']);
            if ($cycle->zone_id !== null && (int) $cycle->zone_id !== (int) $data['zone_id']) {
                throw ValidationException::withMessages(['cycle_id' => 'این دوره کشت به سالن دیگری متصل است.']);
            }
        }
    }

    private function itemFields(array $data): array
    {
        return [
            'title' => $data['title'], 'description' => $data['description'] ?? null,
            'zone_id' => $data['zone_id'] ?? null, 'cycle_id' => $data['cycle_id'] ?? null,
        ];
    }

    private function writeWithPhotos(callable $operation): mixed
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($operation, &$paths) {
                return $operation($paths);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);

            throw $exception;
        }
    }

    private function photos(Request $request, Visit $visit, VisitEntry|VisitIssue $item, string $folder, array &$paths): array
    {
        $photos = $request->file('photos', []);
        if ($cameraPhoto = $request->file('camera_photo')) {
            $photos[] = $cameraPhoto;
        }
        if (count($photos) > 5) {
            throw ValidationException::withMessages(['photos' => 'در هر بار حداکثر پنج عکس اضافه کنید.']);
        }
        $ids = [];
        foreach ($photos as $photo) {
            $path = $photo->store("visits/{$visit->id}/{$folder}/{$item->id}", 'local');
            if ($path === false) {
                throw new RuntimeException('Visit photo storage failed.');
            }
            $paths[] = $path;
            $ids[] = $item->photos()->create(['visit_id' => $visit->id, 'path' => $path, 'mime' => $photo->getMimeType()])->id;
        }

        return $ids;
    }

    private function snapshot(Visit $visit): array
    {
        return $visit->only($visit->getFillable()) + [
            'zone_ids' => $visit->zones()->pluck('zones.id')->all(),
            'cycle_ids' => $visit->cycles()->pluck('cultivation_cycles.id')->all(),
        ];
    }

    private function revision(Visit $visit, User $actor, string $event, ?array $before, ?array $after): void
    {
        DB::table('visit_revisions')->insert([
            'visit_id' => $visit->id, 'user_id' => $actor->id, 'event' => $event,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        app(ActivityLogger::class)->log($visit->greenhouse, $event, description: (string) $visit->id, actor: $actor);
    }

    private function messages(): array
    {
        return [
            'required' => 'این بخش را تکمیل کنید.', 'required_if' => 'این بخش را تکمیل کنید.',
            'in' => 'گزینه معتبر نیست.', 'exists' => 'گزینه انتخاب‌شده به این گلخانه مربوط نیست.',
            'integer' => 'شناسه انتخاب‌شده معتبر نیست.', 'distinct' => 'هر گزینه را فقط یک بار انتخاب کنید.',
            'string' => 'متن واردشده معتبر نیست.', 'array' => 'فهرست واردشده معتبر نیست.', 'file' => 'فایل انتخاب‌شده قابل بارگذاری نیست.',
            'max' => 'حجم یا طول ورودی بیشتر از حد مجاز است.', 'mimetypes' => 'عکس باید JPEG، PNG یا WebP باشد.',
        ];
    }
}
