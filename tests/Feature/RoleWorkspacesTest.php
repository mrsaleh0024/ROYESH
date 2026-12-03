<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Greenhouse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleWorkspacesTest extends TestCase
{
    use RefreshDatabase;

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

        $this->get(route('reports.overview'))->assertSee(route('reports.index', $greenhouse));
        $this->get(route('sms.index'))->assertSee(route('reports.index', $greenhouse));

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
            ->assertSee($greenhouse->name)->assertDontSee('افزودن گلخانه');
        $this->get(route('greenhouses.index'))->assertOk()->assertSee('افزودن گلخانه');
        $this->actingAs($expert)->get(route('greenhouses.index'))->assertOk()->assertDontSee('افزودن گلخانه');
    }
}
