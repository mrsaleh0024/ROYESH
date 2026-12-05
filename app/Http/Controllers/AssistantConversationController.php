<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\AssistantDraftWriter;
use App\Services\AssistantIntakeGateway;
use App\Services\AssistantPageContext;
use App\Support\PersianText;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssistantConversationController extends Controller
{
    private const MAX_EDITS = 6;

    private const FIELDS = [
        'customer' => ['full_name', 'mobile', 'phone', 'email', 'address', 'notes'],
        'greenhouse' => ['name', 'province', 'city', 'address', 'contact_mobile', 'customer_code'],
        'event' => ['title', 'date', 'time', 'greenhouse_code'],
    ];

    public function index(Request $request, ?int $conversation = null): Response
    {
        $this->authorizeWorkspace($request);
        $thread = $conversation === null ? null : $this->conversation($request, $conversation);
        $greenhouse = $thread ? $this->linkedGreenhouse($request, $thread) : $request->attributes->get('assistantGreenhouse');
        if (! $thread && $request->filled('greenhouse_id')) {
            $data = $request->validate(['greenhouse_id' => ['integer']]);
            $greenhouse = Greenhouse::visibleTo($request->user())->findOrFail($data['greenhouse_id']);
        }
        $q = $request->query('q');
        $search = is_string($q) ? mb_substr(trim($q), 0, 150) : '';

        $pageScope = app(AssistantPageContext::class)->resolve($request, $this->pageContext($request)['context'] ?? null, $greenhouse);
        $tree = $thread ? $this->messageTree(DB::table('assistant_messages')->where('conversation_id', $conversation)) : [];
        $path = $this->branchPath($tree, $request->integer('branch') ?: $request->integer('turn_message'));
        $leaf = end($path) ?: null;
        $page = $thread ? $this->messageTurns($request, $conversation, $tree, $path) : null;
        $latestDraft = $leaf ? $this->latestDraft($conversation, $thread->greenhouse_id, $leaf) : null;

        $view = $request->hasHeader('X-Assistant-Fragment') ? 'assistant.conversation-workspace' : 'assistant.conversation';

        return response()->view($view, [
            'conversation' => $conversation,
            'pageContext' => $this->pageContext($request)['context'] ?? null,
            'pageScope' => $pageScope,
            'search' => $search,
            'greenhouse' => $greenhouse,
            'unavailableGreenhouse' => $thread?->greenhouse_id !== null && ! $greenhouse,
            'records' => $this->greenhouseMatches($request, $search),
            'messagePage' => $page,
            'activePath' => array_fill_keys($path, true),
            'branchLeaf' => $leaf,
            'maxEdits' => self::MAX_EDITS,
            'revisionCounts' => array_map('count', $tree['revisions'] ?? []),
            'revisionRoots' => $tree['roots'] ?? [],
            'latestDraft' => $latestDraft,
            'conversations' => DB::table('assistant_conversations')->where('user_id', $request->user()->id)
                ->whereExists(DB::table('assistant_messages')->select('id')->whereColumn('conversation_id', 'assistant_conversations.id'))
                ->select('assistant_conversations.*')
                ->selectSub(DB::table('assistant_messages')->select('content')
                    ->whereColumn('conversation_id', 'assistant_conversations.id')->where('role', 'user')->oldest('id')->limit(1), 'first_message')
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15, pageName: 'threads_page')->withQueryString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function messageTurns(Request $request, int $conversation, array $tree, array $path): LengthAwarePaginator
    {
        $query = DB::table('assistant_messages')->where('conversation_id', $conversation);
        $turns = array_reverse(array_map(
            fn (int $id): array => array_map(fn (int $sibling): array => $tree['messages'][$sibling], $tree['children'][$tree['parents'][$id]]),
            $path,
        ));
        $pageName = 'messages_page';
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage($pageName);
        $target = $request->integer('turn_message');
        if ($target > 0) {
            foreach ($turns as $offset => $turn) {
                if (in_array($target, array_merge(...array_values($turn)), true)) {
                    $page = intdiv($offset, $perPage) + 1;
                    break;
                }
            }
        }

        $visible = array_reverse(array_slice($turns, ($page - 1) * $perPage, $perPage));
        $ids = collect($visible)->flatten()->all();
        $messages = $query->whereIntegerInRaw('id', $ids)->get()->keyBy('id')
            ->each(function (object $message) use ($request): void {
                $message->content = $this->content($message);
                $message->links = $this->resultLinks($request, $message->content['results'] ?? []);
            });

        $groups = collect($visible)->map(function (array $turn) use ($messages): array {
            return array_values(array_map(
                fn (array $ids): array => array_values(array_filter(array_map(fn (int $id): ?object => $messages->get($id), $ids))),
                $turn,
            ));
        });

        return (new LengthAwarePaginator($groups, count($turns), $perPage, $page, [
            'path' => $request->url(), 'pageName' => $pageName,
        ]))->appends(['branch' => end($path)] + $request->except('turn_message'));
    }

    private function messageTree(Builder $query): array
    {
        $rows = $query->orderBy('id')->get([
            'id', 'role', 'request_id', 'content->revises as revises', 'content->parent_message_id as parent_message_id',
        ]);
        $tree = ['users' => [], 'parents' => [], 'children' => [], 'messages' => [], 'roots' => [], 'revisions' => [], 'latest' => 0];
        foreach ($rows as $row) {
            if ($row->role === 'user') {
                $original = $tree['users'][$row->revises] ?? null;
                $parent = $original === null
                    ? (int) ($row->parent_message_id ?? $tree['latest'])
                    : $tree['parents'][$original];
                $root = $tree['roots'][$original] ?? $row->id;
                $tree['users'][$row->request_id] = $row->id;
                $tree['parents'][$row->id] = $parent;
                $tree['children'][$parent][] = $row->id;
                $tree['roots'][$row->id] = $root;
                $tree['revisions'][$root][] = $row->id;
                $tree['latest'] = $row->id;
            }
            $user = $tree['users'][$row->request_id] ?? null;
            if ($user !== null) {
                $tree['messages'][$user][] = $row->id;
            }
        }

        return $tree;
    }

    private function branchPath(array $tree, int $target, bool $includeContinuation = true): array
    {
        if (! isset($tree['parents'][$target])) {
            foreach ($tree['messages'] ?? [] as $user => $messages) {
                if (in_array($target, $messages, true)) {
                    $target = $user;
                    break;
                }
            }
        }
        $leaf = isset($tree['parents'][$target]) ? $target : ($tree['latest'] ?? 0);
        while ($includeContinuation && isset($tree['children'][$leaf])) {
            $leaf = last($tree['children'][$leaf]);
        }

        $path = [];
        while ($leaf !== 0) {
            $path[] = $leaf;
            $leaf = $tree['parents'][$leaf];
        }

        return array_reverse($path);
    }

    public function panel(Request $request, ?int $greenhouse = null): Response
    {
        $this->authorizeWorkspace($request);
        $context = $greenhouse === null ? null : Greenhouse::visibleTo($request->user())->findOrFail($greenhouse);
        $conversation = $request->boolean('new') ? null : DB::table('assistant_conversations')->where('user_id', $request->user()->id)
            ->whereExists(DB::table('assistant_messages')->select('id')->whereColumn('conversation_id', 'assistant_conversations.id'))
            ->where('page_context', $this->pageContext($request)['context'] ?? null)
            ->where('greenhouse_id', $context?->id)->latest('updated_at')->latest('id')->value('id');
        $request->attributes->set('assistantGreenhouse', $context);

        return $this->index($request, $conversation);
    }

    public function searchGreenhouses(Request $request, ?int $conversation = null): JsonResponse
    {
        if ($conversation === null) {
            $this->authorizeWorkspace($request);
        } else {
            $this->conversation($request, $conversation);
        }
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150']]);

        return response()->json($this->greenhouseMatches($request, $data['q'] ?? ''))
            ->header('Cache-Control', 'private, no-store');
    }

    public function assignGreenhouse(Request $request, int $conversation): RedirectResponse
    {
        $thread = $this->conversation($request, $conversation);
        abort_if(preg_match('/\A(?:reports|visits):/', $thread->page_context ?? ''), 409);
        $data = $request->validate(['greenhouse_id' => ['present', 'nullable', 'integer']]);
        $greenhouse = isset($data['greenhouse_id'])
            ? Greenhouse::visibleTo($request->user())->findOrFail($data['greenhouse_id'])
            : null;
        DB::table('assistant_conversations')->where('id', $conversation)
            ->update(['greenhouse_id' => $greenhouse?->id, 'updated_at' => now()]);

        return to_route('assistant.conversations.show', ['conversation' => $conversation] + $this->pageContext($request));
    }

    private function greenhouseMatches(Request $request, string $query): array
    {
        $query = PersianText::normalize($query);
        if ($query === '') {
            return [];
        }

        return Greenhouse::visibleTo($request->user())->whereLike('search_text', '%'.$query.'%')->orderBy('name')->limit(8)
            ->get(['id', 'name', 'greenhouse_code'])
            ->map(fn (Greenhouse $greenhouse): array => ['id' => $greenhouse->id, 'name' => $greenhouse->name, 'code' => $greenhouse->greenhouse_code])->all();
    }

    private function linkedGreenhouse(Request $request, object $thread): ?Greenhouse
    {
        return $thread->greenhouse_id === null ? null : Greenhouse::visibleTo($request->user())->find($thread->greenhouse_id);
    }

    public function send(Request $request, int $conversation, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $thread = $this->conversation($request, $conversation);
        abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);
        [$message, $inserted] = $this->persistMessage($request, $thread, $this->validateMessage($request));

        return $this->finishSend($request, $conversation, $message, $inserted, $gateway);
    }

    private function validateMessage(Request $request): array
    {
        return $request->validate([
            'request_id' => ['required', 'uuid'],
            'parent_message_id' => ['nullable', 'integer', 'min:1'],
            'text' => ['nullable', 'required_without_all:image,audio', 'string', 'max:8000'],
            'image' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp'])->max('5mb')],
            'audio' => ['nullable', File::types(['mp3', 'mp4', 'm4a', 'wav', 'webm'])->max('20mb')],
        ]);
    }

    private function persistMessage(Request $request, object $thread, array $data): array
    {
        $conversation = $thread->id;
        $existing = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $data['request_id'])->where('role', 'user')->first();
        if ($existing) {
            return [$existing, false];
        }

        $content = ['text' => $data['text'] ?? '', 'greenhouse_id' => $thread->greenhouse_id];
        if (isset($data['parent_message_id'])) {
            $parent = $this->message($conversation, $data['parent_message_id']);
            abort_unless($parent->role === 'user', 422);
            $content['parent_message_id'] = $parent->id;
        }
        try {
            foreach (['image', 'audio'] as $kind) {
                if ($file = $request->file($kind)) {
                    $path = $file->store('assistant/'.$conversation, 'local');
                    abort_unless($path, 503, 'ذخیره فایل انجام نشد.');
                    $content[$kind] = ['path' => $path, 'mime' => $file->getMimeType()];
                }
            }
            $inserted = $this->append($conversation, $data['request_id'], 'user', $content);
        } finally {
            if (empty($inserted)) {
                foreach (['image', 'audio'] as $kind) {
                    if (isset($content[$kind])) {
                        Storage::disk('local')->delete($content[$kind]['path']);
                    }
                }
            }
        }
        $message = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $data['request_id'])->where('role', 'user')->firstOrFail();

        return [$message, $inserted];
    }

    private function finishSend(Request $request, int $conversation, object $message, bool $inserted, AssistantIntakeGateway $gateway): RedirectResponse
    {
        if (! $inserted) {
            return $this->backToConversation($conversation, $message->id);
        }
        $content = $this->content($message);
        if (isset($content['audio'])) {
            $this->transcribe($message, $content, $gateway);

            return $this->backToConversation($conversation, $message->id);
        }

        return $this->respond($request, $conversation, $message, $gateway);
    }

    public function review(Request $request, int $conversation, int $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $thread = $this->conversation($request, $conversation);
        $record = $this->message($conversation, $message);
        $content = $this->content($record);
        abort_unless($record->role === 'user' && isset($content['audio']) && empty($content['cancelled']), 404);
        abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);
        abort_unless(($content['greenhouse_id'] ?? null) === $thread->greenhouse_id, 409);
        $data = $request->validate(['transcript' => ['required', 'string', 'max:8000']]);
        DB::transaction(function () use ($conversation, $message, $data): void {
            $current = DB::table('assistant_messages')->where('conversation_id', $conversation)->lockForUpdate()->find($message);
            if (! $current) {
                return;
            }
            $content = $this->content($current);
            if (empty($content['cancelled']) && ! isset($content['reviewed_transcript'])) {
                $content['reviewed_transcript'] = $data['transcript'];
                $this->updateContent($message, $content);
            }
        }, 3);

        return $this->respond($request, $conversation, $this->message($conversation, $message), $gateway);
    }

    public function cancel(Request $request, int $conversation): RedirectResponse|Response
    {
        $this->conversation($request, $conversation);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'parent_message_id' => ['nullable', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($conversation, $data): void {
            DB::table('assistant_conversations')->where('id', $conversation)->lockForUpdate()->first();
            $turn = DB::table('assistant_messages')->where('conversation_id', $conversation)
                ->where('request_id', $data['request_id'])->get()->keyBy('role');
            if ($turn->has('assistant')) {
                return;
            }
            if ($message = $turn->get('user')) {
                $message = DB::table('assistant_messages')->lockForUpdate()->find($message->id);
                $this->updateContent($message->id, $this->content($message) + ['cancelled' => true]);
            } else {
                $content = ['cancelled' => true];
                if (isset($data['parent_message_id'])) {
                    $parent = $this->message($conversation, $data['parent_message_id']);
                    abort_unless($parent->role === 'user', 422);
                    $content['parent_message_id'] = $parent->id;
                }
                $this->append($conversation, $data['request_id'], 'user', $content);
            }
        }, 3);

        $cancelled = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $data['request_id'])->where('role', 'user')->value('id');

        return $request->expectsJson()
            ? response()->noContent(headers: ['X-Assistant-Turn' => (string) $cancelled])
            : $this->backToConversation($conversation, $cancelled);
    }

    public function edit(Request $request, int $conversation, int $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $thread = $this->conversation($request, $conversation);
        abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);
        $original = $this->message($conversation, $message);
        $content = $this->content($original);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'text' => ['nullable', 'string', 'max:8000'],
            'transcript' => ['nullable', 'string', 'max:8000'],
        ]);
        if ($original->role === 'assistant') {
            abort_unless(filled($data['text'] ?? null), 422);
            DB::transaction(function () use ($message, $data): void {
                $current = DB::table('assistant_messages')->lockForUpdate()->find($message);
                $content = $this->content($current);
                $currentText = $content['display_text'] ?? $content['text'] ?? '';
                if ($data['text'] === $currentText) {
                    return;
                }
                if (count($content['display_versions'] ?? []) >= self::MAX_EDITS) {
                    throw ValidationException::withMessages(['text' => 'هر پیام را حداکثر ۶ بار می‌توانید ویرایش کنید.']);
                }
                $content['display_versions'][] = $currentText;
                $content['display_text'] = $data['text'];
                $this->updateContent($message, $content);
            }, 3);

            return $this->backToConversation($conversation, $message);
        }

        $content['text'] = $data['text'] ?? '';
        $content['greenhouse_id'] = $thread->greenhouse_id;
        $content['revises'] = $original->request_id;
        unset($content['cancelled']);
        if (isset($content['audio'])) {
            if (filled($data['transcript'] ?? null)) {
                $content['reviewed_transcript'] = $data['transcript'];
            } else {
                unset($content['reviewed_transcript']);
            }
        }
        abort_unless(filled($content['text']) || isset($content['image']) || isset($content['audio']), 422);
        $inserted = $this->append($conversation, $data['request_id'], 'user', $content);
        $revision = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $data['request_id'])->where('role', 'user')->firstOrFail();
        if (! $inserted || (isset($content['audio']) && ! isset($content['reviewed_transcript']))) {
            return $this->backToConversation($conversation, $revision->id);
        }

        return $this->respond($request, $conversation, $revision, $gateway);
    }

    public function retry(Request $request, int $conversation, int $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $thread = $this->conversation($request, $conversation);
        $record = $this->message($conversation, $message);
        $content = $this->content($record);
        abort_unless($record->role === 'user' && empty($content['cancelled']), 404);
        abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);
        abort_unless(($content['greenhouse_id'] ?? null) === $thread->greenhouse_id, 409);
        if (isset($content['audio']) && ! isset($content['reviewed_transcript'])) {
            $this->transcribe($record, $content, $gateway);

            return $this->backToConversation($conversation, $message);
        }

        return $this->respond($request, $conversation, $record, $gateway);
    }

    private function transcribe(object $message, array $content, AssistantIntakeGateway $gateway): void
    {
        if (! empty($content['cancelled']) || filled($content['transcript'] ?? null)) {
            return;
        }
        $transcript = $gateway->transcribe($content['audio']);
        DB::transaction(function () use ($message, $transcript): void {
            $current = DB::table('assistant_messages')->lockForUpdate()->find($message->id);
            $content = $this->content($current);
            if (! empty($content['cancelled'])) {
                return;
            }
            $content['transcript'] ??= $transcript;
            $this->updateContent($message->id, $content);
        }, 3);
    }

    private function latestDraft(int $conversation, ?int $greenhouseId, int $leaf): ?int
    {
        $latest = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('role', 'user')->where('id', $leaf)->first();
        if (! $latest || ($this->content($latest)['greenhouse_id'] ?? null) !== $greenhouseId) {
            return null;
        }

        return DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('role', 'assistant')->where('request_id', $latest->request_id)->value('id');
    }

    public function confirm(Request $request, int $conversation, int $message, AssistantDraftWriter $writer): RedirectResponse
    {
        $this->conversation($request, $conversation);
        try {
            DB::transaction(function () use ($request, $conversation, $message, $writer): void {
                $thread = DB::table('assistant_conversations')->where('id', $conversation)->lockForUpdate()->first();
                abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);
                $record = $this->message($conversation, $message);
                $content = $this->content($record);
                abort_unless($record->role === 'assistant' && ! empty($content['draft']), 404);
                if (isset($content['results'])) {
                    return;
                }
                $tree = $this->messageTree(DB::table('assistant_messages')->where('conversation_id', $conversation));
                $path = $this->branchPath($tree, $message);
                abort_unless($this->latestDraft($conversation, $thread->greenhouse_id, end($path)) === $message, 409, 'این پیش‌نویس به آخرین پیام و گلخانهٔ گفتگو تعلق ندارد.');
                $data = $request->validate([
                    'selected' => ['required', 'array', 'list', 'min:1', 'max:3'],
                    'selected.*' => ['required', 'string', 'distinct', Rule::in(array_keys($content['draft']))],
                    'draft' => ['required', 'array'],
                    'draft.*' => ['array'],
                    'draft.*.*' => ['nullable', 'string', 'max:8000'],
                ]);
                $draft = array_intersect_key($this->draft($data['draft']), array_flip($data['selected']));
                abort_unless(count($draft) === count($data['selected']), 422);
                $content['results'] = $writer->write($request->user(), $draft);
                $content['confirmed_draft'] = $draft;
                $this->updateContent($message, $content);
                DB::table('assistant_conversations')->where('id', $conversation)->update(['updated_at' => now()]);
            }, 3);
        } catch (ValidationException $error) {
            return $this->backToConversation($conversation, $message)->withErrors($error->errors())->withInput()
                ->with('assistant_draft_error_message', $message);
        }

        return $this->backToConversation($conversation, $message);
    }

    private function resultLinks(Request $request, array $results): array
    {
        $links = [];
        $actor = $request->user();
        if (isset($results['customer']) && ($customer = Customer::visibleTo($actor)->find($results['customer']))) {
            $links[] = ['name' => $customer->full_name, 'url' => route('customers.show', $customer)];
        }
        if (isset($results['greenhouse']) && ($greenhouse = Greenhouse::visibleTo($actor)->find($results['greenhouse']))) {
            $links[] = ['name' => $greenhouse->name, 'url' => route('greenhouses.show', $greenhouse)];
        }
        if (isset($results['event']) && $actor->hasWorkspacePermission(WorkspacePermission::ViewVisits)
            && ($greenhouse = Greenhouse::visibleTo($actor)->find($results['event']['greenhouse_id']))
            && ($event = $greenhouse->schedules()->find($results['event']['id']))) {
            $links[] = ['name' => $event->title, 'url' => route('greenhouses.show', ['greenhouse' => $greenhouse, 'event' => $event->id]).'#greenhouse-history'];
        }

        return $links;
    }

    private function respond(Request $request, int $conversation, object $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $response = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $message->request_id)->where('role', 'assistant')->first();
        if ($response) {
            return $this->backToConversation($conversation, $response->id);
        }
        $content = $this->content($message);
        if (! empty($content['cancelled'])) {
            return $this->backToConversation($conversation, $message->id);
        }
        $thread = $this->conversation($request, $conversation);
        $greenhouse = $this->linkedGreenhouse($request, $thread);
        abort_if($thread->greenhouse_id !== null && ! $greenhouse, 403);
        abort_unless(($content['greenhouse_id'] ?? null) === $thread->greenhouse_id, 409);
        $historyQuery = DB::table('assistant_messages')->where('conversation_id', $conversation);
        $tree = $this->messageTree(clone $historyQuery);
        $historyIds = [];
        foreach ($this->branchPath($tree, $message->id, false) as $ancestor) {
            array_push($historyIds, ...$tree['messages'][$ancestor]);
        }
        $history = $historyQuery->whereIntegerInRaw('id', array_slice($historyIds, -24))->get()->keyBy('id');
        $history = collect(array_slice($historyIds, -24))->map(fn (int $id): ?object => $history->get($id))
            ->filter(function (?object $row) use ($thread): bool {
                if (! $row) {
                    return false;
                }
                $entry = $this->content($row);

                return empty($entry['cancelled']) && ($entry['greenhouse_id'] ?? null) === $thread->greenhouse_id;
            })->take(-12)->map(function ($row): array {
                $entry = $this->content($row);

                return ['role' => $row->role, 'text' => $entry['text'] ?? '', 'transcript' => $entry['reviewed_transcript'] ?? null,
                    'draft' => isset($entry['results']) ? null : ($entry['draft'] ?? null)];
            })->values()->all();
        $records = [];
        if ($greenhouse) {
            $greenhouse->load(['province:id,label_fa', 'city:id,label_fa']);
            $records[] = [
                'context' => 'current_greenhouse',
                'name' => $greenhouse->name,
                'code' => $greenhouse->greenhouse_code,
                'province' => $greenhouse->province?->label_fa,
                'city' => $greenhouse->city?->label_fa,
                'area_m2' => $greenhouse->area_m2,
            ];
        }
        preg_match_all('/(?:CU|GH)-[0-9]{6,}/i', ($content['text'] ?? '').' '.($content['reviewed_transcript'] ?? ''), $codes);
        foreach (array_slice(array_unique($codes[0]), 0, 8) as $code) {
            foreach ($this->records($request, $code) as $match) {
                $records[] = array_diff_key($match, ['url' => true]);
            }
        }
        if (! empty($this->content($this->message($conversation, $message->id))['cancelled'])) {
            return $this->backToConversation($conversation, $message->id);
        }
        $scope = app(AssistantPageContext::class)->resolve($request, $this->pageContext($request)['context'] ?? null, $greenhouse);
        $result = $gateway->extract($history, $content['image'] ?? null, $records, $scope['page'] ?? null, $scope['record'] ?? []);
        if ($result === null) {
            return $this->backToConversation($conversation, $message->id)
                ->with('assistant_error', 'پاسخ دریافت نشد. اتصال OpenAI را در تنظیمات بررسی کنید و دوباره تلاش کنید.')
                ->with('assistant_error_message', $message->id);
        }
        $draft = $this->draft($result['draft']);
        if ($greenhouse && isset($draft['event']) && ! isset($draft['greenhouse']) && $draft['event']['greenhouse_code'] === '') {
            $draft['event']['greenhouse_code'] = $greenhouse->greenhouse_code;
        }
        $this->append($conversation, $message->request_id, 'assistant', [
            'text' => mb_substr($result['text'], 0, 8000), 'draft' => $draft, 'greenhouse_id' => $thread->greenhouse_id,
        ]);
        $response = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $message->request_id)->where('role', 'assistant')->first();

        return $this->backToConversation($conversation, $response?->id ?? $message->id);
    }

    private function draft(array $input): array
    {
        $draft = [];
        foreach (self::FIELDS as $type => $fields) {
            if (! is_array($input[$type] ?? null)) {
                continue;
            }
            foreach ($fields as $field) {
                $value = $input[$type][$field] ?? null;
                $draft[$type][$field] = is_string($value) ? mb_substr(trim($value), 0, 8000) : '';
            }
        }

        return $draft;
    }

    private function records(Request $request, string $search): array
    {
        $normalized = PersianText::normalize($search);
        if ($normalized === '') {
            return [];
        }
        $actor = $request->user();
        $greenhouses = Greenhouse::visibleTo($actor)->whereLike('search_text', '%'.$normalized.'%')->orderBy('id')->limit(6)->get();
        $customers = Customer::visibleTo($actor)->whereLike('search_text', '%'.$normalized.'%')->orderBy('id')->limit(6)->get();

        return $greenhouses->map(fn ($record) => ['name' => $record->name, 'code' => $record->greenhouse_code, 'url' => route('greenhouses.show', $record)])->toBase()
            ->concat($customers->map(fn ($record) => ['name' => $record->full_name, 'code' => $record->customer_code, 'url' => route('customers.show', $record)]))->all();
    }

    private function append(int $conversation, string $requestId, string $role, array $content): bool
    {
        return DB::transaction(function () use ($conversation, $requestId, $role, $content): bool {
            $thread = DB::table('assistant_conversations')->where('id', $conversation)->lockForUpdate()->first();
            if (! $thread) {
                return false;
            }
            if (isset($content['revises'])) {
                $tree = $this->messageTree(DB::table('assistant_messages')->where('conversation_id', $conversation));
                if (isset($tree['users'][$requestId])) {
                    return false;
                }
                $original = $tree['users'][$content['revises']];
                if (count($tree['revisions'][$tree['roots'][$original]]) > self::MAX_EDITS) {
                    throw ValidationException::withMessages(['text' => 'هر پیام را حداکثر ۶ بار می‌توانید ویرایش کنید.']);
                }
            }
            if ($role === 'assistant') {
                $source = DB::table('assistant_messages')->where('conversation_id', $conversation)
                    ->where('request_id', $requestId)->where('role', 'user')->firstOrFail();
                if (! empty($this->content($source)['cancelled']) || ($content['greenhouse_id'] ?? null) !== $thread->greenhouse_id) {
                    return false;
                }
            }
            DB::table('assistant_conversations')->where('id', $conversation)->update(['updated_at' => now()]);

            return DB::table('assistant_messages')->insertOrIgnore([
                'conversation_id' => $conversation, 'request_id' => $requestId, 'role' => $role,
                'content' => json_encode($content, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]) === 1;
        }, 3);
    }

    private function updateContent(int $message, array $content): void
    {
        DB::table('assistant_messages')->where('id', $message)->update([
            'content' => json_encode($content, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    private function content(object $message): array
    {
        return json_decode($message->content, true, flags: JSON_THROW_ON_ERROR);
    }

    private function backToConversation(int $conversation, int $message): RedirectResponse
    {
        return redirect()->to(route('assistant.conversations.show', ['conversation' => $conversation, 'turn_message' => $message] + $this->pageContext(request())).'#message-'.$message);
    }

    private function pageContext(Request $request): array
    {
        $context = $request->attributes->get('assistantPageContext')
            ?? app(AssistantPageContext::class)->normalize($request->input('context'));

        return $context ? ['context' => $context] : [];
    }

    public function store(Request $request, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $this->authorizeWorkspace($request);
        $data = $this->validateMessage($request);
        $context = $request->validate(['greenhouse_id' => ['nullable', 'integer']]);
        $greenhouse = isset($context['greenhouse_id'])
            ? Greenhouse::visibleTo($request->user())->findOrFail($context['greenhouse_id'])
            : null;

        $pageContext = $this->pageContext($request)['context'] ?? null;
        app(AssistantPageContext::class)->resolve($request, $pageContext, $greenhouse);

        [$message, $inserted] = DB::transaction(function () use ($request, $data, $greenhouse, $pageContext): array {
            $identity = ['user_id' => $request->user()->id, 'initial_request_id' => $data['request_id']];
            DB::table('assistant_conversations')->insertOrIgnore($identity + [
                'greenhouse_id' => $greenhouse?->id, 'page_context' => $pageContext, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $thread = DB::table('assistant_conversations')->where($identity)->lockForUpdate()->firstOrFail();
            abort_if($thread->greenhouse_id !== null && ! $this->linkedGreenhouse($request, $thread), 403);

            return $this->persistMessage($request, $thread, $data);
        });

        return $this->finishSend($request, $message->conversation_id, $message, $inserted, $gateway);
    }

    public function rename(Request $request, int $conversation): RedirectResponse|JsonResponse
    {
        $this->conversation($request, $conversation);
        $data = $request->validate(['title' => ['required', 'string', 'max:100']]);
        DB::table('assistant_conversations')->where('id', $conversation)->update(['title' => $data['title']]);

        if ($request->expectsJson()) {
            return response()->json(['title' => $data['title']]);
        }

        return back()->with('assistant_history_notice', 'نام گفتگو تغییر کرد.');
    }

    public function destroy(Request $request, int $conversation): RedirectResponse|JsonResponse
    {
        $this->conversation($request, $conversation);
        DB::table('assistant_conversations')->where('id', $conversation)->delete();
        Storage::disk('local')->deleteDirectory('assistant/'.$conversation);

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return to_route('assistant.general')->with('assistant_history_notice', 'گفتگو حذف شد.');
    }

    public function media(Request $request, int $conversation, int $message, string $kind): BinaryFileResponse
    {
        $this->conversation($request, $conversation);
        abort_unless(in_array($kind, ['image', 'audio'], true), 404);
        $content = json_decode($this->message($conversation, $message)->content, true, flags: JSON_THROW_ON_ERROR);
        $file = $content[$kind] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return new BinaryFileResponse(Storage::disk('local')->path($file['path']), headers: [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], public: false);
    }

    private function authorizeWorkspace(Request $request): void
    {
        abort_unless($request->user()->canUseWorkspace(), 403);
    }

    private function conversation(Request $request, int $conversation): object
    {
        $this->authorizeWorkspace($request);
        $record = DB::table('assistant_conversations')->where('user_id', $request->user()->id)->find($conversation);
        abort_unless($record, 404);
        $request->attributes->set('assistantPageContext', $record->page_context);

        return $record;
    }

    private function message(int $conversation, int $message): object
    {
        $record = DB::table('assistant_messages')->where('conversation_id', $conversation)->find($message);
        abort_unless($record, 404);

        return $record;
    }
}
