<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\AssistantSetting;
use App\Models\AssistantSource;
use App\Models\Greenhouse;
use App\Models\ReportVersion;
use App\Models\User;
use App\Models\VisitEntry;
use App\Models\VisitIssue;
use App\Support\JalaliDate;
use Illuminate\Support\Facades\Cache;

class GreenhouseAssistant
{
    public const MODES = ['similar' => 'موارد مشابه', 'history' => 'تاریخچه و مشکلات باز', 'compare' => 'مقایسه اقدامات و نتایج'];

    public function __construct(
        private AssistantKnowledge $knowledge,
        private AssistantGateway $gateway,
        private VisitWorkspace $visits,
        private ReportWorkspace $reports,
    ) {}

    public function history(User $user, Greenhouse $greenhouse): array
    {
        abort_unless($this->visits->canView($user, $greenhouse), 403);
        $visits = $this->knowledge->completedVisits()->where('greenhouse_id', $greenhouse->id)
            ->whereNotIn('id', AssistantSource::where('kind', 'visit')->where('excluded', true)->select('record_id'));
        $issues = $greenhouse->visitIssues()->where('status', '!=', 'closed')
            ->whereIn('visit_id', (clone $visits)->select('id'))
            ->whereNotIn('id', AssistantSource::where('kind', 'issue')->where('excluded', true)->select('record_id'));

        $reports = $this->reports->canView($user, $greenhouse)
            ? ReportVersion::query()->whereNotNull('finalized_at')
                ->whereHas('report', fn ($query) => $query->where('greenhouse_id', $greenhouse->id))
                ->whereNotIn('report_id', AssistantSource::where('kind', 'report')->where('excluded', true)->select('record_id'))
                ->with('report')->latest('report_date')->paginate(10, pageName: 'reports_page')
            : null;

        return [
            'visits' => (clone $visits)->latest('visited_at')->paginate(10, pageName: 'visits_page'),
            'issues' => $issues->with('actions')->latest('id')->paginate(10, pageName: 'issues_page'),
            'reports' => $reports,
        ];
    }

    public function modeFor(string $question, string $previous): string
    {
        return match (true) {
            (bool) preg_match('/تاریخچه|سابقه این|مشکل[\s‌]*های باز|مشکلات باز|موارد باز|مسائل باز|پرونده چه|بازدید[\s‌]*های قبلی/u', $question) => 'history',
            (bool) preg_match('/مقایسه|اقدام|نتیجه|پیگیری|درمان|راهکار/u', $question) => 'compare',
            (bool) preg_match('/مشابه|گلخانه[\s‌]*های دیگ|کدام گلخانه|چه گلخانه/u', $question) => 'similar',
            default => $previous,
        };
    }

    public function globalOverview(): array
    {
        $sources = AssistantSource::searchable()->where('kind', 'issue')->whereIn('record_id',
            VisitIssue::where('status', '!=', 'closed')
                ->whereIn('visit_id', $this->knowledge->completedVisits()->select('id'))->select('id'),
        );
        $open = (clone $sources)->count();
        $files = $sources->distinct()->count('greenhouse_id');

        return ['text' => 'در بانک دانش، '.$open.' مشکل باز از '.$files.' گلخانه ثبت شده است. برای دیدن موارد مرتبط، محصول یا علامت را مشخص کنید.', 'cards' => []];
    }

    public function chatHistory(User $user, Greenhouse $greenhouse): array
    {

        $history = $this->history($user, $greenhouse);
        $cards = [];
        $append = function (string $kind, string $title, string $url, ?string $date) use (&$cards, $greenhouse): void {
            $cards[] = [
                'number' => count($cards) + 1, 'kind' => $kind, 'title' => $title, 'facts' => [], 'differences' => [],
                'reference' => $this->fileReference($greenhouse, $url, $date),
            ];
        };
        $historyUrl = route('assistant.show', [$greenhouse, 'mode' => 'history']);
        foreach ($history['issues']->take(4) as $issue) {
            $append('issue', $issue->title, route('visits.show', [$greenhouse, $issue->visit_id]).'#issue-'.$issue->id, null);
        }
        foreach ($history['visits']->take(3) as $visit) {
            $append('visit', 'بازدید نهایی', route('visits.show', [$greenhouse, $visit]), $visit->visited_at ? JalaliDate::fromGregorian($visit->visited_at) : null);
        }
        foreach ($history['reports']?->take(3) ?? [] as $version) {
            $append('report', 'گزارش '.$version->report->number, route('reports.show', [$greenhouse, $version->report, 'version' => $version->number]), JalaliDate::fromGregorian($version->report_date));
        }
        $text = 'در این پرونده '.$history['visits']->total().' بازدید نهایی و '.$history['issues']->total().' مشکل باز ثبت شده است.';
        if ($history['reports']) {
            $text .= ' '.$history['reports']->total().' نسخه گزارش نهایی هم قابل مشاهده است.';
        }

        return ['cards' => $cards, 'text' => $text, 'history_url' => $historyUrl];
    }

