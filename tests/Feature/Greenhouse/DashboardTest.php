<?php

namespace Tests\Feature\Greenhouse;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\CatalogItem;
use App\Models\CultivationCycle;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_shows_recent_records_and_upcoming_work_within_workspace_permissions(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewVisits->value, WorkspacePermission::WriteReports->value],
        ]);
        $older = Greenhouse::create(['name' => 'گلخانه قدیمی']);
        Greenhouse::whereKey($older->id)->update(['updated_at' => now()->subDay()]);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه مجاز']);
        $private = Greenhouse::create(['name' => 'گلخانه محرمانه']);
        $expert->assignedGreenhouses()->attach([$older->id, $greenhouse->id]);

        $customer = Customer::create(['full_name' => 'مالک نمونه']);
        $report = Report::create(['greenhouse_id' => $greenhouse->id, 'customer_id' => $customer->id, 'author_id' => $expert->id]);
        $privateReport = Report::create(['greenhouse_id' => $private->id, 'customer_id' => $customer->id, 'author_id' => $expert->id]);
        foreach ([$report, $privateReport] as $record) {
            $record->versions()->create([
                'number' => 1,
                'report_date' => today(),
                'content' => ['greenhouse_name' => $record->greenhouse->name, 'customer_name' => $customer->full_name, 'expert_name' => $expert->name],
            ]);
        }
        $visit = $greenhouse->visits()->create(['expert_id' => $expert->id, 'type' => 'initial', 'status' => 'completed']);
        $issue = $visit->issues()->forceCreate(['greenhouse_id' => $greenhouse->id, 'title' => 'عارضه برگ', 'description' => 'علائم']);
        $event = $issue->actions()->create(['expert_id' => $expert->id, 'title' => 'پیگیری فردا', 'due_on' => today('Asia/Tehran')->addDay()]);
        $issue->actions()->create(['expert_id' => $expert->id, 'title' => 'پیگیری گذشته', 'due_on' => today('Asia/Tehran')->subDay()]);
        $scheduled = $greenhouse->visits()->create(['expert_id' => $expert->id, 'type' => 'periodic', 'status' => 'scheduled', 'scheduled_at' => now()->addDay()]);
        $greenhouse->visits()->create(['expert_id' => $expert->id, 'type' => 'initial', 'status' => 'scheduled', 'scheduled_at' => now()->subDay()]);

        $this->actingAs($expert)->get(route('dashboard'))->assertOk()
            ->assertViewHas('overview', fn ($overview) => $overview['greenhouses']->first()->is($greenhouse)
                && $overview['visits']->modelKeys() === [$scheduled->id]
                && $overview['events']->modelKeys() === [$event->id]
                && ! isset($overview['activities']))
            ->assertSee($report->number)->assertDontSee($privateReport->number)
            ->assertSee('پیگیری فردا')
            ->assertSee('href="'.route('reports.show', [$greenhouse, $report]).'"', false)
            ->assertSee('href="'.route('visits.show', [$greenhouse, $visit]).'#action-'.$event->id.'"', false)
            ->assertSee('href="'.route('visits.show', [$greenhouse, $scheduled]).'"', false);

        $this->get(route('reports.show', [$greenhouse, $report]))->assertOk();
        $this->get(route('visits.show', [$greenhouse, $visit]))->assertOk()->assertSee('id="action-'.$event->id.'"', false);
    }

    public function test_worklist_limits_findings_to_visible_greenhouses_and_can_filter_unaddressed_issues(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewVisits->value],
        ]);
        $colleague = User::factory()->role(Role::Expert)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه ارجاع‌شده']);
        $private = Greenhouse::create(['name' => 'گلخانه خصوصی']);
        $archived = Greenhouse::create(['name' => 'گلخانه بایگانی']);
        $expert->assignedGreenhouses()->attach([$greenhouse->id, $archived->id]);

        foreach ([$greenhouse, $private, $archived] as $record) {
            $visit = $record->visits()->create(['expert_id' => $colleague->id, 'type' => 'initial', 'status' => 'completed']);
            $visit->issues()->forceCreate(['greenhouse_id' => $record->id, 'title' => 'مشکل '.$record->name, 'description' => 'علائم ثبت‌شده']);
        }

        $archived->delete();
        $visit = $greenhouse->visits()->sole();
        $issue = $visit->issues()->forceCreate([
            'greenhouse_id' => $greenhouse->id, 'title' => 'مشکل دارای اقدام', 'description' => 'علائم ثبت‌شده', 'status' => 'in_progress',
        ]);
        $issue->actions()->create(['expert_id' => $colleague->id, 'title' => 'تهویه شبانه']);
        $visit->issues()->forceCreate([
            'greenhouse_id' => $greenhouse->id, 'title' => 'پرونده رفع شده', 'description' => 'علائم ثبت‌شده', 'status' => 'closed',
        ]);

        $this->actingAs($expert)->get(route('dashboard', ['work_expert' => $expert->id]))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['counts']['issues'] === 2 && $work['expert'] === null)
            ->assertSee('مشکل گلخانه ارجاع‌شده')->assertSee('آخرین اقدام · تهویه شبانه')
            ->assertSee(route('visits.show', [$greenhouse, $visit]).'#issue-'.$issue->id)
            ->assertDontSee('مشکل گلخانه خصوصی')->assertDontSee('مشکل گلخانه بایگانی')
            ->assertDontSee('پرونده رفع شده')->assertDontSee('id="work-expert"', false);

        $this->get(route('dashboard', ['work' => 'issues', 'work_without_action' => '1']))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['withoutAction'] && $work['queues']['issues']->where('without_action', true)->pluck('title')->all() === ['مشکل گلخانه ارجاع‌شده']);

        $this->actingAs($colleague)->get(route('dashboard', ['work' => 'issues']))->assertOk()
            ->assertViewHas('work', null)->assertDontSee('id="worklist"', false);
    }

    public function test_worklist_prioritizes_todays_visits_in_tehran_and_senior_can_filter_by_expert(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewVisits->value],
        ]);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه برنامه‌ریزی']);
        $expert->assignedGreenhouses()->attach($greenhouse);
        $base = ['expert_id' => $expert->id, 'type' => 'periodic', 'status' => 'scheduled'];
        $yesterday = $greenhouse->visits()->create($base + ['scheduled_at' => '2026-11-30 20:29:59', 'schedule_note' => 'موعد قبلی']);
        $today = $greenhouse->visits()->create($base + ['scheduled_at' => '2026-11-30 20:30:00', 'schedule_note' => 'موعد امروز']);
        $greenhouse->visits()->create($base + ['scheduled_at' => '2026-12-01 20:30:00', 'schedule_note' => 'موعد فردا']);
        $greenhouse->visits()->create(['status' => 'cancelled', 'schedule_note' => 'موعد لغوشده'] + $base + ['scheduled_at' => '2026-12-02 12:00:00']);
        $greenhouse->visits()->create(['expert_id' => $senior->id] + $base + ['scheduled_at' => '2026-12-01 12:00:00', 'schedule_note' => 'موعد کارشناس ارشد']);

        $this->actingAs($senior)->get(route('dashboard', ['work' => 'visits', 'work_expert' => $expert->id]))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['counts']['visits'] === 3)
            ->assertSeeInOrder(['موعد امروز', 'موعد قبلی', 'موعد فردا'])
            ->assertSee(route('visits.edit', [$greenhouse, $today, 'mode' => 'completed']))
            ->assertSee('پیش رو')->assertSee('موعد کارشناس ارشد')->assertDontSee('موعد لغوشده');

        $this->actingAs($expert)->get(route('dashboard', ['work' => 'visits', 'work_expert' => $senior->id]))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['counts']['visits'] === 4)
            ->assertSee(route('visits.show', [$greenhouse, $yesterday]))
            ->assertDontSee(route('visits.edit', [$greenhouse, $today, 'mode' => 'completed']));
    }

    public function test_worklist_paginates_completed_actions_missing_a_result_or_outcome(): void
    {
        $this->withoutVite();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه ارزیابی']);
        $visit = $greenhouse->visits()->create(['expert_id' => $senior->id, 'type' => 'initial', 'status' => 'completed']);
        $issue = $visit->issues()->forceCreate(['greenhouse_id' => $greenhouse->id, 'title' => 'عارضه برگ', 'description' => 'علائم']);
        $base = ['expert_id' => $senior->id, 'status' => 'completed'];
        foreach (range(1, 5) as $index) {
            $last = $issue->actions()->create($base + ['title' => 'اقدام بدون ارزیابی '.$index, 'result' => ' ']);
        }
        $issue->actions()->create($base + ['title' => 'با نتیجه متنی', 'result' => 'بهبود یافت']);
        $issue->actions()->create($base + ['title' => 'با ارزیابی ساختاریافته', 'outcome' => 'improved']);
        $issue->actions()->create(['status' => 'pending'] + $base + ['title' => 'اقدام در انتظار اجرا']);

        $this->actingAs($senior)->get(route('dashboard', ['work' => 'actions']))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['counts']['actions'] === 5)
            ->assertSee('موارد بعدی')->assertSee('اقدام بدون ارزیابی 5')
            ->assertViewHas('work', fn ($work) => $work['queues']['actions']->pluck('title')->all() === array_map(fn (int $i) => 'اقدام بدون ارزیابی '.$i, range(1, 5)));

        $this->get(route('dashboard', ['work' => 'actions', 'work_page' => 2]))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['page'] === 2 && $work['queues']['actions'][4]['title'] === 'اقدام بدون ارزیابی 5')->assertSee('موارد قبلی')
            ->assertSee(route('visits.show', [$greenhouse, $visit]).'#action-'.$last->id);
    }

    public function test_search_finds_an_owner_and_links_to_their_only_visible_greenhouse(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewContact->value],
        ]);
        $owner = Customer::create(['full_name' => 'مالک کیان']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه سپید', 'customer_id' => $owner->id]);
        Greenhouse::create(['name' => 'گلخانه سبز', 'customer_id' => $owner->id]);
        $expert->assignedGreenhouses()->attach($greenhouse);

        $this->actingAs($expert)->get(route('dashboard', ['q' => 'مالك كيان']))->assertOk()
            ->assertSee('greenhouse-search')
            ->assertSee('href="'.route('greenhouses.show', $greenhouse).'"', false)
            ->assertSee($greenhouse->name)->assertDontSee('گلخانه سبز');
    }

    public function test_search_matches_normalized_names_and_codes_within_the_users_assignments(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create();
        $matched = Greenhouse::create(['name' => 'گلخانه کیان']);
        $second = Greenhouse::create(['name' => 'گلخانه سبز']);
        $third = Greenhouse::create(['name' => 'گلخانه آبی']);
        Greenhouse::create(['name' => 'گلخانه کیان خصوصی']);
        $expert->assignedGreenhouses()->attach([$matched->id, $second->id, $third->id]);

        foreach (['كيان', strtolower($matched->greenhouse_code)] as $search) {
            $this->actingAs($expert)->getJson(route('dashboard', ['q' => $search]))->assertOk()
                ->assertExactJson([['id' => $matched->id, 'name' => $matched->name, 'code' => $matched->greenhouse_code, 'url' => route('greenhouses.show', $matched)]]);
        }
        $this->getJson(route('dashboard', ['q' => ' ']))->assertOk()->assertExactJson([]);
        $this->get(route('dashboard', ['q' => 'کیان']))->assertOk()
            ->assertSeeInOrder(['id="greenhouse-search"', 'id="dashboard-search-results"', $matched->name, 'آخرین گلخانه‌های ویرایش‌شده'], false)
            ->assertDontSee('id="records-heading"', false);

        $this->get(route('dashboard', ['q' => 'نام ناموجود']))->assertOk()
            ->assertSee('گلخانه‌ای مطابق جست‌وجو پیدا نشد.')->assertSee('پاک کردن');
    }

    public function test_expert_only_sees_their_greenhouse_and_a_visit_shortcut(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $owner = User::factory()->workspaceEditor()->create();
        $owner->forceFill(['workspace_permissions' => [
            WorkspacePermission::ViewVisits->value,
            WorkspacePermission::RecordVisits->value,
        ]])->save();
        $customer = Customer::create(['full_name' => 'مشتری', 'mobile' => '09123456789']);
        $customer->users()->attach($owner);
        $greenhouse = Greenhouse::create(['customer_id' => $customer->id, 'name' => 'گلخانه متعلق به من']);
        $owner->assignedGreenhouses()->attach($greenhouse);
        $otherCustomer = Customer::create(['full_name' => 'دیگری', 'mobile' => '09123456788']);
        Greenhouse::create(['customer_id' => $otherCustomer->id, 'name' => 'گلخانه خصوصی دیگر']);

        $this->actingAs($owner)->get(route('greenhouses.index'))->assertOk()
            ->assertSee('گلخانه متعلق به من')->assertDontSee('گلخانه خصوصی دیگر')
            ->assertSee(route('visits.create', $greenhouse))
            ->assertDontSee('<table', false)
            ->assertDontSee(route('greenhouses.complete', $greenhouse));
    }

    public function test_expert_dashboard_does_not_reveal_personal_details_or_edit_link(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create();
        $customer = Customer::create(['full_name' => 'نام محرمانه', 'mobile' => '09123456789']);
        $greenhouse = Greenhouse::create(['customer_id' => $customer->id, 'name' => 'گلخانه نمونه', 'address' => 'نشانی محرمانه']);
        $expert->assignedGreenhouses()->attach($greenhouse);

        $this->actingAs($expert)->get(route('dashboard'))->assertOk()->assertSee('گلخانه نمونه')
            ->assertDontSee('نام محرمانه')->assertDontSee('09123456789')->assertDontSee('نشانی محرمانه')
            ->assertDontSee(route('greenhouses.complete', $greenhouse));
    }

    public function test_customer_search_and_filter_require_contact_permission(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create();
        $customer = Customer::create(['full_name' => 'مشتری ویژه', 'mobile' => '09125551234', 'phone' => '021-22223333']);
        $record = Greenhouse::create(['name' => 'گلخانه ارغوان', 'customer_id' => $customer->id]);
        $second = Greenhouse::create(['name' => 'گلخانه نیلوفر']);
        $third = Greenhouse::create(['name' => 'گلخانه نسترن']);
        $expert->assignedGreenhouses()->attach([$record->id, $second->id, $third->id]);

        $this->actingAs($expert)->getJson(route('dashboard', ['q' => '۰۹۱۲۵۵۵۱۲۳۴']))->assertOk()->assertExactJson([]);
        $this->get(route('greenhouses.index', ['customer' => $customer->full_name]))
            ->assertOk()->assertSee($record->name)->assertSee($second->name)->assertDontSee('name="customer"', false);

        $expert->forceFill(['workspace_permissions' => [WorkspacePermission::ViewContact->value]])->save();
        foreach (['مشتری ویژه', '۰۹۱۲۵۵۵۱۲۳۴', '۰۲۱-۲۲۲۲۳۳۳۳'] as $search) {
            $this->actingAs($expert->fresh())->getJson(route('dashboard', ['q' => $search]))
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $record->id)->assertJsonMissingPath('0.mobile');
        }
        $this->get(route('greenhouses.index', ['customer' => $customer->full_name]))
            ->assertOk()->assertSee($record->name)->assertDontSee($second->name);
    }

    public function test_location_active_crop_and_status_filters_work_together(): void
    {
        $this->withoutVite();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $province = CatalogItem::create(['type' => 'province', 'slug' => 'filter-province', 'label_fa' => 'استان نمونه']);
        $city = CatalogItem::create(['type' => 'city', 'slug' => 'filter-city', 'label_fa' => 'شهر نمونه', 'parent_id' => $province->id, 'meta' => ['county_id' => 101]]);
        $neighbor = CatalogItem::create(['type' => 'city', 'slug' => 'filter-neighbor', 'label_fa' => 'شهر همسایه', 'parent_id' => $province->id, 'meta' => ['county_id' => 101]]);
        $crop = CatalogItem::create(['type' => 'crop', 'slug' => 'filter-crop', 'label_fa' => 'محصول نمونه']);
        $location = ['province_id' => $province->id, 'city_id' => $city->id];
        $active = Greenhouse::create(['name' => 'دارای محصول زنده'] + $location);
        $completed = Greenhouse::create(['name' => 'دارای محصول برداشت‌شده'] + $location);
        $inactive = Greenhouse::create(['name' => 'پرونده غیرفعال', 'status' => 'inactive'] + $location);
        $elsewhere = Greenhouse::create(['name' => 'گلخانه بیرون منطقه']);
        $neighborRecord = Greenhouse::create(['name' => 'گلخانه هم‌شهرستان', 'city_id' => $neighbor->id, 'province_id' => $province->id]);
        foreach ([$active, $completed, $inactive, $elsewhere] as $record) {
            CultivationCycle::create([
                'greenhouse_id' => $record->id, 'crop_id' => $crop->id, 'planting_date' => today()->subDays(10),
                'status' => $record->is($completed) ? 'completed' : 'growing',
            ]);
        }

        $this->actingAs($senior)->get(route('greenhouses.index', [
            'province' => $province->id, 'city' => $city->id, 'crop' => $crop->id, 'status' => 'active',
        ]))->assertOk()->assertSee($active->name)->assertDontSee($completed->name)->assertDontSee($inactive->name)
            ->assertDontSee($elsewhere->name)->assertSee('بازدید و مشکل');

        $this->get(route('greenhouses.index', ['county' => 101]))->assertOk()
            ->assertSee($active->name)->assertSee($neighborRecord->name)->assertDontSee($elsewhere->name);
    }
}
