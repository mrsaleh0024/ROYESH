<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Greenhouse;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_sms_results_in_activity_history(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->role(Role::SuperAdmin)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه']);
        $audit = app(ActivityLogger::class);
        $audit->log($greenhouse, 'greenhouse_sms_failed', actor: $admin);
        $audit->log($greenhouse, 'report_finalized', actor: $admin);

        $this->actingAs($admin)->get(route('admin.activity', ['group' => 'sms']))
            ->assertOk()->assertSee('ارسال ناموفق پیامک گلخانه')->assertSee($admin->name)
            ->assertDontSee('نهایی‌سازی گزارش');
    }

    public function test_only_senior_expert_can_view_audit_and_neither_role_can_change_it(): void
    {
        $this->seed(RoleSeeder::class);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه']);
        $expert->assignedGreenhouses()->attach($greenhouse);
        $activity = Activity::where('greenhouse_id', $greenhouse->id)->firstOrFail();

        $this->assertTrue($senior->can('viewAny', Activity::class));
        $this->assertTrue($senior->can('view', $activity));
        $this->assertFalse($expert->can('viewAny', Activity::class));
        $this->assertFalse($expert->can('view', $activity));
        foreach ([$senior, $expert] as $user) {
            $this->assertFalse($user->can('create', Activity::class));
            foreach (['update', 'delete', 'restore'] as $action) {
                $this->assertFalse($user->can($action, $activity));
            }
        }
    }
}