    public function analyse(User $user, ?Greenhouse $greenhouse, string $mode, ?string $question, array $previousQuestions = []): array
    {
        $completed = $this->knowledge->completedVisits()->select('id');
        $conditions = [];
        $notes = collect();
        $focus = $this->knowledge->terms($question);
        $previousTerms = $this->knowledge->terms(implode(' ', $previousQuestions));
        if ($focus === []) {
            $focus = $previousTerms;
        } elseif (preg_match('/همان|همون|آن مورد|اون مورد|این مورد|این علائم|نتیجه[\s‌]*اش/u', $question ?? '')) {
            $focus = array_values(array_unique([...$focus, ...$previousTerms]));
        }

        $canViewLab = $user->hasWorkspacePermission(WorkspacePermission::ViewLabResults);
        if ($greenhouse) {
            $cycles = $greenhouse->cycles()->whereNotIn('status', ['completed', 'aborted'])->with(['crop', 'variety', 'substrate'])->limit(12)->get();
            $conditions = $this->knowledge->conditions($greenhouse, $cycles, now()->month);
            if ($focus === [] && $this->visits->canView($user, $greenhouse)) {
                $notes = AssistantSource::searchable()->where('greenhouse_id', $greenhouse->id)
                    ->where('kind', 'issue')->whereIn('record_id', VisitIssue::whereIn('visit_id', clone $completed)->select('id'))
                    ->latest('record_id')->limit(3)->get()->pluck('facts.observations')->flatten();
            }
        }
        $context = [...$conditions, 'observations' => $focus ?: $notes->unique()->values()->all()];
        $context['growth'] = $this->knowledge->growth($context['observations']);
        $context['climate'] = $this->knowledge->climate($context['observations']);
        if ($greenhouse && $canViewLab) {
            $context['lab'] = AssistantSource::searchable()->where('greenhouse_id', $greenhouse->id)->where('kind', 'lab')
                ->whereIn('record_id', VisitEntry::whereNotNull('lab_result')->whereIn('visit_id', clone $completed)->select('id'))
                ->latest('id')->limit(3)->get()->map(fn ($source) => [
                    'test' => $source->facts['lab_test'], 'result' => $source->facts['lab_result'],
                ])->all();
        }
        if (empty($context['observations'])) {
            return ['cards' => [], 'text' => 'کدام علامت یا مشکل را می‌خواهید مقایسه کنید؟ اگر مرحله رشد را می‌دانید، آن را هم وارد کنید.'];
        }

        $settings = AssistantSetting::find(1) ?? new AssistantSetting;
        $embedding = $this->gateway->connection('embedding', $settings);
        $profile = $this->gateway->embeddingProfile($embedding);
        $embeddingKey = $profile === $this->gateway->activeEmbeddingProfile($settings)
            ? $this->gateway->embeddingKey($settings) : null;
        $externalContext = $this->knowledge->externalFacts($context);
        $cacheKey = 'assistant-embedding:'.hash('sha256', $profile.json_encode($externalContext));
        $vector = $embeddingKey ? Cache::get($cacheKey) : null;
        if ($embeddingKey && $vector === null) {
            $vector = $this->gateway->embedding($externalContext, $embeddingKey, $user->id, $embedding);
            if ($vector !== null) {
                Cache::put($cacheKey, $vector, now()->addDay());
            }
        }

        $ranked = [];
        $ownCases = $greenhouse && $mode === 'compare'
            && preg_match('/این گلخانه|همین گلخانه|این پرونده|همین پرونده/u', $question ?? '')
            && ! preg_match('/مشابه|گلخانه.*دیگر/u', $question ?? '');
        $sources = AssistantSource::searchable()->when($greenhouse,
            fn ($query) => $query->where('greenhouse_id', $ownCases ? '=' : '!=', $greenhouse->id),
        )
            ->where(function ($query) use ($completed, $mode, $user, $canViewLab): void {
                $query->where(fn ($issues) => $issues->where('kind', 'issue')
                    ->whereIn('record_id', VisitIssue::whereIn('visit_id', clone $completed)->select('id')));
                if ($mode !== 'compare') {
                    $query->orWhere(fn ($visits) => $visits->where('kind', 'visit')->whereIn('record_id', clone $completed))
                        ->orWhere('kind', 'report');
                    if ($canViewLab) {
                        $query->orWhere(fn ($labs) => $labs->where('kind', 'lab')
                            ->whereIn('greenhouse_id', Greenhouse::visibleTo($user)->select('id'))
                            ->whereIn('record_id', VisitEntry::whereNotNull('lab_result')->whereIn('visit_id', clone $completed)->select('id')));
                    }
                }
            });
        $legacyProfile = $this->gateway->activeEmbeddingProfile(null);
        if ($vector && count($vector) === 1536 && AssistantSource::hasNativeVectors()) {
            $neighbours = (clone $sources)->whereNotNull('embedding')->where(fn ($query) => $query->where('embedding_profile', $profile)
                ->when($profile === $legacyProfile, fn ($legacy) => $legacy->orWhereNull('embedding_profile')))
                ->orderByRaw(AssistantSource::VECTOR_EXPRESSION.' <=> CAST(? AS vector(1536))', [json_encode($vector, JSON_THROW_ON_ERROR)])
                ->limit(60)->pluck('id');
            $sources->where(function ($candidates) use ($neighbours, $context): void {
                $candidates->whereIn('id', $neighbours);
                foreach ($context['observations'] as $term) {
                    $candidates->orWhereJsonContains('facts->observations', $term);
                }
            });
        }
        $columns = ['id', 'facts', 'confirmed_by'];
        if ($vector) {
            array_push($columns, 'embedding', 'embedding_profile');
        }
        foreach ($sources->select($columns)->lazyById(100) as $source) {
            $facts = $source->facts;
            if ($mode === 'compare' && empty($facts['actions'])) {
                continue;
            }
            $symptoms = count(array_intersect($context['observations'], $facts['observations'] ?? []));
            $semantic = $vector && ($source->embedding_profile ?? $legacyProfile) === $profile
                && $source->embedding && count($source->embedding) === count($vector) ? $this->cosine($vector, $source->embedding) : 0;
            if ($symptoms === 0 && $semantic < 0.5) {
                continue;
            }
            $score = $symptoms * 5 + $semantic * 4 + ($source->confirmed_by ? 1 : 0);
            foreach (['crop' => 4, 'growth' => 4, 'variety' => 2, 'substrate' => 2, 'structure' => 1, 'season' => 1, 'climate' => 1] as $field => $weight) {
                [$left, $right] = $this->conditionsForComparison($context, $facts, $field);
                $score += $weight * count(array_intersect($left, $right));
            }
            $ranked[$source->id] = $score;
            arsort($ranked);
            $ranked = array_slice($ranked, 0, 6, true);
        }

        $selected = AssistantSource::searchable()->with('greenhouse')->whereKey(array_keys($ranked))->get()->keyBy('id');
        $cards = [];
        $evidence = [];
        foreach (array_keys($ranked) as $id) {
            $source = $selected->get($id);
            if (! $source?->greenhouse) {
                continue;
            }
            $number = count($cards) + 1;
            $facts = [...$this->knowledge->externalFacts($source->facts), 'confirmed_experience' => $source->confirmed_by !== null];
            $evidence[$number] = $facts;
            $differences = [];
            foreach (['crop' => 'محصول', 'growth' => 'مرحله رشد', 'variety' => 'رقم', 'substrate' => 'بستر', 'structure' => 'سازه', 'season' => 'فصل', 'climate' => 'اقلیم'] as $field => $label) {
                [$left, $right] = $this->conditionsForComparison($context, $source->facts, $field);
                if ($left !== [] && $right !== [] && array_intersect($left, $right) === []) {
                    $differences[] = $label;
                }
            }
            $evidence[$number]['differences'] = $differences;
            $cards[] = ['number' => $number, 'kind' => $source->kind, 'facts' => $facts, 'differences' => $differences, 'reference' => $this->reference($user, $source)];
        }

        if ($cards === []) {
            return ['cards' => [], 'text' => 'شاهد کافی برای مقایسه پیدا نشد. آیا می‌توانید محصول، مرحله رشد یا علامت اصلی را دقیق‌تر بگویید؟'];
        }
        $key = $settings->api_key;
        $answer = $key ? $this->gateway->answer(self::MODES[$mode], $externalContext, $evidence, $key, $user->id, $this->gateway->connection('answer', $settings)) : null;
        $lines = [];
        $findings = [];
        foreach ($answer['findings'] ?? [] as $finding) {
            if (! empty($finding['text']) && ! empty($finding['sources'])
                && array_diff($finding['sources'], array_keys($evidence)) === []) {
                $findings[] = ['text' => $finding['text'], 'sources' => array_values(array_unique($finding['sources']))];
                $lines[] = $finding['text'].' ['.implode('، ', array_unique($finding['sources'])).']';
            }
        }
        if ($lines !== [] && filled($answer['confidence'] ?? null)) {
            $lines[] = 'میزان اتکا · '.$answer['confidence'];
        }
        if (filled($answer['question'] ?? null)) {
            $lines[] = $answer['question'];
        }
        $text = $lines === []
            ? 'شواهد مرتبط در کارت‌ها قابل بررسی‌اند. جمع‌بندی مستند مدل در حال حاضر در دسترس نیست.'
            : implode("\n\n", $lines);

        return ['cards' => $cards, 'text' => $text, 'findings' => $findings, 'confidence' => $answer['confidence'] ?? null, 'question' => $answer['question'] ?? null];
    }

