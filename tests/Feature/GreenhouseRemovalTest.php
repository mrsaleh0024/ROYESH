<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Greenhouse\RecordRemoval;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GreenhouseRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_senior_can_archive_and_restore_the_record(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $owner = User::factory()->role(Role::Expert)->create();
        $customer = Customer::create(['full_name' => 'مالک', 'mobile' => '09123456789']);
        $customer->users()->attach($owner);
        $record = Greenhouse::create(['customer_id' => $customer->id, 'name' => 'گلخانه']);
        $manager = User::factory()->role(Role::SuperAdmin)->create();
        $otherOwner = User::factory()->role(Role::Expert)->create();
        Livewire::actingAs($otherOwner)->test(RecordRemoval::class, ['greenhouseId' => $record->id])->call('confirmFirst')->assertForbidden();
        $component = Livewire::actingAs($manager)->test(RecordRemoval::class, ['greenhouseId' => $record->id]);
        $component->call('remove')->assertStatus(422);
        $component = Livewire::actingAs($manager)->test(RecordRemoval::class, ['greenhouseId' => $record->id])->call('confirmFirst');
        $this->travel(4)->seconds();
        $archiveUrl = route('greenhouses.index', ['archived' => 1]);
        $component->call('remove')->assertRedirect($archiveUrl);
        $this->assertStringContainsString('به آرشیو منتقل شد', session('greenhouse_notice'));
        $this->assertSoftDeleted($record);
        $this->assertFalse(Greenhouse::visibleTo($owner)->whereKey($record->id)->exists());
        $this->actingAs($owner)->post(route('greenhouses.restore', $record->id))->assertForbidden();
        $this->get($archiveUrl)->assertForbidden();
        $this->actingAs($manager)->get($archiveUrl)->assertOk()->assertSee($record->greenhouse_code);
        $this->get(route('greenhouses.index'))->assertOk()->assertDontSee($record->greenhouse_code);
        $this->post(route('greenhouses.restore', $record->id), ['from_archive' => 1])->assertRedirect($archiveUrl);
        $this->assertNotSoftDeleted($record);
        $this->get(route('greenhouses.index'))->assertOk()->assertSee($record->greenhouse_code);
    }
}
