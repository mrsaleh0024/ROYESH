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

    public function test_both_roles_use_the_same_dashboard_with_different_actions(): void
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
            ->assertSee($greenhouse->name)->assertSee('افزودن گلخانه');
    }
}
