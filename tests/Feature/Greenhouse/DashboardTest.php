<?php

namespace Tests\Feature\Greenhouse;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\CatalogItem;
use App\Models\CultivationCycle;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_is_available_only_with_more_than_two_visible_greenhouses(): void
    {
        $this->withoutVite();
        $expert = User::factory()->role(Role::Expert)->create();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $first = Greenhouse::create(['name' => 'گلخانه سپید']);
        $second = Greenhouse::create(['name' => 'گلخانه سبز']);
        $third = Greenhouse::create(['name' => 'گلخانه آبی']);
        $expert->assignedGreenhouses()->attach([$first->id, $second->id]);

        $this->actingAs($expert)->get(route('dashboard'))->assertOk()->assertDontSee('greenhouse-search');
        $this->actingAs($senior)->get(route('dashboard'))->assertOk()->assertSee('greenhouse-search');

        $expert->assignedGreenhouses()->attach($third);
        $this->actingAs($expert)->get(route('dashboard'))->assertOk()->assertSee('greenhouse-search');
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
            $this->actingAs($expert)->get(route('dashboard', ['q' => $search]))->assertOk()
                ->assertSee('گلخانه کیان')->assertDontSee('گلخانه کیان خصوصی')
                ->assertDontSee('گلخانه سبز')->assertSee('greenhouse-search');
        }

        $this->get(route('dashboard', ['q' => 'نام ناموجود']))->assertOk()
            ->assertSee('گلخانه‌ای با این نام یا کد پیدا نشد.')->assertSee('پاک کردن');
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

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('گلخانه متعلق به من')->assertDontSee('گلخانه خصوصی دیگر')
            ->assertSee(route('visits.create', $greenhouse))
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

        $this->actingAs($expert)->get(route('dashboard', ['q' => '۰۹۱۲۵۵۵۱۲۳۴', 'customer' => $customer->full_name]))
            ->assertOk()->assertDontSee($record->name)->assertDontSee('name="customer"', false);

        $expert->forceFill(['workspace_permissions' => [WorkspacePermission::ViewContact->value]])->save();
        foreach (['مشتری ویژه', '۰۹۱۲۵۵۵۱۲۳۴', '۰۲۱-۲۲۲۲۳۳۳۳'] as $search) {
            $this->actingAs($expert->fresh())->get(route('dashboard', ['q' => $search]))
                ->assertOk()->assertSee($record->name)->assertDontSee($second->name);
        }
        $this->get(route('dashboard', ['customer' => $customer->full_name]))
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

        $this->actingAs($senior)->get(route('dashboard', [
            'province' => $province->id, 'city' => $city->id, 'crop' => $crop->id, 'status' => 'active',
        ]))->assertOk()->assertSee($active->name)->assertDontSee($completed->name)->assertDontSee($inactive->name)
            ->assertDontSee($elsewhere->name)->assertSee('بازدید و مشکل');

        $this->get(route('dashboard', ['county' => 101]))->assertOk()
            ->assertSee($active->name)->assertSee($neighborRecord->name)->assertDontSee($elsewhere->name);
    }
}
