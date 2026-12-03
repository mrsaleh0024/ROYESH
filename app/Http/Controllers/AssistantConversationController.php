<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\AssistantDraftWriter;
use App\Services\AssistantIntakeGateway;
use App\Support\PersianText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssistantConversationController extends Controller
{
    private const FIELDS = [
        'customer' => ['full_name', 'mobile', 'phone', 'email', 'address', 'notes'],
        'greenhouse' => ['name', 'province', 'city', 'address', 'contact_mobile', 'customer_code'],
        'event' => ['title', 'date', 'time', 'greenhouse_code'],
    ];

    public function index(Request $request, ?int $conversation = null): Response
    {
        $this->authorizeWorkspace($request);
        if ($conversation !== null) {
            $this->conversation($request, $conversation);
        }
        $q = $request->query('q');
        $search = is_string($q) ? mb_substr(trim($q), 0, 150) : '';

        $page = $conversation === null ? null : DB::table('assistant_messages')
            ->where('conversation_id', $conversation)->latest('id')->paginate(30, pageName: 'messages_page')->withQueryString();
        $latestDraft = $conversation === null ? null : $this->latestDraft($conversation);

        return response()->view('assistant.conversation', [
            'conversation' => $conversation,
            'search' => $search,
            'records' => $this->records($request, $search),
            'messagePage' => $page,
            'latestDraft' => $latestDraft,
            'conversations' => DB::table('assistant_conversations')->where('user_id', $request->user()->id)
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15, pageName: 'threads_page')->withQueryString(),
            'messages' => ($page?->getCollection() ?? collect())->reverse()
                ->map(function ($message) use ($request) {
                    $message->content = $this->content($message);
                    $message->links = $this->resultLinks($request, $message->content['results'] ?? []);

                    return $message;
                }),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $conversation, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $this->conversation($request, $conversation);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'text' => ['nullable', 'required_without_all:image,audio', 'string', 'max:8000'],
            'image' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp'])->max('5mb')],
            'audio' => ['nullable', File::types(['mp3', 'mp4', 'm4a', 'wav', 'webm'])->max('20mb')],
        ]);
        $existing = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $data['request_id'])->where('role', 'user')->first();
        if ($existing) {
            return $this->backToConversation($conversation, $existing->id);
        }

        $content = ['text' => $data['text'] ?? ''];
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
        if (! $inserted) {
            return $this->backToConversation($conversation, $message->id);
        }
        if (isset($content['audio'])) {
            $this->transcribe($message, $content, $gateway);

            return $this->backToConversation($conversation, $message->id);
        }

        return $this->respond($request, $conversation, $message, $gateway);
    }

    public function review(Request $request, int $conversation, int $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $this->conversation($request, $conversation);
        $record = $this->message($conversation, $message);
        $content = $this->content($record);
        abort_unless($record->role === 'user' && isset($content['audio']), 404);
        $data = $request->validate(['transcript' => ['required', 'string', 'max:8000']]);
        DB::transaction(function () use ($conversation, $message, $data): void {
            $current = DB::table('assistant_messages')->where('conversation_id', $conversation)->lockForUpdate()->find($message);
            $content = $this->content($current);
            if (! isset($content['reviewed_transcript'])) {
                $content['reviewed_transcript'] = $data['transcript'];
                $this->updateContent($message, $content);
            }
        }, 3);

        return $this->respond($request, $conversation, $this->message($conversation, $message), $gateway);
    }

    public function retry(Request $request, int $conversation, int $message, AssistantIntakeGateway $gateway): RedirectResponse
    {
        $this->conversation($request, $conversation);
        $record = $this->message($conversation, $message);
        $content = $this->content($record);
        abort_unless($record->role === 'user', 404);
        if (isset($content['audio']) && ! isset($content['reviewed_transcript'])) {
            $this->transcribe($record, $content, $gateway);

            return $this->backToConversation($conversation, $message);
        }

        return $this->respond($request, $conversation, $record, $gateway);
    }

    private function transcribe(object $message, array $content, AssistantIntakeGateway $gateway): void
    {
        if (filled($content['transcript'] ?? null)) {
            return;
        }
        $transcript = $gateway->transcribe($content['audio']);
        DB::transaction(function () use ($message, $transcript): void {
            $current = DB::table('assistant_messages')->lockForUpdate()->find($message->id);
            $content = $this->content($current);
            $content['transcript'] ??= $transcript;
            $this->updateContent($message->id, $content);
        }, 3);
    }

    private function latestDraft(int $conversation): ?int
    {
        $requestId = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('role', 'user')->latest('id')->value('request_id');

        return $requestId === null ? null : DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('role', 'assistant')->where('request_id', $requestId)->value('id');
    }

    public function confirm(Request $request, int $conversation, int $message, AssistantDraftWriter $writer): RedirectResponse
    {
        $this->conversation($request, $conversation);
        try {
            DB::transaction(function () use ($request, $conversation, $message, $writer): void {
                DB::table('assistant_conversations')->where('id', $conversation)->lockForUpdate()->first();
                $record = $this->message($conversation, $message);
                $content = $this->content($record);
                abort_unless($record->role === 'assistant' && ! empty($content['draft']), 404);
                if (isset($content['results'])) {
                    return;
                }
                abort_unless($this->latestDraft($conversation) === $message, 409, 'این پیش‌نویس به آخرین پیام گفتگو تعلق ندارد.');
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
            return $this->backToConversation($conversation, $message)->withErrors($error->errors())->withInput();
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
        $history = DB::table('assistant_messages')->where('conversation_id', $conversation)->where('id', '<=', $message->id)
            ->latest('id')->limit(12)->get()->reverse()->map(function ($row): array {
                $entry = $this->content($row);

                return ['role' => $row->role, 'text' => $entry['text'] ?? '', 'transcript' => $entry['reviewed_transcript'] ?? null,
                    'draft' => isset($entry['results']) ? null : ($entry['draft'] ?? null)];
            })->values()->all();
        $records = [];
        preg_match_all('/(?:CU|GH)-[0-9]{6,}/i', ($content['text'] ?? '').' '.($content['reviewed_transcript'] ?? ''), $codes);
        foreach (array_slice(array_unique($codes[0]), 0, 8) as $code) {
            foreach ($this->records($request, $code) as $match) {
                $records[] = array_diff_key($match, ['url' => true]);
            }
        }
        $result = $gateway->extract($history, $content['image'] ?? null, $records);
        if ($result === null) {
            return $this->backToConversation($conversation, $message->id)
                ->with('assistant_error', 'پاسخ دریافت نشد. اتصال OpenAI را در تنظیمات بررسی کنید و دوباره تلاش کنید.');
        }
        $draft = $this->draft($result['draft']);
        $this->append($conversation, $message->request_id, 'assistant', [
            'text' => mb_substr($result['text'], 0, 8000), 'draft' => $draft,
        ]);
        $response = DB::table('assistant_messages')->where('conversation_id', $conversation)
            ->where('request_id', $message->request_id)->where('role', 'assistant')->firstOrFail();

        return $this->backToConversation($conversation, $response->id);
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
        return redirect()->to(route('assistant.conversations.show', $conversation).'#message-'.$message);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeWorkspace($request);
        $conversation = DB::table('assistant_conversations')->insertGetId([
            'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return to_route('assistant.conversations.show', $conversation);
    }

    public function media(Request $request, int $conversation, int $message, string $kind): StreamedResponse
    {
        $this->conversation($request, $conversation);
        abort_unless(in_array($kind, ['image', 'audio'], true), 404);
        $content = json_decode($this->message($conversation, $message)->content, true, flags: JSON_THROW_ON_ERROR);
        $file = $content[$kind] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->response($file['path'], null, [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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

        return $record;
    }

    private function message(int $conversation, int $message): object
    {
        $record = DB::table('assistant_messages')->where('conversation_id', $conversation)->find($message);
        abort_unless($record, 404);

        return $record;
    }
}
