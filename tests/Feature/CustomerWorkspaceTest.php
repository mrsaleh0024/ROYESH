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

class CustomerWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_respects_customer_visibility(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewContact->value],
        ]);
        $visible = Customer::create(['full_name' => 'کیانی اول', 'mobile' => '09123456789']);
        $hidden = Customer::create(['full_name' => 'کیانی دوم', 'mobile' => '09123456788']);
        $expert->assignedGreenhouses()->attach(Greenhouse::create(['name' => 'گلخانه اول', 'customer_id' => $visible->id]));

        $this->actingAs($expert)->get(route('customers.index', ['q' => 'كياني']))
            ->assertOk()->assertSee($visible->full_name)->assertSee(route('customers.show', $visible))->assertDontSee($hidden->full_name);
        $this->get(route('customers.index', ['q' => '۰۹۱۲۳۴۵۶۷۸۹']))
            ->assertOk()->assertSee($visible->full_name);
        $this->get(route('customers.show', $hidden))->assertForbidden();
        $this->patch(route('customers.update', $visible), ['full_name' => 'تغییر غیرمجاز'])->assertForbidden();
    }

    public function test_senior_can_register_and_edit_an_unassigned_customer(): void
    {
        $this->seed(RoleSeeder::class);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $this->actingAs($senior)->get(route('customers.create'))->assertOk();
        $this->post(route('customers.store'), [
            'full_name' => 'مشتری جدید',
            'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
            'notes' => 'توضیحات اولیه',
        ])->assertRedirect();
        $customer = Customer::where('mobile', '09123456789')->sole();
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('توضیحات اولیه');
        $this->get(route('customers.edit', $customer))->assertOk();
        $this->patch(route('customers.update', $customer), [
            'full_name' => $customer->full_name, 'mobile' => $customer->mobile,
            'email' => 'customer@example.com', 'notes' => 'توضیحات تازه',
        ])->assertRedirect(route('customers.show', $customer));
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('customer@example.com')->assertSee('توضیحات تازه');
        $this->post(route('customers.store'), [
            'full_name' => 'مشتری تکراری', 'mobile' => '+98 912 345 6789',
        ])->assertSessionHasErrors('mobile');
    }
}
