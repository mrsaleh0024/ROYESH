<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleWorkspacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_notes_can_be_added_and_edited_from_both_records_by_an_authorized_user(): void
    {
        $this->withoutVite();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $customer = Customer::create(['full_name' => 'مالک گلخانه']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه آزمایشی', 'customer_id' => $customer->id]);

        $this->actingAs($senior)->get(route('customers.show', $customer))->assertOk()->assertSee('افزودن یادداشت');
        $this->patch(route('customers.notes.update', $customer), ['notes' => 'یادداشت مشتری'])->assertRedirect();
        $this->patch(route('greenhouses.notes.update', $greenhouse), ['notes' => 'یادداشت گلخانه'])->assertRedirect();
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()->assertSee('یادداشت گلخانه')->assertSee('یادداشت مشتری');
        $this->patch(route('greenhouses.notes.update', $greenhouse), ['notes' => 'یادداشت اصلاح‌شده'])->assertRedirect();
        $this->assertSame('یادداشت اصلاح‌شده', $greenhouse->refresh()->notes);

        $expert = User::factory()->role(Role::Expert)->create();
        $expert->assignedGreenhouses()->attach($greenhouse);
        $this->actingAs($expert)->patch(route('greenhouses.notes.update', $greenhouse), ['notes' => 'تغییر غیرمجاز'])->assertForbidden();
        $this->patch(route('customers.notes.update', $customer), ['notes' => 'تغییر غیرمجاز'])->assertForbidden();
    }

    public function test_workspace_navigation_orders_sections_and_respects_permissions(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه اختصاصی']);

        $this->actingAs($senior)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['داشبورد', 'گلخانه‌ها', 'مشتریان', 'دستیار هوش مصنوعی', 'گزارش‌ها', 'پیامک', 'تنظیمات']);

        foreach (['greenhouses.index', 'customers.index', 'reports.overview', 'sms.index', 'settings.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('reports.overview', ['greenhouse' => $greenhouse->id]))->assertSee(route('reports.index', $greenhouse));
        $this->get(route('sms.index'))->assertSee(route('sms.index', ['greenhouse' => $greenhouse->id]));

        $this->actingAs($expert)->get(route('greenhouses.index'))->assertOk()->assertDontSee($greenhouse->name);
        foreach (['customers.index', 'reports.overview', 'sms.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }

    public function test_both_roles_use_the_same_dashboard_and_directory_with_permission_aware_actions(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه']);
        $expert = User::factory()->role(Role::Expert)->create();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert->assignedGreenhouses()->attach($greenhouse);

        $this->actingAs($expert)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard')
            ->assertSee($greenhouse->name)->assertDontSee('افزودن گلخانه')->assertDontSee('ویرایش پرونده');
        $this->actingAs($senior)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard')
            ->assertSee($greenhouse->name)->assertDontSee('افزودن گلخانه')
            ->assertSee('id="worklist"', false)->assertDontSee('باز کردن میز کار');
        $this->get(route('greenhouses.index'))->assertOk()->assertSee('افزودن گلخانه');
        $this->actingAs($expert)->get(route('greenhouses.index'))->assertOk()->assertDontSee('افزودن گلخانه');
    }

    public function test_customer_record_shows_only_assigned_greenhouses_and_protects_contact_and_notes(): void
    {
        $this->withoutVite();
        $customer = Customer::create(['full_name' => 'مشتری نمونه', 'mobile' => '09121234567', 'notes' => 'یادداشت خصوصی']);
        $visible = Greenhouse::create(['name' => 'گلخانه مجاز', 'customer_id' => $customer->id]);
        Greenhouse::create(['name' => 'گلخانه خارج از دسترسی', 'customer_id' => $customer->id]);
        $other = Customer::create(['full_name' => 'مشتری دیگر']);
        Greenhouse::create(['name' => 'گلخانه مشتری دیگر', 'customer_id' => $other->id]);
        $expert = User::factory()->role(Role::Expert)->create(['workspace_permissions' => [WorkspacePermission::ViewContact->value]]);
        $expert->assignedGreenhouses()->attach($visible);
        $url = route('customers.show', $customer);

        $this->actingAs($expert)->get(route('customers.index'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('09121234567')->assertSee('گلخانه مجاز')
            ->assertDontSee('گلخانه خارج از دسترسی')->assertDontSee('یادداشت خصوصی');
        $this->get(route('customers.show', $other))->assertForbidden();

        $expert->forceFill(['workspace_permissions' => []])->save();
        $this->actingAs($expert->refresh())->get($url)->assertForbidden();
    }
}
