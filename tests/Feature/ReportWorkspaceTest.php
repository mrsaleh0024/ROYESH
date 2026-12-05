<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\User;
use App\Services\AssistantGateway;
use App\Services\Sms\ReportSmsGateway;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_an_owner_from_a_report_creates_and_links_the_customer(): void
    {
        $this->withoutVite();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $historicalCustomer = Customer::create(['full_name' => 'مشتری زمان تهیه گزارش']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه بدون مالک']);
        $report = Report::create(['greenhouse_id' => $greenhouse->id, 'customer_id' => $historicalCustomer->id, 'author_id' => $senior->id]);
        $report->versions()->create([
            'number' => 1,
            'report_date' => now()->toDateString(),
            'content' => ['greenhouse_name' => $greenhouse->name, 'customer_name' => $historicalCustomer->full_name, 'expert_name' => $senior->name],
            'finalized_at' => now(),
        ]);
        $pair = [$greenhouse, $report];
        $form = route('reports.owners.create', $pair);
        $store = route('reports.owners.store', $pair);
        $show = route('reports.show', $pair);
        $fields = ['full_name' => 'مالک تازه', 'mobile' => '09120000001'];

        $this->actingAs($this->expert($greenhouse, WorkspacePermission::reports()))
            ->post($store, $fields)->assertForbidden();
        $this->assertDatabaseCount('customers', 1);

        $this->actingAs($senior);
        $this->get($show)->assertOk()->assertSee($form);
        $this->get($form)->assertOk()->assertSee($greenhouse->name)->assertSee($store);
        $this->from($form)->post($store, ['full_name' => $fields['full_name']])
            ->assertRedirect($form)->assertSessionHasErrors('mobile');
        $this->assertDatabaseCount('customers', 1);

        $this->post($store, $fields)->assertRedirect($show.'#report-delivery');
        $owner = Customer::where('mobile', $fields['mobile'])->sole();
        $this->assertSame($owner->id, $greenhouse->fresh()->customer_id);
        $this->get($show)->assertOk()->assertSee($owner->full_name)->assertDontSee($form);

        $other = Greenhouse::create(['name' => 'گلخانه دیگر']);
        $this->get(route('reports.owners.create', [$other, $report]))->assertNotFound()->assertSee('این صفحه در دسترس نیست');
    }

    public function test_overview_filters_visible_reports_by_greenhouse_owner_and_latest_report_date(): void
    {
        $this->withoutVite();
        $primary = Customer::create(['full_name' => 'مشتری گزارش', 'mobile' => '09120000001']);
        $owner = Customer::create(['full_name' => 'مالک دوم', 'mobile' => '09120000002']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه نارون', 'customer_id' => $primary->id]);
        $greenhouse->additionalOwners()->attach($owner);
        $other = Greenhouse::create(['name' => 'گلخانه سپیدار', 'customer_id' => $primary->id]);
        $actor = $this->expert($greenhouse, [...WorkspacePermission::reports(), WorkspacePermission::ViewContact]);
        $record = fn (Greenhouse $greenhouse) => Report::create(['greenhouse_id' => $greenhouse->id, 'customer_id' => $primary->id, 'author_id' => $actor->id]);
        $report = $record($greenhouse);
        $olderReport = $record($greenhouse);
        $restrictedReport = $record($other);
        foreach ([$report, $olderReport, $restrictedReport] as $item) {
            $item->versions()->create(['number' => 1, 'report_date' => '2026-12-01', 'content' => []]);
        }
        $olderReport->versions()->create(['number' => 2, 'report_date' => '2026-12-03', 'content' => []]);

        $this->actingAs($actor)->get(route('reports.overview', [
            'greenhouse' => $greenhouse->id, 'customer' => $owner->id, 'report_date' => JalaliDate::fromGregorian('2026-12-01'),
        ]))->assertOk()->assertSee($report->number)->assertDontSee($olderReport->number)->assertDontSee($restrictedReport->number);
        $this->get(route('reports.overview', ['q' => $olderReport->number]))->assertOk()->assertSee($olderReport->number)->assertDontSee($report->number);
        $this->get(route('reports.overview', ['q' => 'نارون']))->assertOk()->assertSee($report->number)->assertSee($olderReport->number);
        $this->get(route('reports.overview', ['greenhouse' => $other->id]))->assertOk()->assertDontSee($restrictedReport->number)->assertDontSee($other->name);
    }

    public function test_independently_published_version_requires_its_code_and_keeps_archived_content(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $greenhouse = Greenhouse::create(['name' => 'گلخانه گزارش', 'contact_mobile' => '09123456789', 'notes' => 'یادداشت محرمانه']);
        $actor = $this->expert($greenhouse, WorkspacePermission::reports());
        $this->actingAs($actor);
        $fields = [
            'customer_name' => 'مشتری گزارش',
            'report_date' => JalaliDate::fromGregorian(now('Asia/Tehran')),
            'findings' => 'یافته نسخه اول',
            'conclusion' => 'جمع‌بندی',
            'recommendation' => 'اصلاح آبیاری',
        ];
        $create = route('reports.create', $greenhouse);
        $this->get($create)->assertOk()->assertSee('نام مشتری');
        $this->from($create)->post(route('reports.store', $greenhouse), ['customer_name' => 'مشتری گزارش'])
            ->assertRedirect($create)
            ->assertSessionHasErrors(['report_date' => 'تاریخ گزارش را انتخاب کنید.']);
        $feedback = view('reports.feedback', ['errors' => session('errors')])->render();
        $this->assertStringContainsString('data-field-error="report_date"', $feedback);
        $this->post(route('reports.store', $greenhouse), $fields + [
            'attachments' => [UploadedFile::fake()->create('report.pdf', 5, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $report = Report::sole();
        $first = $report->versions()->sole();
        $this->assertNull($first->visit_id);
        $this->assertSame($actor->id, $report->author_id);
        $this->assertSame($report->customer_id, $greenhouse->fresh()->customer_id);
        $pair = [$greenhouse, $report];
        $this->get(route('reports.show', $pair))->assertOk()->assertSee('یافته نسخه اول')->assertDontSee('یادداشت محرمانه');
        $this->post(route('reports.finalize', $pair), ['version' => 1])->assertSessionHasErrors('follow_up');
        $this->put(route('reports.update', $pair), $fields + ['follow_up' => 'هفته بعد', 'keep_assets' => array_keys($first->content['assets'])])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('reports.finalize', $pair), ['version' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('report_links', 0);
        $this->post(route('reports.issue', $pair), ['version' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $link = ReportLink::sole();
        $this->assertMatchesRegularExpression('/^[0-9]{8}$/', $link->code);
        $this->assertNotSame($link->code, $link->getRawOriginal('code'));
        $url = route('public-reports.show', $link->token);
        $asset = route('public-reports.asset', [$link->token, array_key_first($first->content['assets'])]);
        $this->get(route('reports.show', $pair))->assertOk()->assertSee($link->publicUrl())->assertSee('مشاهده گزارش بدون کلید');
        $this->get($url)->assertOk()->assertSee('یافته نسخه اول')->assertDontSee('کلید ۸ رقمی')->assertSessionMissing('report-access.'.$link->id);
        $this->get($asset)->assertOk();
        $unassigned = $this->expert(Greenhouse::create(['name' => 'گلخانه دیگر']), WorkspacePermission::reports());
        $this->actingAs($unassigned)->get($url)->assertOk()->assertDontSee('یافته نسخه اول');
        $this->get($asset)->assertNotFound();
        $this->actingAs($actor);
        Log::spy();
        $this->post(route('reports.sms', [...$pair, $link->id]))->assertSessionHas('status', 'پیامک آزمایشی در لاگ ثبت شد.');
        $this->assertDatabaseHas('greenhouse_schedules', ['kind' => 'sms', 'status' => 'simulated', 'message' => null]);
        Log::shouldHaveReceived('info')->once()->with('[SMS:log] Report', ['mobile' => '0912***6789']);

        auth()->logout();
        $this->get($url)->assertOk()->assertDontSee('یافته نسخه اول');
        $this->get($asset)->assertNotFound();
        $invalidCode = $link->code === '00000000' ? '11111111' : '00000000';
        $this->post($url, ['code' => $invalidCode])->assertSessionHasErrors('code');
        $this->assertNull(session('report-access.'.$link->id));
        $this->travel(10)->years();
        $persianCode = strtr($link->code, array_combine(range(0, 9), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY)));
        $this->post($url, ['code' => $persianCode])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('یافته نسخه اول')->assertSee('چاپ گزارش')->assertDontSee('یادداشت محرمانه');
        $this->get($asset)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($actor)->post(route('reports.revise', $pair))->assertRedirect(route('reports.edit', $pair));
        $this->put(route('reports.update', $pair), array_replace($fields, ['findings' => 'یافته اصلاح‌شده', 'follow_up' => 'هفته بعد']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('reports.finalize', $pair), ['version' => 2])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('یافته نسخه اول')->assertDontSee('یافته اصلاح‌شده');
        $this->post(route('reports.issue', $pair), ['version' => 2])->assertSessionHasNoErrors();
        $newLink = ReportLink::latest('id')->firstOrFail();
        $this->assertNotSame($link->code, $newLink->code);
        $this->get($url)->assertNotFound();
        $this->get($asset)->assertNotFound();
        $this->get(route('public-reports.show', $newLink->token))->assertOk()->assertSee('یافته اصلاح‌شده');
        $this->get(route('reports.show', [...$pair, 'version' => 1]))->assertOk()->assertSee('یافته نسخه اول');
        $greenhouse->delete();
        $this->get(route('reports.show', $pair))->assertOk()->assertSee('لغو لینک')->assertDontSee('ارسال پیامک گزارش');
        $this->delete(route('reports.revoke', [...$pair, $newLink->id]))->assertRedirect();
        $this->get(route('public-reports.show', $newLink->token))->assertNotFound();
        $this->assertDatabaseHas('activities', ['event' => 'report_link_opened', 'actor_id' => null, 'greenhouse_id' => $greenhouse->id]);
    }

    public function test_visit_findings_include_each_observation_once(): void
    {
        $this->withoutVite();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه']);
        $actor = $this->expert($greenhouse, [WorkspacePermission::WriteReports, WorkspacePermission::ViewVisits]);
        $visit = $greenhouse->visits()->create([
            'type' => 'initial', 'status' => 'completed', 'expert_id' => $actor->id,
            'summary' => "بازدید امروز\nافت رطوبت",
        ]);
        $visit->entries()->createMany([
            ['kind' => 'observation', 'title' => 'افت رطوبت'],
            ['kind' => 'observation', 'title' => 'برگ‌های زرد', 'description' => 'برگ‌های زرد'],
            ['kind' => 'observation', 'title' => 'برگ‌های زرد'],
            ['kind' => 'observation', 'title' => 'بستر مرطوب', 'description' => 'در بخش دوم'],
        ]);

        $this->actingAs($actor)->getJson(route('reports.visit-source', [$greenhouse, $visit]))
            ->assertOk()
            ->assertJsonPath('findings', "بازدید امروز\nافت رطوبت\n\nبرگ‌های زرد\nبستر مرطوب — در بخش دوم");
    }

    public function test_report_permissions_and_visit_references_are_limited_to_the_assigned_greenhouse(): void
    {
        $this->withoutVite();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه اول']);
        $other = Greenhouse::create(['name' => 'گلخانه دوم']);
        $actor = $this->expert($greenhouse, [WorkspacePermission::WriteReports, WorkspacePermission::ViewVisits]);
        $foreignVisit = $other->visits()->create(['type' => 'initial', 'status' => 'completed', 'expert_id' => $actor->id]);
        $visit = $greenhouse->visits()->create(['type' => 'initial', 'status' => 'completed', 'expert_id' => $actor->id, 'summary' => 'خلاصه بازدید']);
        $this->actingAs($actor)->get(route('reports.create', ['greenhouse' => $greenhouse, 'visit' => $visit->id]))->assertOk()->assertSee('خلاصه بازدید');
        $this->getJson(route('reports.visit-source', [$greenhouse, $visit]))->assertOk()->assertJsonPath('findings', 'خلاصه بازدید');
        $this->getJson(route('reports.visit-source', [$greenhouse, $foreignVisit]))->assertNotFound();
        $assistant = $this->mock(AssistantGateway::class);
        $assistant->shouldReceive('reportDraft')->twice()->with(['findings' => 'خلاصه بازدید', 'recommendation' => null], $actor->id)
            ->andReturn(['findings' => 'یافته پیشنهادی', 'conclusion' => 'جمع‌بندی پیشنهادی'], null);
        $this->postJson(route('reports.visit-draft', [$greenhouse, $foreignVisit]))->assertNotFound();
        $this->postJson(route('reports.visit-draft', [$greenhouse, $visit]))->assertOk()->assertJsonPath('findings', 'یافته پیشنهادی');
        $this->postJson(route('reports.visit-draft', [$greenhouse, $visit]))->assertServiceUnavailable();
        $this->assertDatabaseCount('reports', 0);
        $fields = ['report_date' => '1405/09/10', 'customer_name' => 'مشتری', 'findings' => 'یافته‌ها', 'conclusion' => 'جمع‌بندی'];
        $this->post(route('reports.store', $greenhouse), $fields + ['references' => [$foreignVisit->id]])->assertSessionHasErrors('references');
        $this->assertDatabaseCount('reports', 0);
        $this->post(route('reports.store', $greenhouse), $fields + ['visit_id' => $visit->id])->assertSessionHasNoErrors();
        $report = Report::sole();
        $this->post(route('reports.finalize', [$greenhouse, $report]), ['version' => 1])->assertForbidden();
        $this->post(route('reports.issue', [$greenhouse, $report]), ['version' => 1])->assertForbidden();
        $this->get(route('reports.show', [$other, $report]))->assertNotFound();
        $actor->assignedGreenhouses()->detach($greenhouse);
        $this->get(route('reports.show', [$greenhouse, $report]))->assertForbidden();
    }

    public function test_branding_is_locked_to_the_final_version_and_public_codes_are_throttled(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه', 'contact_mobile' => '09123456789']);
        $this->actingAs($senior)->get(route('admin.report-branding'))->assertOk();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jrD8AAAAASUVORK5CYII=');
        $this->put(route('admin.report-branding.update'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])->assertSessionHasNoErrors();
        $this->get(route('admin.report-branding.asset', 'logo'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post(route('reports.store', $greenhouse), [
            'customer_name' => 'مشتری',
            'report_date' => '1405/09/10',
            'findings' => 'یافته',
            'conclusion' => 'نتیجه',
        ])->assertSessionHasNoErrors();
        $report = Report::sole();
        $pair = [$greenhouse, $report];
        $this->post(route('reports.finalize', $pair), ['version' => 1])->assertSessionHasNoErrors();
        $this->put(route('admin.report-branding.update'), ['remove_logo' => 1])->assertSessionHasNoErrors();
        $this->get(route('reports.asset', [...$pair, 1, 'logo']))->assertOk();
        $this->post(route('reports.issue', $pair), ['version' => 1])->assertSessionHasNoErrors();
        $link = ReportLink::sole();
        $nonAdmin = $this->expert($greenhouse, [WorkspacePermission::WriteReports]);
        $this->actingAs($nonAdmin)->put(route('admin.report-branding.update'), ['remove_logo' => 1])->assertForbidden();
        $this->get(route('admin.report-branding.asset', 'logo'))->assertForbidden();

        auth()->logout();
        $url = route('public-reports.show', $link->token);
        $wrongCode = $link->code === '00000000' ? '11111111' : '00000000';
        foreach (range(1, 8) as $attempt) {
            $this->post($url, ['code' => $wrongCode])->assertRedirect();
        }
        $this->post($url, ['code' => $link->code])->assertTooManyRequests();
        $this->get(route('public-reports.asset', [$link->token, 'logo']))->assertNotFound();
    }

    public function test_owners_receive_independent_short_links_with_expiration_and_revocation(): void
    {
        $this->withoutVite();
        $primary = Customer::create(['full_name' => 'مالک اول', 'mobile' => '09123456789']);
        $secondary = Customer::create(['full_name' => 'مالک دوم']);
        $outsider = Customer::create(['full_name' => 'گیرنده نامرتبط', 'mobile' => '09123456788']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه گزارش', 'customer_id' => $primary->id]);
        $greenhouse->additionalOwners()->attach($secondary);
        $actor = $this->expert($greenhouse, [WorkspacePermission::WriteReports, WorkspacePermission::FinalizeReports, WorkspacePermission::ShareReports]);
        $this->actingAs($actor)->post(route('reports.store', $greenhouse), [
            'report_date' => '1405/09/10', 'findings' => 'متن مخصوص مالک', 'conclusion' => 'جمع‌بندی',
        ])->assertSessionHasNoErrors();
        $report = Report::sole();
        $pair = [$greenhouse, $report];
        $this->get(route('reports.overview'))->assertOk()->assertSee(route('reports.create', $greenhouse))->assertSee(route('reports.edit', $pair));
        $this->post(route('reports.finalize', $pair), ['version' => 1])->assertSessionHasNoErrors();
        $this->post(route('reports.issue', $pair), ['version' => 1, 'recipients' => [$primary->id, $outsider->id]])->assertSessionHasErrors('link');
        $this->assertDatabaseCount('report_links', 0);

        $issue = ['version' => 1, 'recipients' => [$primary->id, $secondary->id], 'days' => 1];
        $this->post(route('reports.issue', $pair), $issue)->assertSessionHasNoErrors();
        $this->post(route('reports.issue', $pair), $issue)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('report_links', 2);
        $first = ReportLink::where('recipient_id', $primary->id)->sole();
        $second = ReportLink::where('recipient_id', $secondary->id)->sole();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $first->token);
        $this->assertNotSame($first->token, $second->token);
        $this->get(route('reports.show', $pair))->assertOk()->assertSee($first->publicUrl())->assertSee($second->publicUrl());

        $gateway = $this->mock(ReportSmsGateway::class);
        $gateway->shouldReceive('sendReport')->once()->with($primary->mobile, "گزارش گلخانه\n{$first->publicUrl()}")->andReturn(true);
        $this->post(route('reports.sms', [...$pair, $first->id]))->assertSessionHas('status', 'پیامک ارسال شد.');
        $this->post(route('reports.sms', [...$pair, $second->id]))->assertSessionHasErrors('link');

        $this->delete(route('reports.revoke', [...$pair, $first->id]))->assertRedirect();
        auth()->logout();
        $this->get($first->publicUrl())->assertNotFound();
        $this->get($second->publicUrl())->assertOk()->assertSee('متن مخصوص مالک')->assertSee('گزارش تخصصی گلخانه');
        $this->travel(25)->hours();
        $this->get($second->publicUrl())->assertNotFound();
        $this->get(route('public-reports.asset', [$second->token, 'logo']))->assertNotFound();
    }

    private function expert(Greenhouse $greenhouse, array $permissions): User
    {
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => array_column($permissions, 'value'),
        ]);
        $expert->assignedGreenhouses()->attach($greenhouse);

        return $expert;
    }
}
