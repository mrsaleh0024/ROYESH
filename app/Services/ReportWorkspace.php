<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\ReportVersion;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitEntry;
use App\Models\VisitPhoto;
use App\Support\JalaliDate;
use App\Support\Mobile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReportWorkspace
{
    public function canView(User $user, Greenhouse $greenhouse): bool
    {
        $hasReportPermission = collect(WorkspacePermission::reports())->contains(fn ($permission) => $user->hasWorkspacePermission($permission));
        if (! $hasReportPermission) {
            return false;
        }

        return $greenhouse->trashed()
            ? Greenhouse::withTrashed()->visibleTo($user)->whereKey($greenhouse->id)->exists()
            : Gate::forUser($user)->allows('view', $greenhouse);
    }

    public function visits(Request $request, Greenhouse $greenhouse): Builder
    {
        return Visit::query()->where('greenhouse_id', $greenhouse->id)
            ->where('status', 'completed')
            ->when(! $request->user()->hasWorkspacePermission(WorkspacePermission::ViewVisits), fn ($query) => $query->whereRaw('1 = 0'));
    }

    public function samples(Request $request, Greenhouse $greenhouse): Builder
    {
        return VisitEntry::query()->where('kind', 'sample')
            ->whereIn('visit_id', $this->visits($request, $greenhouse)->select('id'))
            ->when(! Gate::allows('viewLabResults', $greenhouse), fn ($query) => $query->whereRaw('1 = 0'));
    }

    public function photos(Request $request, Greenhouse $greenhouse): Builder
    {
        return VisitPhoto::query()->whereIn('visit_id', $this->visits($request, $greenhouse)->select('id'));
    }

    public function input(Request $request, Greenhouse $greenhouse, ?ReportVersion $draft, array &$paths): array
    {
        $data = $request->validate([
            'report_date' => ['required', 'string', 'max:20'],
            'visit_id' => ['nullable', 'integer'],
            'findings' => ['nullable', 'string', 'max:30000'],
            'conclusion' => ['nullable', 'string', 'max:15000'],
            'recommendation' => ['nullable', 'string', 'max:15000'],
            'follow_up' => ['nullable', 'string', 'max:500'],
            'lab_results' => [Gate::allows('viewLabResults', $greenhouse) ? 'nullable' : 'prohibited', 'string', 'max:10000'],
            'references' => ['nullable', 'array', 'max:20'],
            'references.*' => ['required', 'integer', 'distinct'],
            'samples' => ['nullable', 'array', 'max:20'],
            'samples.*' => ['required', 'integer', 'distinct'],
            'photos' => ['nullable', 'array', 'max:12'],
            'photos.*' => ['required', 'integer', 'distinct'],
            'keep_assets' => ['nullable', 'array', 'max:20'],
            'keep_assets.*' => ['required', 'uuid', 'distinct'],
            'attachments' => ['nullable', 'array', 'max:8'],
            'attachments.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $reportDate = JalaliDate::toGregorian($data['report_date'], 'report_date');
        $canSeeVisits = $request->user()->hasWorkspacePermission(WorkspacePermission::ViewVisits);
        $canSeeLabs = Gate::allows('viewLabResults', $greenhouse);
        $visitId = $draft?->visit_id;
        $primaryVisit = null;
        if ($canSeeVisits) {
            $visitId = $data['visit_id'] ?? null;
            $primaryVisit = $visitId ? $this->checkSelection($this->visits($request, $greenhouse), [$visitId], 'visit_id')->first() : null;
        } elseif (filled($data['visit_id'] ?? null)) {
            abort(403);
        }

        $content = $draft?->content ?? [];
        foreach (['findings', 'conclusion', 'recommendation', 'follow_up'] as $field) {
            $content[$field] = $data[$field] ?? null;
        }
        if ($canSeeLabs) {
            $content['lab_results'] = $data['lab_results'] ?? null;
        }
        if ($canSeeLabs && $canSeeVisits) {
            $content['samples'] = $this->checkSelection($this->samples($request, $greenhouse), $data['samples'] ?? [], 'samples')
                ->map(fn (VisitEntry $sample) => $sample->only(['id', 'visit_id', 'title', 'sample_code']))->all();
        } elseif (! empty($data['samples'])) {
            abort(403);
        }
        if ($canSeeVisits) {
            $content['references'] = $this->checkSelection($this->visits($request, $greenhouse), $data['references'] ?? [], 'references')
                ->map(fn (Visit $visit) => $this->visitLabel($visit))->all();
            $content['primary_visit'] = $primaryVisit ? $this->visitLabel($primaryVisit) : null;
        }

        $photos = $this->checkSelection($this->photos($request, $greenhouse), $data['photos'] ?? [], 'photos');
        $assets = array_intersect_key($content['assets'] ?? [], array_flip($data['keep_assets'] ?? []));
        if (count($assets) + count($photos) + count($data['attachments'] ?? []) > 20) {
            throw ValidationException::withMessages(['attachments' => 'حداکثر ۲۰ فایل در هر نسخه قابل ثبت است.']);
        }
        foreach ($photos as $photo) {
            if (! in_array($photo->mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages(['photos' => 'قالب یکی از عکس‌ها قابل استفاده نیست.']);
            }
            $key = (string) Str::uuid();
            $path = 'reports/assets/'.$key;
            if (! Storage::disk('local')->copy($photo->path, $path)) {
                throw new RuntimeException('Report photo could not be copied.');
            }
            $paths[] = $path;
            $assets[$key] = ['path' => $path, 'name' => 'عکس بازدید '.$photo->visit_id, 'mime' => $photo->mime];
        }
        foreach ($data['attachments'] ?? [] as $upload) {
            $assets[(string) Str::uuid()] = $this->storeAsset($upload, $paths);
        }
        $content['assets'] = $assets;

        return ['visit_id' => $visitId, 'report_date' => $reportDate, 'content' => $content];
    }

    public function storeAsset(UploadedFile $file, array &$paths): array
    {
        $path = $file->store('reports/assets', 'local');
        if (! $path) {
            throw new RuntimeException('Report attachment could not be stored.');
        }
        $paths[] = $path;

        return ['path' => $path, 'name' => Str::limit($file->getClientOriginalName(), 170, ''), 'mime' => $file->getMimeType()];
    }

    public function visitContent(Visit $visit): array
    {
        $summary = trim((string) $visit->summary);
        $summaryLines = array_map(trim(...), preg_split('/\R/u', $summary));
        $observations = $visit->entries()->where('kind', 'observation')->get(['title', 'description'])
            ->map(function (VisitEntry $entry): string {
                $parts = [trim((string) $entry->title), trim((string) $entry->description)];

                return implode(' — ', array_unique(array_filter($parts, fn (string $part): bool => $part !== '')));
            })
            ->reject(fn (string $observation): bool => $observation === '' || $observation === $summary || in_array($observation, $summaryLines, true))
            ->uniqueStrict()
            ->join("\n");
        $findings = implode("\n\n", array_filter([$summary, $observations], fn (string $part): bool => $part !== ''));

        return [
            'findings' => mb_substr($findings, 0, 30000),
            'recommendation' => $visit->recommendation,
        ];
    }

    public function visitLabel(Visit $visit): array
    {
        return ['id' => $visit->id, 'type' => Visit::TYPES[$visit->type], 'date' => $visit->visited_at?->copy()->setTimezone('Asia/Tehran')->toDateString()];
    }

    public function recipient(Report $report, Greenhouse $greenhouse): string
    {
        if ($report->customer_id !== $greenhouse->customer_id) {
            throw ValidationException::withMessages(['link' => 'گیرنده پرونده عوض شده است. برای مشتری جدید گزارش جداگانه بسازید.']);
        }

        return (string) $greenhouse->contact_mobile;
    }

    public function recipients(Greenhouse $greenhouse): SupportCollection
    {
        $greenhouse->loadMissing(['customer', 'additionalOwners']);

        return $greenhouse->additionalOwners->toBase()->concat(collect([$greenhouse->customer])->filter())
            ->unique('id')->sortBy('full_name')->mapWithKeys(function ($owner) use ($greenhouse): array {
                $mobile = Mobile::normalize($owner->mobile);
                if (! Mobile::isValid($mobile) && $owner->id === $greenhouse->customer_id) {
                    $mobile = Mobile::normalize($greenhouse->contact_mobile);
                }

                return [$owner->id => ['name' => $owner->full_name, 'mobile' => $mobile]];
            });
    }

    public function issue(ReportVersion $version, string $mobile, ?int $recipientId = null, int $days = 7): ReportLink
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            try {
                return DB::transaction(fn () => $version->links()->create([
                    'token' => $recipientId === null ? bin2hex(random_bytes(32)) : rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
                    'code' => $code,
                    'code_fingerprint' => hash_hmac('sha256', $code, (string) config('app.key')),
                    'mobile' => $mobile,
                    'recipient_id' => $recipientId,
                    'expires_at' => $recipientId === null ? null : now()->addDays($days),
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException('A unique report code could not be allocated.');
    }

    private function checkSelection(Builder $query, array $ids, string $field): Collection
    {
        $records = $ids === [] ? $query->getModel()->newCollection() : $query->whereKey(array_map('intval', $ids))->get();
        if ($records->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'یک یا چند مورد انتخابی در دسترس نیست.']);
        }

        return $records;
    }
}
