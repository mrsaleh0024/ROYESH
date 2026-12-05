<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\AssistantSetting;
use App\Models\AssistantSource;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\User;
use App\Services\AssistantGateway;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_chart_counts_request_categories_and_keeps_empty_days(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $base = ['model' => 'demo', 'input_tokens' => 10, 'output_tokens' => 0, 'created_at' => now()];
        DB::table('assistant_usage')->insert([
            ['operation' => 'answer', 'successful' => true, 'output_tokens' => 3] + $base,
            ['operation' => 'embedding', 'successful' => true] + $base,
            ['operation' => 'answer', 'successful' => false, 'input_tokens' => 0] + $base,
            ['operation' => 'answer', 'successful' => true, 'created_at' => now()->subDays(8)] + $base,
        ]);

        $this->actingAs($senior)->get(route('admin.assistant'))->assertOk()
            ->assertViewHas('chartSeries', function ($points): bool {
                $today = $points->last();

                return $points->count() === 7 && $points->first()['requests'] === 0
                    && $today['requests'] === 3 && $today['answers'] === 1 && $today['embeddings'] === 1 && $today['errors'] === 1
                    && $today['embedding'] === 10 && $today['input'] === 10 && $today['output'] === 3;
            });
        $this->get(route('admin.assistant', ['days' => 30]))->assertOk()
            ->assertViewHas('chartSeries', fn ($points) => $points->sum('requests') === 4);
    }

    public function test_assistant_uses_anonymous_cross_file_evidence_and_preserves_exclusion(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $vector = array_fill(0, 1536, 0.01);
        Http::fake([
            'api.openai.com/v1/embeddings' => Http::response(['data' => [['embedding' => $vector]], 'usage' => ['prompt_tokens' => 12]]),
            'api.openai.com/v1/responses' => Http::response([
                'output' => [['content' => [['type' => 'output_text', 'text' => json_encode([
                    'findings' => [
                        ['text' => 'کاهش علائم ثبت شد.', 'sources' => [1]],
                        ['text' => 'ادعای بدون شاهد معتبر', 'sources' => [999]],
                    ],
                    'confidence' => 'محدود به یک مورد ثبت‌شده', 'question' => '',
                ], JSON_THROW_ON_ERROR)]]]],
                'usage' => ['input_tokens' => 48, 'output_tokens' => 17],
            ]),
        ]);

        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create(['workspace_permissions' => [WorkspacePermission::ViewVisits->value]]);
        $current = Greenhouse::create(['name' => 'پرونده فعلی']);
        $other = Greenhouse::create(['name' => 'گلخانه محرمانه سروش', 'contact_mobile' => '09123456789']);
        $expert->assignedGreenhouses()->attach($current);
        $visit = $other->visits()->create([
            'type' => 'initial', 'expert_id' => $senior->id, 'status' => 'completed',
            'visited_at' => now(), 'finalized_at' => now(),
        ]);
        $issue = $visit->issues()->forceCreate([
            'greenhouse_id' => $other->id, 'title' => 'زردی', 'description' => 'زردی خیار در گلخانه محرمانه سروش 09123456789',
            'status' => 'open',
        ]);
        $issue->actions()->create(['expert_id' => $senior->id, 'title' => 'تهویه', 'result' => 'کاهش علائم', 'status' => 'completed']);
        $visit->entries()->create(['kind' => 'sample', 'title' => 'نمونه', 'sample_code' => 'SECRET-LAB', 'lab_test' => 'ph', 'lab_result' => 'high']);
        $other->visits()->create(['type' => 'initial', 'expert_id' => $senior->id, 'status' => 'draft', 'summary' => 'پژمردگی']);

        $key = 'sk-project-synthetic-valid-key';
        $this->actingAs($expert)->put(route('admin.assistant.update'), ['api_key' => $key])->assertForbidden();
        $this->actingAs($senior)->put(route('admin.assistant.update'), ['api_key' => $key])->assertRedirect();
        $this->assertSame($key, AssistantSetting::sole()->api_key);
        $this->assertNotSame($key, AssistantSetting::sole()->getRawOriginal('api_key'));
        $this->get(route('admin.assistant'))->assertOk()->assertDontSee($key);
        $this->put(route('admin.assistant.update'), ['api_key' => 'secret includes spaces'])
            ->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input.api_key');
        $this->artisan('assistant:sync')->assertSuccessful();
        $this->assertDatabaseCount('assistant_sources', 3);

        $url = route('assistant.ask', $current);
        $this->actingAs($expert)->post($url, ['mode' => 'compare', 'question' => 'زردی خیار سروش '.$other->greenhouse_code])
            ->assertOk()->assertSee('کاهش علائم')->assertSee('مورد بی‌نام')->assertSee('میزان اتکا')
            ->assertDontSee('ادعای بدون شاهد معتبر')
            ->assertDontSee($other->name)->assertDontSee($other->greenhouse_code)->assertDontSee('SECRET-LAB');
        $this->get(route('assistant.show', $other))->assertForbidden();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/responses')
            && $request['store'] === false && str_contains($request['input'], 'تهویه')
            && ! str_contains($request['input'], $other->greenhouse_code)
            && ! str_contains($request['input'], 'بیشتر از محدوده'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->body(), '09123456789')
            || str_contains($request->body(), 'SECRET-LAB') || str_contains($request->body(), 'سروش'));

        $embeddingKey = 'sk-project-synthetic-embedding-key';
        $this->actingAs($senior)->put(route('admin.assistant.update'), ['embedding_api_key' => $embeddingKey])->assertRedirect();
        $settings = AssistantSetting::sole();
        $this->assertSame($key, $settings->api_key);
        $this->assertSame($embeddingKey, $settings->embedding_api_key);
        $this->assertNotSame($embeddingKey, $settings->getRawOriginal('embedding_api_key'));

        $this->get(route('assistant.general'))->assertOk()->assertSee('گفتگوی جدید')->assertDontSee('assistant-panel-dialog');
        $this->get(route('dashboard'))->assertOk()->assertSee('assistant-dialog')->assertSee('گفت‌وگوی جدید');
        $this->postJson(route('assistant.chat'), [
            'question' => 'چه نتیجه‌ای ثبت شد؟',
            'previous_questions' => ['زردی خیار سروش 09123456789'],
        ])->assertOk()->assertJsonPath('mode', 'compare')
            ->assertJsonPath('cards.0.reference.name', $other->name)
            ->assertJsonPath('cards.0.reference.url', route('visits.show', [$other, $visit]).'#issue-'.$issue->id);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/embeddings')
            && $request->hasHeader('Authorization', 'Bearer '.$embeddingKey) && str_contains($request['input'], 'زردی'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/responses')
            && $request->hasHeader('Authorization', 'Bearer '.$key));
        Http::assertNotSent(fn (Request $request) => str_contains($request->body(), '09123456789')
            || str_contains($request->body(), 'سروش'));
        $this->actingAs($expert)->postJson(route('assistant.chat'), ['question' => 'کدام گلخانه‌ها زردی خیار داشتند؟'])
            ->assertOk()->assertJsonPath('cards.0.reference', null);
        $this->postJson(route('assistant.chat', $other), ['question' => 'زردی خیار'])->assertForbidden();

        $source = AssistantSource::where('kind', 'issue')->sole();
        $this->actingAs($senior)->get(route('assistant.sources', ['status' => 'included', 'kind' => 'issue', 'q' => 'زردی']))
            ->assertOk()->assertSee($other->name)->assertSee('خارج کردن منبع');
        $this->actingAs($expert)->put(route('assistant.sources.update', $source), ['excluded' => 1])->assertForbidden();
        $this->actingAs($senior)->put(route('assistant.sources.update', $source), ['excluded' => 1])->assertRedirect();
        $issue->update(['description' => 'زردی خیار و لکه برگی']);
        $this->artisan('assistant:sync')->assertSuccessful();
        $this->assertTrue($source->fresh()->excluded);
        $this->actingAs($expert)->post($url, ['mode' => 'compare', 'question' => 'زردی خیار'])->assertOk()
            ->assertSee('شاهد کافی')->assertViewHas('result', fn (array $result) => $result['cards'] === []);
        $this->actingAs($senior)->get(route('assistant.sources', ['status' => 'outside', 'q' => $other->greenhouse_code]))
            ->assertOk()->assertSee($other->name)->assertSee('بازگرداندن منبع');
        $this->get(route('assistant.sources', ['status' => 'included', 'kind' => 'issue']))
            ->assertOk()->assertDontSee($other->name);
        DB::table('assistant_usage')->insert([
            'operation' => 'embedding', 'model' => 'text-embedding-3-small', 'input_tokens' => 123456,
            'output_tokens' => 0, 'successful' => true, 'created_at' => now()->subDays(91),
        ]);
        $this->get(route('admin.assistant', ['days' => 'all']))->assertOk()
            ->assertViewHas('series', fn ($series) => $series->sum('embedding') >= 123456)
            ->assertDontSee($embeddingKey);
        $this->put(route('admin.assistant.update'), ['use_shared_embedding_key' => 1])->assertRedirect();
        $this->assertNull(AssistantSetting::sole()->embedding_api_key);
        $this->actingAs($senior)->get(route('admin.assistant', ['days' => 30]))->assertOk()
            ->assertSee('توکن امبدینگ')->assertDontSee($key);
    }

    public function test_embedding_retries_next_minute_and_promotes_a_new_profile_after_recovery(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/v1/embeddings' => Http::sequence()
                ->push(['error' => ['code' => 'rate_limit_exceeded']], 429)
                ->push(['data' => [['embedding' => [0.1, 0.2, 0.3]]]], 200),
        ]);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه آزمون']);
        $this->actingAs($senior)->post(route('reports.store', $greenhouse), [
            'customer_name' => 'مشتری آزمایشی', 'report_date' => JalaliDate::fromGregorian(now('Asia/Tehran')),
            'findings' => 'زردی خیار', 'conclusion' => 'شوری',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $report = Report::sole();
        $this->artisan('assistant:sync')->assertSuccessful();
        $this->assertDatabaseCount('assistant_sources', 0);
        $this->post(route('reports.finalize', [$greenhouse, $report]), ['version' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        Http::assertNothingSent();

        $this->put(route('admin.assistant.update'), [
            'embedding_api_key' => 'other-provider-key', 'embedding_model' => 'test-embedding', 'embedding_dimensions' => 3,
        ])->assertRedirect();

        $this->artisan('assistant:sync')->assertSuccessful();
        $source = AssistantSource::sole();
        $this->assertNull($source->embedding);
        $this->assertSame('http_429:rate_limit_exceeded', $source->embedding_error);
        $this->get(route('admin.assistant'))->assertSee('HTTP 429');
        $this->artisan('assistant:sync')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travel(1)->minute();
        $this->artisan('assistant:sync')->assertSuccessful();
        $this->assertEquals([0.1, 0.2, 0.3], $source->fresh()->embedding);
        $this->assertNull($source->fresh()->embedding_error);
        $this->assertNotNull($source->fresh()->embedding_recovered_at);
        $this->getJson(route('admin.assistant.health'))->assertOk()->assertJsonStructure(['latest_recovery']);
        $this->assertSame($source->fresh()->embedding_profile, AssistantSetting::sole()->active_embedding_profile);
        $this->get(route('admin.assistant'))->assertSee('برطرف شد.');
    }

    public function test_custom_chat_protocol_uses_only_its_own_key_and_rejects_invalid_output(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.deepseek.com/chat/completions' => Http::response(['choices' => [['message' => ['content' => '{invalid']]]], 200),
        ]);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $this->actingAs($senior)->put(route('admin.assistant.update'), [
            'answer_url' => 'https://api.deepseek.com', 'answer_protocol' => 'chat',
            'answer_model' => 'example-model', 'api_key' => 'synthetic-answer-key',
        ])->assertRedirect();
        $this->assertNull(app(AssistantGateway::class)->embeddingKey());
        $this->post(route('admin.assistant.test'), ['operation' => 'answer'])->assertRedirect();
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer synthetic-answer-key')
            && $request['model'] === 'example-model' && $request['messages'][0]['role'] === 'system');
        $this->assertDatabaseHas('assistant_usage', ['successful' => false, 'error_code' => 'invalid_output']);
        $this->put(route('admin.assistant.update'), ['answer_url' => 'https://127.0.0.1/v1'])->assertSessionHasErrors('answer_url');
    }
}
