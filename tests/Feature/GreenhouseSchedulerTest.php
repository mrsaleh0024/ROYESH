<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\User;
use App\Services\Sms\LogReportSmsGateway;
use App\Support\Mobile;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class GreenhouseSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminder_is_simulated_once_and_future_reminder_waits(): void
    {
        $this->freezeTime();
        $due = $this->reminder();
        $future = GreenhouseSchedule::factory()->for($due->greenhouse)->create([
            'kind' => 'reminder', 'status' => 'pending', 'scheduled_at' => now()->addMinute(),
            'actor_id' => $due->actor_id, 'customer_id' => $due->customer_id,
        ]);
        Log::spy();

        $this->processReminders();
        $this->processReminders();

        $this->assertSame('simulated', $due->fresh()->status);
        $this->assertNotNull($due->fresh()->processed_at);
        $this->assertSame('pending', $future->fresh()->status);
        $this->assertDatabaseHas('activities', [
            'event' => 'greenhouse_sms_simulated', 'greenhouse_id' => $due->greenhouse_id,
            'actor_id' => $due->actor_id,
        ]);
        Log::shouldHaveReceived('info')->with('[SMS:log] Simulated greenhouse message', ['mobile' => Mobile::mask('09121234567')])->once();
    }

    public function test_due_reminder_is_cancelled_when_owner_is_removed_before_sending(): void
    {
        $due = $this->reminder();
        $due->greenhouse->update(['customer_id' => null]);
        $this->mock(LogReportSmsGateway::class)->shouldReceive('simulate')->never();

        $this->processReminders();

        $this->assertSame('cancelled', $due->fresh()->status);
        $this->assertDatabaseHas('activities', ['event' => 'greenhouse_sms_cancelled', 'greenhouse_id' => $due->greenhouse_id]);
    }

    public function test_gateway_failure_is_recorded_without_retrying(): void
    {
        $due = $this->reminder();
        $this->mock(LogReportSmsGateway::class)->shouldReceive('simulate')->once()->andThrow(new RuntimeException);

        $this->processReminders();
        $this->processReminders();

        $this->assertSame('failed', $due->fresh()->status);
        $this->assertDatabaseHas('activities', ['event' => 'greenhouse_sms_failed', 'greenhouse_id' => $due->greenhouse_id]);
    }

    public function test_abandoned_processing_is_marked_unknown_without_resending(): void
    {
        $this->freezeTime();
        $due = $this->reminder();
        $due->update(['status' => 'processing']);
        $this->travel(61)->minutes();
        $this->mock(LogReportSmsGateway::class)->shouldReceive('simulate')->never();

        $this->processReminders();

        $this->assertSame('unknown', $due->fresh()->status);
        $this->assertNotNull($due->fresh()->processed_at);
    }

    private function reminder(): GreenhouseSchedule
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->role(Role::SuperAdmin)->create();
        $owner = Customer::create(['full_name' => 'مالک نمونه', 'mobile' => '09121234567']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه نمونه', 'customer_id' => $owner->id]);

        return GreenhouseSchedule::factory()->for($greenhouse)->create([
            'kind' => 'reminder', 'status' => 'pending', 'scheduled_at' => now()->subMinute(),
            'actor_id' => $actor->id, 'customer_id' => $owner->id,
        ]);
    }

    private function processReminders(): void
    {
        $this->artisan('greenhouses:send-reminders')->assertSuccessful();
    }
}
