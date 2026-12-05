<?php

namespace Tests\Feature;

use App\Models\Greenhouse;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeding_does_not_insert_demo_workspace_records(): void
    {
        config(['auth.senior_expert_mobile' => null, 'auth.senior_expert_password' => null]);

        $this->seed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('greenhouses', 0);
        $this->assertDatabaseCount('greenhouse_schedules', 0);
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('assistant_usage', 0);
    }

    public function test_optional_demo_seeder_adds_events_to_its_demo_greenhouses(): void
    {
        if (! class_exists(DemoSeeder::class)) {
            $this->markTestSkipped('The optional demo seeder was removed.');
        }

        $this->seed(DemoSeeder::class);

        $greenhouse = Greenhouse::where('name', 'گلخانه نمونه نارون')->sole();
        $this->assertDatabaseHas('greenhouse_schedules', [
            'greenhouse_id' => $greenhouse->id,
            'kind' => 'event',
            'status' => 'recorded',
            'title' => 'بررسی برنامه کشت',
        ]);
        $this->assertDatabaseCount('greenhouse_schedules', 4);
        $this->assertDatabaseCount('reports', 4);
    }
}