    private function reference(User $user, AssistantSource $source): ?array
    {
        $greenhouse = $source->greenhouse;
        if ($source->kind === 'report' && $this->reports->canView($user, $greenhouse)) {
            $version = ReportVersion::where('report_id', $source->record_id)->whereNotNull('finalized_at')
                ->when(isset($source->facts['report_version']), fn ($query) => $query->where('number', $source->facts['report_version']))
                ->latest('number')->first();
            if ($version) {
                return $this->fileReference(
                    $greenhouse, route('reports.show', [$greenhouse, $source->record_id, 'version' => $version->number]),
                    JalaliDate::fromGregorian($version->report_date),
                );
            }
        }
        if (in_array($source->kind, ['visit', 'issue', 'lab'], true) && $this->visits->canView($user, $greenhouse)) {
            $visitId = match ($source->kind) {
                'visit' => $source->record_id,
                'issue' => VisitIssue::whereKey($source->record_id)->value('visit_id'),
                'lab' => VisitEntry::whereKey($source->record_id)->value('visit_id'),
            };
            $visit = $this->knowledge->completedVisits()->find($visitId);
            if ($visit) {
                $anchor = match ($source->kind) {
                    'issue' => '#issue-'.$source->record_id,
                    'lab' => '#entry-'.$source->record_id,
                    default => '',
                };

                return $this->fileReference(
                    $greenhouse, route('visits.show', [$greenhouse, $visit]).$anchor,
                    $visit->visited_at ? JalaliDate::fromGregorian($visit->visited_at) : null,
                );
            }
        }

        return null;
    }

    private function fileReference(Greenhouse $greenhouse, string $url, ?string $date): array
    {
        return [
            'name' => $greenhouse->name,
            'code' => $greenhouse->greenhouse_code,
            'date' => $date,
            'url' => $url,
            'file_url' => route('greenhouses.show', $greenhouse),
        ];
    }

    private function cosine(array $left, array $right): float
    {
        $dot = $leftNorm = $rightNorm = 0.0;
        foreach ($left as $index => $value) {
            $other = $right[$index] ?? 0;
            $dot += $value * $other;
            $leftNorm += $value * $value;
            $rightNorm += $other * $other;
        }

        return $leftNorm && $rightNorm ? $dot / sqrt($leftNorm * $rightNorm) : 0;
    }

    private function conditionsForComparison(array $left, array $right, string $field): array
    {
        if (! empty($left['catalog'][$field]) && ! empty($right['catalog'][$field])) {
            return [$left['catalog'][$field], $right['catalog'][$field]];
        }

        return [(array) ($left[$field] ?? []), (array) ($right[$field] ?? [])];
    }
}
