<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\AssistantSetting;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\User;
use App\Support\JalaliDate;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_draft_is_editable_atomic_and_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $province = CatalogItem::create(['type' => 'province', 'slug' => 'demo', 'label_fa' => 'استان تست', 'status' => 'approved']);
        CatalogItem::create(['type' => 'city', 'slug' => 'demo-city', 'label_fa' => 'شهر تست', 'status' => 'approved', 'parent_id' => $province->id]);
        $draft = [
            'customer' => ['full_name' => 'نام اولیه', 'mobile' => '۰۹۱۲۳۴۵۶۷۸۹'],
            'greenhouse' => ['name' => 'گلخانه پیشنهادی', 'province' => 'استان تست', 'city' => 'شهر تست'],
            'event' => ['title' => 'بررسی آبیاری', 'date' => JalaliDate::fromGregorian(now('Asia/Tehran')->addDays(2)), 'time' => '09:00'],
        ];
        $this->fakeDraft($draft);
        $conversation = $this->start($actor);
        $data = ['request_id' => (string) Str::uuid(), 'text' => 'ثبت مشتری و گلخانه و رویداد'];
        $send = route('assistant.conversations.send', $conversation);
        $this->post($send, $data)->assertRedirect();
        $this->post($send, $data)->assertRedirect();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('assistant_messages', 2);
        $this->assertDatabaseCount('customers', 0);
        $id = DB::table('assistant_messages')->where('role', 'assistant')->sole()->id;
        $this->get(route('assistant.conversations.show', $conversation))->assertOk()->assertSee('نام اولیه')->assertSee('تأیید و ثبت');
        $confirm = route('assistant.conversations.confirm', [$conversation, $id]);

        $broken = $draft;
        $broken['event']['date'] = 'امروز';
        $this->post($confirm, ['selected' => array_keys($draft), 'draft' => $broken])->assertSessionHasErrors();
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('greenhouses', 0);

        $draft['customer']['full_name'] = 'نام اصلاح‌شده';
        $this->post($confirm, ['selected' => array_keys($draft), 'draft' => $draft])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($confirm, ['selected' => array_keys($draft), 'draft' => $draft])->assertRedirect();
        $customer = Customer::sole();
        $greenhouse = Greenhouse::sole();
        $this->assertSame('نام اصلاح‌شده', $customer->full_name);
        $this->assertEquals($customer->id, $greenhouse->customer_id);
        $this->assertDatabaseCount('greenhouse_schedules', 1);
        $event = $greenhouse->schedules()->sole();
        $eventUrl = route('greenhouses.show', ['greenhouse' => $greenhouse, 'event' => $event->id]);
        $this->get(route('assistant.conversations.show', $conversation))->assertOk()
            ->assertSee(route('customers.show', $customer))->assertSee($eventUrl.'#greenhouse-history');
        $this->get($eventUrl)->assertOk()->assertSee($event->title)->assertSee('نمایش همه برنامه‌ها');
    }

    public function test_media_is_private_and_voice_requires_review_before_extraction(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $stranger = User::factory()->role(Role::SuperAdmin)->create();
        Storage::fake('local');
        $this->fakeDraft([]);
        $conversation = $this->start($actor);
        $wave = 'RIFF'.pack('V', 38).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 2)."\x00\x00";
        $this->post(route('assistant.conversations.send', $conversation), [
            'request_id' => (string) Str::uuid(),
            'audio' => UploadedFile::fake()->createWithContent('voice.wav', $wave),
            'image' => UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1sAAAAASUVORK5CYII=')),
        ])->assertSessionHasNoErrors()->assertRedirect();
        Http::assertSentCount(1);
        $message = DB::table('assistant_messages')->sole();
        $media = route('assistant.conversations.media', [$conversation, $message->id, 'audio']);
        $review = route('assistant.conversations.review', [$conversation, $message->id]);
        $this->get($media)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($media, ['Range' => 'bytes=0-3'])->assertStatus(206);
        $this->get(route('assistant.conversations.show', $conversation))->assertSee('متن استخراج‌شده');
        $this->actingAs($stranger)->get($media)->assertNotFound();
        $this->get(route('assistant.conversations.show', $conversation))->assertNotFound();
        $this->post($review, ['transcript' => 'متن غیرمجاز'])->assertNotFound();

        $this->actingAs($actor)->post($review, ['transcript' => 'متن اصلاح‌شده'])->assertRedirect();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/responses')
            && str_contains($request['input'][0]['content'][0]['text'], 'متن اصلاح‌شده')
            && $request['input'][0]['content'][1]['type'] === 'input_image');
        $this->get(route('assistant.conversations.show', $conversation))->assertSee('متن اصلاح‌شده');
    }

    public function test_search_and_event_registration_cannot_access_unassigned_greenhouses(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewVisits->value, WorkspacePermission::RecordVisits->value],
        ]);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه خصوصی']);
        $draft = ['event' => ['title' => 'آبیاری', 'greenhouse_code' => $greenhouse->greenhouse_code, 'date' => '1406/01/15', 'time' => '09:00']];
        $this->fakeDraft($draft);
        $conversation = $this->start($actor);
        $this->get(route('assistant.conversations.show', ['conversation' => $conversation, 'q' => 'خصوصی']))
            ->assertOk()->assertDontSee($greenhouse->name);
        $this->getJson(route('assistant.conversations.greenhouses', ['conversation' => $conversation, 'q' => 'خصوصی']))->assertExactJson([]);
        $this->post(route('assistant.conversations.greenhouse', $conversation), ['greenhouse_id' => $greenhouse->id])->assertNotFound();
        $this->get(route('assistant.panel', $greenhouse))->assertNotFound();
        $this->post(route('assistant.conversations.send', $conversation), [
            'request_id' => (string) Str::uuid(), 'text' => $greenhouse->greenhouse_code,
        ])->assertRedirect();
        Http::assertSent(fn ($request) => ! str_contains($request['input'][0]['content'][0]['text'], 'گلخانه خصوصی'));
        $id = DB::table('assistant_messages')->where('role', 'assistant')->sole()->id;
        $this->post(route('assistant.conversations.confirm', [$conversation, $id]), ['selected' => ['event'], 'draft' => $draft])
            ->assertSessionHasErrors('greenhouse_code');
        $this->assertDatabaseCount('greenhouse_schedules', 0);
    }

    public function test_unconfigured_turn_can_resume_and_an_older_draft_cannot_be_confirmed(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $conversation = $this->start($actor);
        $send = route('assistant.conversations.send', $conversation);
        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'مشتری جدید'])
            ->assertRedirect()->assertSessionHas('assistant_error');
        $message = DB::table('assistant_messages')->sole();
        $this->get(route('assistant.conversations.show', $conversation))->assertOk()->assertSee('مشتری جدید');

        $draft = ['customer' => ['full_name' => 'مشتری پیشنهادی', 'mobile' => '09123456789']];
        $this->fakeDraft($draft);
        $this->post(route('assistant.conversations.retry', [$conversation, $message->id]))->assertRedirect();
        $reply = DB::table('assistant_messages')->where('role', 'assistant')->sole();
        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'نام مشتری را اصلاح کن'])->assertRedirect();
        Http::assertSent(fn ($request) => str_contains($request['input'][0]['content'][0]['text'], 'نام مشتری را اصلاح کن')
            && str_contains($request['input'][0]['content'][0]['text'], 'مشتری پیشنهادی'));
        $this->post(route('assistant.conversations.confirm', [$conversation, $reply->id]), [
            'selected' => ['customer'], 'draft' => $draft,
        ])->assertConflict();
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_linked_greenhouse_supplies_event_context_and_switching_invalidates_the_draft(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه سپیدار']);
        $draft = ['event' => ['title' => 'آبیاری', 'date' => '1406/01/15', 'time' => '09:00']];
        $this->fakeDraft($draft);
        $conversation = $this->start($actor);
        $this->getJson(route('assistant.conversations.greenhouses', ['conversation' => $conversation, 'q' => 'سپیدار']))
            ->assertJsonPath('0.id', $greenhouse->id);
        $assign = route('assistant.conversations.greenhouse', $conversation);
        $this->post($assign, ['greenhouse_id' => $greenhouse->id])->assertRedirect();
        $this->post(route('assistant.conversations.send', $conversation), [
            'request_id' => (string) Str::uuid(), 'text' => 'رویداد آبیاری را ثبت کن',
        ])->assertRedirect();
        Http::assertSent(fn ($request) => str_contains($request['input'][0]['content'][0]['text'], $greenhouse->greenhouse_code));
        $reply = DB::table('assistant_messages')->where('role', 'assistant')->sole();
        $this->assertSame($greenhouse->greenhouse_code, json_decode($reply->content, true)['draft']['event']['greenhouse_code']);
        $this->get(route('assistant.conversations.show', $conversation))->assertSee($greenhouse->name);
        $this->get(route('assistant.panel', $greenhouse))->assertOk()
            ->assertSee('رویداد آبیاری را ثبت کن')->assertSee(route('assistant.conversations.show', $conversation));
        $this->post($assign, ['greenhouse_id' => null])->assertRedirect();
        $this->post(route('assistant.conversations.confirm', [$conversation, $reply->id]), [
            'selected' => ['event'], 'draft' => $draft,
        ])->assertConflict();
    }

    public function test_cancelled_request_is_not_processed_and_edit_creates_one_revision(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $this->fakeDraft([]);
        $conversation = $this->start($actor);
        $send = route('assistant.conversations.send', $conversation);
        $cancelled = ['request_id' => (string) Str::uuid(), 'text' => 'متن لغوشده'];
        $this->postJson(route('assistant.conversations.cancel', $conversation), $cancelled)->assertNoContent();
        $this->post($send, $cancelled)->assertRedirect();
        Http::assertNothingSent();

        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'متن اولیه'])->assertRedirect();
        $message = DB::table('assistant_messages')->where('role', 'user')->latest('id')->first();
        $edit = route('assistant.conversations.edit', [$conversation, $message->id]);
        $revision = ['request_id' => (string) Str::uuid(), 'text' => 'متن ویرایش‌شده'];
        $this->post($edit, $revision)->assertRedirect();
        $this->post($edit, $revision)->assertRedirect();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request['input'][0]['content'][0]['text'], 'متن ویرایش‌شده')
            && ! str_contains($request['input'][0]['content'][0]['text'], 'متن اولیه'));
        $this->get(route('assistant.conversations.show', $conversation))
            ->assertSee('ارسال لغو شد.')->assertSee('متن ویرایش‌شده')
            ->assertSee('2 / 2')->assertSee('نسخهٔ قبلی')
            ->assertViewHas('messagePage', fn ($page) => $page->total() === 2 && count($page->items()[1]) === 2);

        $this->post($edit, ['request_id' => (string) Str::uuid(), 'text' => 'نسخه سوم'])->assertRedirect();
        Http::assertSent(fn ($request) => str_contains($request['input'][0]['content'][0]['text'], 'نسخه سوم')
            && ! str_contains($request['input'][0]['content'][0]['text'], 'متن ویرایش‌شده'));
        $this->get(route('assistant.conversations.show', $conversation))->assertSee('3 / 3')
            ->assertViewHas('messagePage', fn ($page) => count($page->items()[1]) === 3);

        $reply = DB::table('assistant_messages')->where('role', 'assistant')->latest('id')->firstOrFail();
        $this->post(route('assistant.conversations.edit', [$conversation, $reply->id]), [
            'request_id' => (string) Str::uuid(), 'text' => 'پاسخ اصلاح‌شده',
        ])->assertRedirect();
        $this->get(route('assistant.conversations.show', $conversation))
            ->assertSee('پاسخ اصلاح‌شده')->assertSee('نسخه‌های پاسخ');
        $saved = DB::table('assistant_messages')->find($reply->id);
        $this->assertSame(['پیش‌نویس را بررسی کنید.'], json_decode($saved->content, true)['display_versions']);
        Http::assertSentCount(3);
    }

    public function test_revisions_keep_both_continuations_and_limit_edits_across_versions(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $this->fakeDraft([]);
        $conversation = $this->start($actor);
        $send = route('assistant.conversations.send', $conversation);
        $messages = DB::table('assistant_messages')->where('conversation_id', $conversation)->where('role', 'user');

        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'Original prompt'])->assertRedirect();
        $original = (clone $messages)->latest('id')->value('id');
        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'Original continuation', 'parent_message_id' => $original])->assertRedirect();

        $edit = route('assistant.conversations.edit', [$conversation, $original]);
        $this->post($edit, ['request_id' => (string) Str::uuid(), 'text' => 'Revised prompt'])->assertRedirect();
        $revision = (clone $messages)->latest('id')->value('id');
        $this->post($send, ['request_id' => (string) Str::uuid(), 'text' => 'Revised continuation', 'parent_message_id' => $revision])->assertRedirect();

        $this->get(route('assistant.conversations.show', ['conversation' => $conversation, 'branch' => $original]))
            ->assertOk()->assertSee('Original continuation')->assertDontSee('Revised continuation');
        $this->get(route('assistant.conversations.show', ['conversation' => $conversation, 'branch' => $revision]), ['X-Assistant-Fragment' => '1'])
            ->assertOk()->assertDontSee('<html', false)->assertSee('Revised continuation')->assertDontSee('Original continuation');
        Http::assertSent(fn ($request) => str_contains($request['input'][0]['content'][0]['text'], 'Revised continuation')
            && str_contains($request['input'][0]['content'][0]['text'], 'Revised prompt')
            && ! str_contains($request['input'][0]['content'][0]['text'], 'Original continuation'));

        $editRevision = route('assistant.conversations.edit', [$conversation, $revision]);
        for ($number = 2; $number <= 6; $number++) {
            $this->post($editRevision, ['request_id' => (string) Str::uuid(), 'text' => 'Revision '.$number])->assertRedirect();
        }
        $this->postJson($edit, ['request_id' => (string) Str::uuid(), 'text' => 'Seventh edit'])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->assertSame(9, $messages->count());
    }

    public function test_reports_popup_shares_history_and_adds_report_writing_context(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $this->fakeDraft([]);
        $this->actingAs($actor)->get(route('reports.overview'))->assertSee(route('assistant.panel', ['context' => 'reports']));
        $this->post(route('assistant.conversations.store'), [
            'request_id' => (string) Str::uuid(), 'text' => 'برای گزارش بازدید کمک می‌خواهم', 'context' => 'reports',
        ])->assertRedirectContains('context=reports');
        Http::assertSent(fn ($request) => json_decode($request['input'][0]['content'][0]['text'], true)['workspace_page'] === 'reports');
        $conversation = DB::table('assistant_conversations')->sole()->id;
        $this->get(route('assistant.panel', ['context' => 'reports']))->assertSee('برای گزارش بازدید کمک می‌خواهم');
        $this->get(route('assistant.conversations.show', $conversation))->assertSee('برای گزارش بازدید کمک می‌خواهم');
    }

    public function test_report_popup_uses_exact_version_and_rejects_unassigned_context(): void
    {
        $this->seed(RoleSeeder::class);
        $this->fakeDraft([]);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه']);
        $this->actingAs($actor)->post(route('reports.store', $greenhouse), [
            'customer_name' => 'مالک گلخانه', 'report_date' => JalaliDate::fromGregorian(now('Asia/Tehran')),
            'findings' => 'متن نسخه نخست',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $report = Report::sole();
        $report->versions()->create(['number' => 2, 'report_date' => today(), 'content' => ['findings' => 'متن نسخه دوم']]);
        $context = 'reports:'.$report->id.':1';
        $panel = route('assistant.panel', ['greenhouse' => $greenhouse, 'context' => $context]);
        $this->actingAs($actor)->get(route('reports.show', ['greenhouse' => $greenhouse, 'report' => $report, 'version' => 1]))
            ->assertOk()->assertSee($panel);
        $this->get($panel)->assertOk()->assertSee($report->number);
        $this->post(route('assistant.conversations.store'), [
            'greenhouse_id' => $greenhouse->id, 'context' => $context,
            'request_id' => (string) Str::uuid(), 'text' => 'در نوشتن گزارش کمک کن',
        ])->assertRedirect();
        Http::assertSent(fn ($request) => json_decode($request['input'][0]['content'][0]['text'], true)['workspace_record']['sections']['findings'] === 'متن نسخه نخست');
        $this->actingAs(User::factory()->role(Role::Expert)->create())->get($panel)->assertNotFound();
    }

    public function test_empty_drafts_are_not_saved_and_first_send_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $this->fakeDraft([]);
        $this->actingAs(User::factory()->role(Role::SuperAdmin)->create());

        $this->get(route('assistant.general'))->assertOk()->assertSee('assistant-text');
        $this->get(route('assistant.panel', ['new' => 1]))->assertOk();
        $data = ['request_id' => (string) Str::uuid()];
        $this->post(route('assistant.conversations.store'), $data)->assertSessionHasErrors('text');
        $this->assertDatabaseCount('assistant_conversations', 0);

        $data['text'] = 'اولین پیام';
        $first = $this->post(route('assistant.conversations.store'), $data)->assertRedirect();
        $retry = $this->post(route('assistant.conversations.store'), $data)->assertRedirect();
        $this->assertSame(
            parse_url($first->headers->get('Location'), PHP_URL_PATH),
            parse_url($retry->headers->get('Location'), PHP_URL_PATH),
        );
        $this->assertDatabaseCount('assistant_conversations', 1);
        $this->assertDatabaseCount('assistant_messages', 2);
        Http::assertSentCount(1);
    }

    public function test_only_owner_can_rename_and_delete_conversation_with_private_files(): void
    {
        $this->seed(RoleSeeder::class);
        $this->fakeDraft([]);
        Storage::fake('local');
        $owner = User::factory()->role(Role::SuperAdmin)->create();
        $visitor = User::factory()->role(Role::SuperAdmin)->create();
        $conversation = $this->start($owner);
        $this->post(route('assistant.conversations.send', $conversation), [
            'request_id' => (string) Str::uuid(), 'image' => UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1sAAAAASUVORK5CYII=')),
        ])->assertRedirect();
        $path = Storage::disk('local')->allFiles('assistant/'.$conversation)[0];

        $this->actingAs($visitor)->patch(route('assistant.conversations.rename', $conversation), ['title' => 'نام تازه'])->assertNotFound();
        $this->deleteJson(route('assistant.conversations.destroy', $conversation))->assertNotFound();
        Storage::disk('local')->assertExists($path);

        $this->actingAs($owner)->patch(route('assistant.conversations.rename', $conversation), ['title' => 'نام تازه'])->assertRedirect();
        $this->get(route('assistant.general'))->assertSee('نام تازه');
        $this->patchJson(route('assistant.conversations.rename', $conversation), ['title' => ''])->assertUnprocessable();
        $this->patchJson(route('assistant.conversations.rename', $conversation), ['title' => 'نام نهایی'])->assertOk()->assertJsonPath('title', 'نام نهایی');
        $this->assertDatabaseHas('assistant_conversations', ['id' => $conversation, 'title' => 'نام نهایی']);
        $this->deleteJson(route('assistant.conversations.destroy', $conversation))->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseCount('assistant_conversations', 0);
        $this->assertDatabaseCount('assistant_messages', 0);
        Storage::disk('local')->assertMissing($path);
    }

    private function start(User $actor): int
    {
        $this->actingAs($actor);

        return DB::table('assistant_conversations')->insertGetId([
            'user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fakeDraft(array $draft): void
    {
        AssistantSetting::create(['id' => 1, 'api_key' => 'sandbox-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/v1/audio/transcriptions' => Http::response(['text' => 'متن استخراج‌شده']),
            'https://api.openai.com/v1/responses' => Http::response([
                'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['text' => 'پیش‌نویس را بررسی کنید.', 'draft' => $draft])]]]],
            ]),
        ]);
    }
}
