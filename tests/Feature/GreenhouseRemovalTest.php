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
        $component->call('remove')->assertRedirect(route('dashboard'));
        $this->assertStringContainsString('با موفقیت حذف شد', session('greenhouse_notice'));
        $this->assertSoftDeleted($record);
        $this->assertFalse(Greenhouse::visibleTo($owner)->whereKey($record->id)->exists());
        $this->actingAs($owner)->post(route('greenhouses.restore', $record->id))->assertForbidden();
        $this->actingAs($manager)->post(route('greenhouses.restore', $record->id))->assertRedirect(route('dashboard'));
        $this->assertNotSoftDeleted($record);
    }
}
