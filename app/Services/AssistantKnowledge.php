<?php

namespace App\Services;

use App\Models\AssistantSetting;
use App\Models\AssistantSource;
use App\Models\CatalogItem;
use App\Models\CultivationCycle;
use App\Models\Greenhouse;
use App\Models\ReportVersion;
use App\Models\Visit;
use App\Models\VisitAction;
use App\Models\VisitEntry;
use App\Models\VisitIssue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AssistantKnowledge
{
    private const GROWTH = ['مرحله نشا', 'رشد رویشی', 'گلدهی', 'میوه‌دهی', 'برداشت', 'جوانه‌زنی'];

    private const CLIMATES = ['گرم و خشک', 'گرم و مرطوب', 'معتدل', 'سرد'];

    private const TERMS = [
        'خیار', 'گوجه‌فرنگی', 'گوجه', 'فلفل', 'توت‌فرنگی', 'بادمجان', 'کاهو', 'طالبی', 'کدو',
        'مرحله نشا', 'رشد رویشی', 'گلدهی', 'میوه‌دهی', 'برداشت', 'جوانه‌زنی',
        'زردی', 'کلروز', 'پژمردگی', 'لکه برگی', 'ریزش گل', 'سوختگی', 'کوتولگی', 'رشد کم',
        'سفیدک پودری', 'سفیدک داخلی', 'بوتریتیس', 'فوزاریوم', 'پیتیوم', 'پوسیدگی ریشه',
        'کنه تارتن', 'تریپس', 'سفیدبالک', 'شته', 'توتا', 'نماتد',
        'شوری', 'کمبود آهن', 'کمبود کلسیم', 'کمبود نیتروژن', 'تنش گرمایی', 'تنش سرمایی',
        'تهویه', 'تنظیم آبیاری', 'کاهش آبیاری', 'افزایش آبیاری', 'اصلاح تغذیه', 'شستشوی بستر',
        'حذف بوته', 'کنترل بیولوژیک', 'تله چسبنده', 'هرس', 'ضدعفونی', 'جداسازی',
        'بهبود', 'بدون تغییر', 'کاهش علائم', 'افزایش علائم', 'عود', 'بهبود جزئی', 'تشدید',
        'خاکی', 'هیدروپونیک', 'کوکوپیت', 'پرلیت', 'پشم سنگ', 'اسپانیایی', 'تونلی',
        'گرم و خشک', 'گرم و مرطوب', 'معتدل', 'سرد', 'بهار', 'تابستان', 'پاییز', 'زمستان',
    ];

    public function __construct(private AssistantGateway $gateway) {}

    // Free text stays local. Only the canonical vocabulary can cross the provider boundary.
    public function terms(?string $text): array
    {
        $text = preg_replace('/(?<![\p{L}\p{N}])(?:GH|CC|RPT)[\s-]*\d+/iu', ' ', $text ?? '') ?? '';
        $text = str_replace(['ي', 'ى', 'ك', '‌'], ['ی', 'ی', 'ک', ' '], mb_strtolower($text));
        $matched = [];
        foreach (self::TERMS as $term) {
            $parts = preg_split('/[\s‌]+/u', $term);
            $pattern = implode('[\s‌]+', array_map(fn ($part) => preg_quote($part, '/'), $parts));
            if (preg_match('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/u', $text)) {
                $matched[] = $term;
            }
        }

        return $matched;
    }

    public function completedVisits(): Builder
    {
        return Visit::query()->where('status', 'completed')->whereNotNull('finalized_at')->whereHas('greenhouse');
    }

    public function growth(array $terms): array
    {
        return array_values(array_intersect(self::GROWTH, $terms));
    }

    public function climate(array $terms): array
    {
        return array_values(array_intersect(self::CLIMATES, $terms));
    }

    public function externalFacts(array $facts): array
    {
        unset($facts['catalog'], $facts['report_version']);

        return $facts;
    }

    public function sync(): void
    {
        $completed = $this->completedVisits()->select('id');
        $liveRecords = [
            'visit' => clone $completed,
            'issue' => VisitIssue::whereIn('visit_id', clone $completed)->select('id'),
            'lab' => VisitEntry::where('kind', 'sample')->whereNotNull('lab_result')->whereIn('visit_id', clone $completed)->select('id'),
            'report' => ReportVersion::query()->whereNotNull('finalized_at')->whereHas('report.greenhouse')->select('report_id'),
        ];
        foreach ($liveRecords as $kind => $records) {
            AssistantSource::where('kind', $kind)->where('eligible', true)->whereNotIn('record_id', $records)
                ->update(['eligible' => false]);
        }

        $cycles = ['crop', 'variety', 'substrate'];
        $visitCycles = array_map(fn ($name) => 'cycles.'.$name, $cycles);
        $this->completedVisits()->with(['greenhouse', 'issues.actions', 'entries', ...$visitCycles])
            ->chunkById(50, function ($visits) use ($cycles): void {
                $locations = CultivationCycle::with($cycles)->whereKey($visits->flatMap(fn (Visit $visit) => $visit->issues->pluck('cycle_id'))->filter()->unique()->all())->get()->keyBy('id');
                foreach ($visits as $visit) {
                    $conditions = $this->conditions($visit->greenhouse, $visit->cycles, $visit->visited_at?->month);
                    $observations = $visit->entries->where('kind', 'observation')->map(fn ($entry) => $entry->title.' '.$entry->description)->implode(' ');
                    $this->record('visit', $visit->id, $visit->greenhouse_id, [
                        ...$conditions, 'observations' => $this->terms($visit->summary.' '.$observations),
                        'recommendation' => $this->terms($visit->recommendation),
                    ]);
                    foreach ($visit->issues as $issue) {
                        $cycle = $locations->get($issue->cycle_id);
                        $terms = $this->terms($issue->title.' '.$issue->description);
                        $this->record('issue', $issue->id, $visit->greenhouse_id, [
                            ...($cycle ? $this->conditions($visit->greenhouse, collect([$cycle]), $visit->visited_at?->month) : $conditions),
                            'observations' => $terms,
                            'growth' => $this->growth($terms),
                            'climate' => $this->climate($terms),
                            'status' => VisitIssue::STATUSES[$issue->status],
                            'actions' => $issue->actions->take(8)->map(fn (VisitAction $action) => $this->action($action))->all(),
                        ]);
                    }
                    foreach ($visit->entries->where('kind', 'sample')->whereNotNull('lab_result') as $sample) {
                        $this->record('lab', $sample->id, $visit->greenhouse_id, [
                            ...$conditions,
                            'observations' => $this->terms(VisitEntry::LAB_TESTS[$sample->lab_test] ?? ''),
                            'lab_test' => VisitEntry::LAB_TESTS[$sample->lab_test] ?? null,
                            'lab_result' => VisitEntry::LAB_RESULTS[$sample->lab_result] ?? null,
                        ]);
                    }
                }
            });

        ReportVersion::query()->whereNotNull('finalized_at')->whereHas('report.greenhouse')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('report_versions as newer')
                    ->whereColumn('newer.report_id', 'report_versions.report_id')
                    ->whereColumn('newer.number', '>', 'report_versions.number')->whereNotNull('newer.finalized_at');
            })->with(['report.greenhouse'])->chunkById(50, function ($versions): void {
                foreach ($versions as $version) {
                    $report = $version->report;
                    $this->record('report', $report->id, $report->greenhouse_id, [
                        'report_version' => $version->number,
                        'observations' => $this->terms(data_get($version->content, 'findings')),
                        'conclusion' => $this->terms(data_get($version->content, 'conclusion')),
                        'recommendation' => $this->terms(data_get($version->content, 'recommendation')),
                    ]);
                }
            });

        DB::table('assistant_settings')->insertOrIgnore(['id' => 1]);
        $setting = AssistantSetting::findOrFail(1);
        $setting->forceFill(['last_sync_at' => now()])->save();
        $key = $this->gateway->embeddingKey($setting);
        if (! $key) {
            return;
        }

        $connection = $this->gateway->connection('embedding', $setting);
        $profile = $this->gateway->embeddingProfile($connection);
        $rebuilding = $profile !== $this->gateway->activeEmbeddingProfile($setting);
        $pending = AssistantSource::searchable()->when($rebuilding,
            fn ($query) => $query->where(fn ($row) => $row->whereNull('pending_profile')->orWhere('pending_profile', '!=', $profile)),
            fn ($query) => $query->whereNull('embedding'),
        );
        $started = hrtime(true);
        foreach ((clone $pending)->where(fn ($query) => $query->whereNull('retry_after')->orWhere('retry_after', '<=', now()))
            ->orderByRaw('CASE WHEN retry_after IS NULL THEN 0 ELSE 1 END')->orderBy('retry_after')->orderBy('id')->limit(12)->get() as $source) {
            if (hrtime(true) - $started >= 45_000_000_000) {
                break;
            }
            $matching = AssistantSource::searchable()->where('fingerprint', $source->fingerprint)
                ->when($rebuilding, fn ($query) => $query->where('pending_profile', $profile)->whereNotNull('pending_embedding'),
                    fn ($query) => $query->whereNotNull('embedding'))
                ->first([$rebuilding ? 'pending_embedding' : 'embedding']);
            $vector = ($rebuilding ? $matching?->pending_embedding : $matching?->embedding)
                ?? $this->gateway->embedding($this->externalFacts($source->facts), $key, connection: $connection);
            $failure = $vector === null ? ($this->gateway->lastError ?? 'invalid_output') : null;
            $update = [
                'retry_after' => $failure ? now()->startOfMinute()->addMinute() : null,
                'embedding_error' => $failure,
            ];
            if ($vector !== null) {
                $update[$rebuilding ? 'pending_embedding' : 'embedding'] = json_encode($vector, JSON_THROW_ON_ERROR);
                if ($rebuilding) {
                    $update['pending_profile'] = $profile;
                } else {
                    $update['embedding_profile'] = $profile;
                }
                if ($source->embedding_error) {
                    $update['embedding_recovered_at'] = now();
                }
            }
            AssistantSource::query()->whereKey($source->id)->where('fingerprint', $source->fingerprint)->where('eligible', true)
                ->where('excluded', false)->update($update);
            if ($failure && preg_match('/^(?:http_(?:401|403|404|429|5)|connection|timeout|invalid_destination)/', $failure)) {
                (clone $pending)->whereNull('embedding_error')->update([
                    'embedding_error' => $failure, 'retry_after' => $update['retry_after'],
                ]);
                break;
            }
        }

        if ($rebuilding && ! $pending->exists()) {
            DB::transaction(function () use ($profile): void {
                $setting = AssistantSetting::query()->lockForUpdate()->findOrFail(1);
                if ($this->gateway->embeddingProfile($this->gateway->connection('embedding', $setting)) !== $profile
                    || AssistantSource::searchable()->where(fn ($row) => $row->whereNull('pending_profile')->orWhere('pending_profile', '!=', $profile))->exists()) {
                    return;
                }

                AssistantSource::where('pending_profile', $profile)->update([
                    'embedding' => DB::raw('pending_embedding'), 'embedding_profile' => $profile, 'pending_embedding' => null, 'pending_profile' => null,
                ]);
                AssistantSource::whereNotIn('id', AssistantSource::searchable()->select('id'))
                    ->whereNotNull('embedding')->update(['embedding' => null]);
                $setting->forceFill(['active_embedding_profile' => $profile])->save();
            });
        }
    }

    public function conditions(Greenhouse $greenhouse, Collection $cycles, ?int $month = null): array
    {
        $structure = $greenhouse->structure_type_id
            ? CatalogItem::find($greenhouse->structure_type_id)?->label_fa : null;

        return array_filter([
            'catalog' => array_filter([
                'crop' => $cycles->pluck('crop_id')->filter()->unique()->values()->all(),
                'variety' => $cycles->pluck('variety_id')->filter()->unique()->values()->all(),
                'substrate' => $cycles->pluck('substrate_id')->filter()->unique()->values()->all(),
                'structure' => $greenhouse->structure_type_id ? [$greenhouse->structure_type_id] : [],
            ]),
            'crop' => $this->terms($cycles->pluck('crop.label_fa')->filter()->implode(' ')),
            'variety' => $this->terms($cycles->pluck('variety.label_fa')->filter()->implode(' ')),
            'substrate' => $this->terms($cycles->pluck('substrate.label_fa')->filter()->implode(' ')),
            'structure' => $this->terms($structure),
            'season' => $month ? ['زمستان', 'زمستان', 'بهار', 'بهار', 'بهار', 'تابستان', 'تابستان', 'تابستان', 'پاییز', 'پاییز', 'پاییز', 'زمستان'][$month - 1] : null,
        ]);
    }

    private function action(VisitAction $action): array
    {
        return [
            'action' => $this->terms($action->title.' '.$action->description),
            'status' => VisitAction::STATUSES[$action->status],
            'result' => isset(VisitAction::OUTCOMES[$action->outcome])
                ? [VisitAction::OUTCOMES[$action->outcome]] : $this->recordedOutcome($action->result),
            'evaluation_days' => $action->performed_on && $action->evaluated_on
                ? (int) $action->performed_on->diffInDays($action->evaluated_on) : null,
        ];
    }

    private function recordedOutcome(?string $result): array
    {
        $result = trim($result ?? '', " \t\n\r.");
        $outcomes = ['بهبود', 'بدون تغییر', 'کاهش علائم', 'افزایش علائم', 'عود', 'بهبود جزئی', 'تشدید'];

        return in_array($result, $outcomes, true) ? [$result] : [];
    }

    private function record(string $kind, int $id, int $greenhouse, array $facts): void
    {
        $fingerprint = hash('sha256', AssistantGateway::EMBEDDING.json_encode($facts, JSON_THROW_ON_ERROR));
        $source = AssistantSource::firstOrNew(['kind' => $kind, 'record_id' => $id]);
        if ($source->fingerprint === $fingerprint) {
            if (! $source->eligible) {
                $source->update(['eligible' => true]);
            }

            return;
        }

        $source->fill([
            'greenhouse_id' => $greenhouse, 'facts' => $facts, 'fingerprint' => $fingerprint,
            'eligible' => true, 'embedding' => null, 'pending_embedding' => null, 'pending_profile' => null, 'retry_after' => null, 'confirmed_by' => null,
        ])->save();
    }
}
