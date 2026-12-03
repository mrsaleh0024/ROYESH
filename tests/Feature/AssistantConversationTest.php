<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\AssistantSetting;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Greenhouse;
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

    private function start(User $actor): int
    {
        $this->actingAs($actor)->post(route('assistant.conversations.store'))->assertRedirect();

        return DB::table('assistant_conversations')->sole()->id;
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
