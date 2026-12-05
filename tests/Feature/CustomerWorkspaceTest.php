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

    public function test_directory_filters_combine_with_search_and_only_return_visible_customers(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewContact->value],
        ]);
        $company = Customer::create(['full_name' => 'مرکز بهار', 'customer_type' => 'company', 'status' => 'inactive', 'mobile' => '09123456781']);
        $individual = Customer::create(['full_name' => 'مالک بهار', 'mobile' => '09123456782']);
        $hidden = Customer::create(['full_name' => 'شرکت بهار خصوصی', 'customer_type' => 'company', 'status' => 'inactive', 'mobile' => '09123456783']);
        foreach ([$company, $individual] as $customer) {
            $expert->assignedGreenhouses()->attach(Greenhouse::create(['name' => $customer->full_name, 'customer_id' => $customer->id]));
        }
        Greenhouse::create(['name' => 'گلخانه خصوصی', 'customer_id' => $hidden->id]);

        $this->actingAs($expert)->get(route('customers.index', [
            'q' => 'مرکز', 'customer_type' => 'individual', 'status' => 'active', 'sort' => 'newest',
        ]))->assertOk()
            ->assertSee(route('customers.show', $company))
            ->assertDontSee(route('customers.show', $individual))
            ->assertDontSee($hidden->full_name)
            ->assertDontSee('نوع مشتری');

        $this->get(route('customers.index', ['q' => 'بهار', 'status' => 'active']))
            ->assertOk()->assertSee(route('customers.show', $company))->assertDontSee($hidden->full_name);
    }

    public function test_customer_status_follows_shared_greenhouse_assignment(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->role(Role::SuperAdmin)->create());
        $customer = Customer::create(['full_name' => 'مالک آزمایشی', 'status' => 'active', 'mobile' => '09123456784']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه آزمایشی']);
        $profile = route('customers.show', $customer);
        $inactive = route('customers.index', ['status' => 'inactive']);
        $active = route('customers.index', ['status' => 'active']);

        $this->get($inactive)->assertOk()->assertSee($profile);
        $this->get($active)->assertOk()->assertDontSee($profile);

        $greenhouse->additionalOwners()->attach($customer);
        $greenhouse->delete();

        $this->get($active)->assertOk()->assertSee($profile);
        $this->get($inactive)->assertOk()->assertDontSee($profile);
        $this->get($profile)->assertOk()->assertSee('>فعال</dd>', false);

        $greenhouse->additionalOwners()->detach($customer);

        $this->get($inactive)->assertOk()->assertSee($profile);
        $this->get($profile)->assertOk()->assertSee('>غیرفعال</dd>', false);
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

    public function test_additional_owners_can_share_multiple_greenhouses_without_changing_the_primary_owner(): void
    {
        $this->seed(RoleSeeder::class);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $expert = User::factory()->role(Role::Expert)->create([
            'workspace_permissions' => [WorkspacePermission::ViewContact->value],
        ]);
        $primary = Customer::create(['full_name' => 'مالک نخست', 'mobile' => '09123456789']);
        $partner = Customer::create(['full_name' => 'مالک مشترک', 'mobile' => '09123456788']);
        $first = Greenhouse::create(['name' => 'گلخانه شمال', 'customer_id' => $primary->id]);
        $second = Greenhouse::create(['name' => 'گلخانه جنوب', 'customer_id' => $primary->id]);
        $expert->assignedGreenhouses()->attach($first);
        $firstOwners = route('greenhouses.owners.store', $first);
        $remove = route('greenhouses.owners.destroy', [$first, $partner]);

        $this->actingAs($expert)->post($firstOwners, ['customer_code' => $partner->customer_code])->assertForbidden();
        $this->actingAs($senior)->post($firstOwners, ['customer_code' => 'CU-999999'])
            ->assertSessionHasErrorsIn('owner', 'customer_code');
        foreach ([$first, $first, $second] as $greenhouse) {
            $this->post(route('greenhouses.owners.store', $greenhouse), ['customer_code' => $partner->customer_code])->assertRedirect();
        }
        $this->assertDatabaseCount('customer_greenhouse', 2);
        $this->assertEquals($primary->id, $first->refresh()->customer_id);
        $this->get(route('customers.show', $partner))->assertOk()->assertSee($first->name)->assertSee($second->name);
        $this->get(route('greenhouses.index', ['customer' => $partner->full_name]))
            ->assertOk()->assertSee($first->name)->assertSee($partner->full_name);
        $this->get(route('greenhouses.show', $first))->assertOk()->assertSee(route('customers.show', $partner));
        $this->actingAs($expert)->get(route('customers.show', $partner))
            ->assertOk()->assertSee($first->name)->assertDontSee($second->name);
        $this->delete($remove)->assertForbidden();

        $first->delete();
        $this->assertDatabaseHas('customer_greenhouse', ['greenhouse_id' => $first->id, 'customer_id' => $partner->id]);
        $first->restore();
        $this->actingAs($senior)->delete($remove)->assertRedirect();
        $this->assertDatabaseMissing('customer_greenhouse', ['greenhouse_id' => $first->id, 'customer_id' => $partner->id]);
        $this->actingAs($expert)->get(route('customers.show', $partner))->assertForbidden();
    }
}
