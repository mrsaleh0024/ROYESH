<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\AssistantSetting;
use App\Models\AssistantSource;
use App\Models\Greenhouse;
use App\Services\AssistantGateway;
use App\Services\AssistantKnowledge;
use App\Services\GreenhouseAssistant;
use App\Services\VisitWorkspace;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function show(Request $request, Greenhouse $greenhouse, GreenhouseAssistant $assistant): View|RedirectResponse
    {
        Gate::authorize('view', $greenhouse);
        $mode = $request->query('mode');
        if ($mode !== 'history') {
            return redirect()->route('greenhouses.show', [$greenhouse, 'assistant' => 'file']);
        }

        return view('assistant.show', [
            'greenhouse' => $greenhouse, 'mode' => $mode, 'result' => null,
            'history' => $mode === 'history' ? $assistant->history($request->user(), $greenhouse) : null,
        ]);
    }

    public function ask(Request $request, Greenhouse $greenhouse, GreenhouseAssistant $assistant): View
    {
        Gate::authorize('view', $greenhouse);
        $data = $request->validate(['mode' => ['required', Rule::in(['similar', 'compare'])], 'question' => ['nullable', 'string', 'max:500']]);

        return view('assistant.show', [
            'greenhouse' => $greenhouse, 'mode' => $data['mode'], 'history' => null,
            'result' => $assistant->analyse($request->user(), $greenhouse, $data['mode'], $data['question'] ?? null),
        ]);
    }

    public function general(): RedirectResponse
    {
        return redirect()->route('dashboard', ['assistant' => 'open']);
    }

    public function chat(Request $request, GreenhouseAssistant $assistant, ?Greenhouse $greenhouse = null): JsonResponse
    {
        if ($greenhouse) {
            Gate::authorize('view', $greenhouse);
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'mode' => ['nullable', Rule::in(array_keys(GreenhouseAssistant::MODES))],
            'previous_mode' => ['nullable', Rule::in(array_keys(GreenhouseAssistant::MODES))],
            'previous_questions' => ['nullable', 'array', 'list', 'max:3'],
            'previous_questions.*' => ['required', 'string', 'max:500'],
        ]);
        $mode = $data['mode'] ?? $assistant->modeFor($data['question'], $data['previous_mode'] ?? 'similar');
        $result = $mode === 'history'
            ? ($greenhouse ? $assistant->chatHistory($request->user(), $greenhouse) : $assistant->globalOverview())
            : $assistant->analyse($request->user(), $greenhouse, $mode, $data['question'], $data['previous_questions'] ?? []);

        return response()->json(['mode' => $mode, ...$result])->header('Cache-Control', 'no-store');
    }

    public function settings(Request $request, AssistantGateway $gateway): View
    {
        $days = match ($request->query('days')) {
            'all' => 'all', '30' => 30, default => 7
        };
        $now = now()->setTimezone('Asia/Tehran');
        $start = $days === 'all' ? null : $now->copy()->startOfDay()->subDays($days - 1);
        $postgres = DB::getDriverName() === 'pgsql';
        $dayExpression = $postgres ? "cast(created_at + interval '3 hours 30 minutes' as date)" : "date(created_at, '+3 hours', '+30 minutes')";
        $usage = DB::table('assistant_usage')->when($start, fn ($query) => $query->where('created_at', '>=', $start->copy()->utc()))
            ->selectRaw($dayExpression.' as day, operation, successful, count(*) as requests, sum(input_tokens) as input, sum(output_tokens) as output')
            ->groupByRaw($dayExpression.', operation, successful')->orderBy('day')->get()->groupBy('day');
        $dates = $start
            ? collect(range(0, $days - 1))->map(fn (int $offset) => $start->copy()->addDays($offset)->toDateString())
            : $usage->keys()->add($now->toDateString())->unique()->sort()->values();
        $series = $dates->map(function (string $date) use ($usage): array {
            $rows = $usage->get($date, collect());

            return [
                'label' => JalaliDate::fromGregorian($date), 'requests' => (int) $rows->sum('requests'),
                'errors' => (int) $rows->where('successful', false)->sum('requests'),
                'answers' => (int) $rows->where('operation', 'answer')->where('successful', true)->sum('requests'),
                'embeddings' => (int) $rows->where('operation', 'embedding')->where('successful', true)->sum('requests'),
                'embedding' => (int) $rows->where('operation', 'embedding')->sum('input'),
                'input' => (int) $rows->where('operation', 'answer')->sum('input'),
                'output' => (int) $rows->where('operation', 'answer')->sum('output'),
            ];
        });
        $byExpert = DB::table('assistant_usage as usage')->leftJoin('users', 'users.id', '=', 'usage.user_id')
            ->when($start, fn ($query) => $query->where('usage.created_at', '>=', $start->copy()->utc()))
            ->selectRaw('users.name, count(*) as requests, sum(usage.input_tokens + usage.output_tokens) as tokens')
            ->groupBy('usage.user_id', 'users.name')->orderByDesc('tokens')->get();

        $byModel = DB::table('assistant_usage')
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start->copy()->utc()))
            ->selectRaw('operation, model, count(*) as requests, sum(input_tokens) as input, sum(output_tokens) as output')
            ->groupBy('operation', 'model')->orderBy('operation')->orderByDesc('requests')->get();

        $chartSeries = $series->chunk(max(1, (int) ceil($series->count() / 45)))->map(function ($bucket): array {
            $first = $bucket->first()['label'];
            $last = $bucket->last()['label'];
            $point = ['label' => $first === $last ? $first : $first.' تا '.$last];
            foreach (['requests', 'errors', 'answers', 'embeddings', 'embedding', 'input', 'output'] as $field) {
                $point[$field] = $bucket->sum($field);
            }

            return $point;
        });

        $setting = AssistantSetting::find(1) ?? new AssistantSetting;
        $embedding = $gateway->connection('embedding', $setting);
        $profile = $gateway->embeddingProfile($embedding);
        $rebuilding = $profile !== $gateway->activeEmbeddingProfile($setting);
        $sources = AssistantSource::searchable();
        $ready = $rebuilding ? (clone $sources)->where('pending_profile', $profile)->count() : (clone $sources)->whereNotNull('embedding')->count();

        return view('assistant.settings', [
            'connections' => ['answer' => $gateway->connection('answer', $setting), 'embedding' => $embedding],
            'lastSync' => $setting->last_sync_at, 'rebuilding' => $rebuilding,
            'embeddingErrors' => (clone $sources)->whereNotNull('embedding_error')
                ->toBase()->selectRaw('embedding_error, count(*) as total')->groupBy('embedding_error')->get(),
            'recovered' => (clone $sources)->where('embedding_recovered_at', '>=', now()->subDay())->count(),
            'lastByOperation' => collect(['embedding', 'answer'])->mapWithKeys(fn ($operation) => [
                $operation => DB::table('assistant_usage')->where('operation', $operation)->latest('id')->first(['error_code', 'duration_ms', 'successful']),
            ]),
            'chartSeries' => $chartSeries, 'embeddingConfigured' => filled($gateway->embeddingKey($setting)),
            'separateEmbeddingKey' => filled($setting->embedding_api_key),
            'days' => $days, 'series' => $series, 'byModel' => $byModel, 'byExpert' => $byExpert, 'configured' => filled($setting->api_key),
            'ready' => $ready, 'waiting' => $sources->count() - $ready,
        ]);
    }

    public function health(): JsonResponse
    {
        $latestRecovery = AssistantSource::searchable()->max('embedding_recovered_at');

        return response()->json(['latest_recovery' => $latestRecovery])
            ->header('Cache-Control', 'no-store');
    }

    public function saveSettings(Request $request, AssistantGateway $gateway): RedirectResponse
    {
        $keyRules = ['nullable', 'string', 'max:512', 'regex:/\A[!-~]+\z/D'];
        $urlRules = ['sometimes', 'required', 'string', 'max:200', function ($field, $value, $fail): void {
            if (! AssistantGateway::validBaseUrl($value)) {
                $fail('نشانی باید HTTPS عمومی و بدون نام کاربری، پارامتر یا مسیر نسبی باشد.');
            }
        }];
        $modelRules = ['sometimes', 'required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_.:\/-]*\z/D'];
        $data = $request->validate([
            'api_key' => $keyRules, 'embedding_api_key' => $keyRules,
            'use_shared_embedding_key' => ['sometimes', 'boolean', 'prohibits:embedding_api_key'],
            'answer_url' => $urlRules, 'embedding_url' => $urlRules,
            'answer_model' => $modelRules, 'embedding_model' => $modelRules,
            'answer_protocol' => ['sometimes', 'required', Rule::in(['responses', 'chat'])],
            'embedding_dimensions' => ['sometimes', 'required', 'integer', 'between:1,4096'],
        ]);

        DB::transaction(function () use ($data, $request, $gateway): void {
            DB::table('assistant_settings')->insertOrIgnore(['id' => 1]);
            $setting = AssistantSetting::query()->lockForUpdate()->findOrFail(1);
            $connections = $setting->connections ?? [];
            $keys = array_filter(array_intersect_key($data, array_flip(['api_key', 'embedding_api_key'])), 'filled');
            foreach (['answer' => 'api_key', 'embedding' => 'embedding_api_key'] as $role => $keyField) {
                $previous = $gateway->connection($role, $setting);
                $current = $previous;
                foreach ($previous as $field => $value) {
                    if (isset($data[$role.'_'.$field])) {
                        $current[$field] = match ($field) {
                            'url' => rtrim($data[$role.'_'.$field], '/'),
                            'dimensions' => (int) $data[$role.'_'.$field],
                            default => $data[$role.'_'.$field],
                        };
                    }
                }
                if (strcasecmp(parse_url($current['url'], PHP_URL_HOST), parse_url($previous['url'], PHP_URL_HOST)) !== 0
                    && ! isset($keys[$keyField])) {
                    $keys[$keyField] = null;
                }
                $connections[$role] = $current;
            }
            if ($request->boolean('use_shared_embedding_key')) {
                if ($connections['answer']['url'] !== $connections['embedding']['url']) {
                    throw ValidationException::withMessages(['embedding_api_key' => 'برای کلید مشترک، نشانی هر دو اتصال باید یکسان باشد.']);
                }
                $keys['embedding_api_key'] = null;
            }
            $setting->forceFill(['connections' => $connections, ...$keys])->save();

            if ($setting->wasChanged(['connections', 'api_key', 'embedding_api_key'])) {
                AssistantSource::searchable()->whereNotNull('embedding_error')->update(['retry_after' => null]);
            }
        });

        return back()->with('assistant_status', 'تنظیمات اتصال ذخیره شد.');
    }

    public function test(Request $request, AssistantGateway $gateway): RedirectResponse
    {
        $operation = $request->validate(['operation' => ['nullable', Rule::in(['embedding', 'answer'])]])['operation'] ?? 'embedding';
        $settings = AssistantSetting::find(1) ?? new AssistantSetting;
        $connection = $gateway->connection($operation, $settings);
        $key = $operation === 'answer' ? $settings->api_key : $gateway->embeddingKey($settings);
        $success = $key && ($operation === 'answer'
            ? $gateway->answer('آزمون اتصال', [], [], $key, $request->user()->id, $connection) !== null
            : $gateway->embedding(['آزمون اتصال'], $key, $request->user()->id, $connection) !== null);
        $model = $operation === 'answer' ? 'مدل پاسخ' : 'مدل امبدینگ';

        return back()->with('assistant_status', $success
            ? 'اتصال به '.$model.' برقرار است.'
            : 'اتصال به '.$model.' برقرار نشد. '.AssistantGateway::errorLabel($key ? $gateway->lastError : 'missing_key'));
    }

    public function sources(Request $request, AssistantKnowledge $knowledge): View
    {
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ManageAssistantSources), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['included', 'outside', 'excluded', 'inactive'])],
            'kind' => ['nullable', Rule::in(array_keys(AssistantSource::LABELS))],
        ]);
        $query = AssistantSource::query()->whereHas('greenhouse')->with('greenhouse:id,name,greenhouse_code')
            ->select(['id', 'kind', 'greenhouse_id', 'eligible', 'excluded', 'confirmed_by', 'facts', 'fingerprint', 'embedding_error', 'embedding_recovered_at']);
        match ($filters['status'] ?? null) {
            'included' => $query->where('eligible', true)->where('excluded', false),
            'outside' => $query->where(fn ($source) => $source->where('excluded', true)->orWhere('eligible', false)),
            'excluded' => $query->where('excluded', true),
            'inactive' => $query->where('excluded', false)->where('eligible', false),
            default => null,
        };
        $query->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind));
        if (filled($filters['q'] ?? null)) {
            $search = strtr(trim($filters['q']), array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $terms = $knowledge->terms($search);
            $query->where(function ($query) use ($search, $pattern, $request, $terms): void {
                $query->whereIn('greenhouse_id', Greenhouse::visibleTo($request->user())->select('id')
                    ->where(fn ($greenhouse) => $greenhouse->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(greenhouse_code) LIKE LOWER(?) ESCAPE '!'", [$pattern])));
                if ($terms !== []) {
                    $query->orWhere(function ($query) use ($request, $terms): void {
                        $query->where('kind', '!=', 'lab')
                            ->whereIn('greenhouse_id', Greenhouse::visibleTo($request->user())->select('id'))
                            ->where(function ($facts) use ($terms): void {
                                foreach ($terms as $term) {
                                    $facts->orWhereJsonContains('facts->observations', $term);
                                }
                            });
                    });
                }
                $id = filter_var($search, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id !== false) {
                    $query->orWhere('id', $id);
                }
            });
        }

        return view('assistant.sources', ['sources' => $query->latest('id')->paginate(25)->withQueryString(), 'filters' => $filters]);
    }

    public function changeSource(Request $request, AssistantSource $source): RedirectResponse
    {
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ManageAssistantSources), 403);
        $request->validate(['excluded' => ['required', 'boolean']]);
        $source->update(['excluded' => $request->boolean('excluded')]);

        return back()->with('assistant_status', $source->excluded ? 'منبع از بانک دانش خارج شد.' : 'منبع به بانک دانش برگشت.');
    }

    public function confirmSource(Request $request, AssistantSource $source): RedirectResponse
    {
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ManageAssistantSources), 403);
        abort_unless($source->kind === 'issue' && $source->eligible && ! $source->excluded && $source->greenhouse
            && app(VisitWorkspace::class)->canView($request->user(), $source->greenhouse), 403);
        abort_if(empty($source->facts['actions']), 422);
        $fingerprint = $request->validate(['fingerprint' => ['required', 'string', 'size:64']])['fingerprint'];
        abort_unless(AssistantSource::whereKey($source->id)->where('fingerprint', $fingerprint)->where('excluded', false)
            ->update(['confirmed_by' => $request->user()->id]), 409);

        return back()->with('assistant_status', 'مورد به‌عنوان تجربه تأیید شد.');
    }
}
