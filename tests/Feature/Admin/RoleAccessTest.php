<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Livewire\Admin\ExpertManager;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_senior_expert_can_manage_accounts(): void
    {
        $this->seed(RoleSeeder::class);
        $this->withoutVite();
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create();

        $this->get(route('admin.experts'))->assertRedirect(route('login'));
        $this->actingAs($expert)->get(route('admin.experts'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('مدیریت کارشناسان');
        $this->actingAs($senior)->get(route('admin.experts'))->assertOk()->assertSeeLivewire(ExpertManager::class);
    }

    public function test_the_senior_expert_can_invite_a_colleague_and_duplicate_numbers_are_rejected(): void
    {
        $this->seed(RoleSeeder::class);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $form = Livewire::actingAs($senior)->test(ExpertManager::class)
            ->set('name', 'کارشناس نمونه')->set('mobile', '09121118888')->call('invite')->assertHasNoErrors();

        $expert = User::where('mobile', '09121118888')->sole();
        $this->assertFalse($expert->canUseWorkspace());
        $this->assertTrue($expert->hasRole(Role::Expert->value));

        $form->set('name', 'حساب تکراری')->set('mobile', '09121118888')->call('invite')->assertHasErrors('mobile');
        $this->assertDatabaseCount('users', 2);
    }

    public function test_a_deactivated_user_is_logged_out_on_the_next_request(): void
    {
        $expert = User::factory()->role(Role::Expert)->inactive()->create();
        $this->actingAs($expert)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
