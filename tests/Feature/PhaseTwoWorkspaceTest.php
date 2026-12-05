<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\WorkspacePermission;
use App\Livewire\Admin\ExpertManager;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Greenhouse\CreateGreenhouse;
use App\Models\CatalogItem;
use App\Models\CultivationCycle;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use App\Services\ExpertInvitation;
use App\Services\Sms\SmsGateway;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

class PhaseTwoWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_invitation_is_opened_set_and_consumed_without_an_otp(): void
    {
        $senior = $this->account(Role::SuperAdmin);
        $expert = User::factory()->inactive()->create();
        $gateway = new FakeSmsGateway;
        $this->app->instance(SmsGateway::class, $gateway);
        $url = app(ExpertInvitation::class)->issue($expert, $senior);
        $path = parse_url($url, PHP_URL_PATH);

        $this->get('/register')->assertNotFound();
        $this->get($path)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertNotNull($expert->fresh()->invitation_hash);
        $this->post($path, ['password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertRedirect(route('login'));
        $this->post($path, ['password' => 'OtherPassword123', 'password_confirmation' => 'OtherPassword123'])->assertNotFound();

        $this->assertTrue(Hash::check('NewPassword123', $expert->fresh()->password));
        $this->assertSame(UserStatus::Active, $expert->fresh()->status);
        $this->assertNull($expert->fresh()->invitation_hash);
        $this->assertSame([], $gateway->codes);
        foreach (['invitation_created', 'invitation_opened', 'invitation_accepted'] as $event) {
            $this->assertDatabaseHas('activities', ['subject_id' => $expert->id, 'event' => $event]);
        }
    }

    public function test_senior_can_revoke_an_invitation_and_old_links_cannot_be_opened(): void
    {
        $senior = $this->account(Role::SuperAdmin);
        $expert = User::factory()->inactive()->create();
        $service = app(ExpertInvitation::class);
        $url = $service->issue($expert, $senior);

        $service->revoke($expert, $senior);
        $this->get($url)->assertNotFound();
        $this->assertDatabaseHas('activities', ['event' => 'invitation_revoked', 'actor_id' => $senior->id]);
    }

    public function test_senior_can_suspend_reactivate_and_delete_an_expert(): void
    {
        $this->withoutVite();
        $senior = $this->account(Role::SuperAdmin);
        $expert = $this->account(Role::Expert);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه', 'responsible_expert_id' => $expert->id]);

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->call('suspendExpert')->assertSee('رفع مسدودی');
        $this->assertSame(UserStatus::Suspended, $expert->fresh()->status);
        $this->actingAs($expert->fresh())->get(route('dashboard'))->assertRedirect(route('login'));

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->call('reactivateExpert')->assertSee('مسدود کردن دسترسی');
        $this->assertTrue($expert->fresh()->canUseWorkspace());

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->call('deleteExpert')->assertSet('expertId', null)->assertDontSee($expert->mobile);
        $this->assertSoftDeleted($expert);
        $this->assertSame($expert->id, $greenhouse->fresh()->responsible_expert_id);
        foreach (['expert_suspended', 'expert_reactivated', 'expert_deleted'] as $event) {
            $this->assertDatabaseHas('activities', ['event' => $event, 'actor_id' => $senior->id, 'subject_id' => $expert->id]);
        }
    }

    public function test_suspension_invalidates_pending_invitation_and_blocks_issuing_another(): void
    {
        $senior = $this->account(Role::SuperAdmin);
        $expert = User::factory()->inactive()->create();
        $invitation = app(ExpertInvitation::class)->issue($expert, $senior);

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->call('suspendExpert')->assertDontSee('ساخت لینک جدید')
            ->call('issueInvitation')->assertForbidden();
        Auth::logout();
        $this->get($invitation)->assertNotFound();
    }

    public function test_recovery_uses_the_only_otp_and_sets_the_password_in_the_same_submission(): void
    {
        $senior = $this->account(Role::SuperAdmin);
        $gateway = new FakeSmsGateway;
        $this->app->instance(SmsGateway::class, $gateway);
        Livewire::test(Login::class)->set('mobile', $senior->mobile)->set('password', 'Password1')
            ->call('login')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($senior);
        $this->assertSame([], $gateway->codes);
        Auth::logout();

        Livewire::test(ForgotPassword::class)->set('mobile', $senior->mobile)->call('sendCode')
            ->set('code', $gateway->lastCode($senior->mobile))
            ->set('password', 'RecoveredPassword1')->set('password_confirmation', 'RecoveredPassword1')
            ->call('resetPassword')->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('RecoveredPassword1', $senior->fresh()->password));
        $this->assertGuest();
    }

    public function test_assignments_and_sensitive_fields_are_authorized_independently(): void
    {
        $senior = $this->account(Role::SuperAdmin);
        $expert = $this->account(Role::Expert);
        $customer = Customer::create(['full_name' => 'PRIVATE_CONTACT', 'mobile' => '09125550000']);
        $greenhouse = Greenhouse::create([
            'name' => 'گلخانه ارجاع شده', 'customer_id' => $customer->id, 'notes' => 'PRIVATE_NOTE',
        ]);
        $other = Greenhouse::create(['name' => 'گلخانه دیگر']);
        $this->withoutVite();

        $this->actingAs($expert)->get(route('greenhouses.show', $greenhouse))->assertForbidden();
        $this->get(route('admin.experts'))->assertForbidden();
        $this->get(route('greenhouses.create'))->assertForbidden();

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->set('greenhouseCode', $greenhouse->greenhouse_code)->call('assign')->assertHasNoErrors();
        $this->actingAs($expert->fresh())->get(route('dashboard'))->assertOk()
            ->assertSee($greenhouse->name)->assertDontSee($other->name)->assertDontSee('افزودن گلخانه');
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()->assertDontSee('PRIVATE_CONTACT')->assertDontSee('PRIVATE_NOTE');
        $this->get(route('greenhouses.complete', $greenhouse))->assertForbidden();

        Livewire::actingAs($senior)->test(ExpertManager::class)->call('selectExpert', $expert->id)
            ->set('permissions', [WorkspacePermission::ViewContact->value, WorkspacePermission::AllGreenhouses->value])
            ->call('savePermissions')->assertHasNoErrors();
        $this->actingAs($expert->fresh())->get(route('greenhouses.show', $greenhouse))->assertOk()
            ->assertSee('PRIVATE_CONTACT')->assertDontSee('PRIVATE_NOTE');
        $this->get(route('greenhouses.show', $other))->assertOk();
        $this->assertDatabaseHas('activities', ['event' => 'permissions_changed', 'actor_id' => $senior->id]);
        $this->assertDatabaseHas('activities', ['event' => 'record_viewed', 'actor_id' => $expert->id, 'greenhouse_id' => $greenhouse->id]);
        $this->actingAs($senior)->get(route('admin.activity'))->assertOk()->assertSee('تغییر دسترسی کارشناس');
    }

    public function test_create_permission_reveals_the_action_and_assigns_the_new_greenhouse(): void
    {
        $expert = $this->account(Role::Expert);
        $expert->forceFill(['workspace_permissions' => [WorkspacePermission::CreateGreenhouse->value]])->save();
        $province = CatalogItem::create(['type' => 'province', 'slug' => 'test-province', 'label_fa' => 'استان نمونه', 'status' => 'approved']);
        $city = CatalogItem::create(['type' => 'city', 'slug' => 'test-city', 'label_fa' => 'شهر نمونه', 'parent_id' => $province->id, 'status' => 'approved']);
        $this->withoutVite();

        $this->actingAs($expert)->get(route('greenhouses.index'))->assertOk()->assertSee('افزودن گلخانه');
        Livewire::actingAs($expert)->test(CreateGreenhouse::class)->set('province_id', (string) $province->id)
            ->set('name', 'گلخانه جدید')->set('city', (string) $city->id)
            ->set('address', 'نشانی نمونه')->set('contact_mobile', 'شماره اشتباه')
            ->call('save')->assertHasErrors(['contact_mobile' => 'regex'])
            ->set('contact_mobile', '۰۹۱۲۳۴۵۶۷۸۹')->call('save')->assertHasNoErrors();
        $greenhouse = Greenhouse::where('name', 'گلخانه جدید')->sole();

        $this->assertDatabaseHas('greenhouse_user', ['user_id' => $expert->id, 'greenhouse_id' => $greenhouse->id]);
        $this->assertSame('09123456789', $greenhouse->contact_mobile);
        $this->assertSame('نشانی نمونه', $greenhouse->address);
        $this->assertNull($greenhouse->customer_id);
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()
            ->assertDontSee('09123456789')->assertDontSee('نشانی نمونه');
        foreach (['گلخانه شمال', 'گلخانه جنوب'] as $name) {
            $expert->assignedGreenhouses()->attach(Greenhouse::create(['name' => $name]));
        }
        $this->get(route('greenhouses.index'))->assertSee($greenhouse->name);
        $this->getJson(route('dashboard', ['q' => '09123456789']))->assertOk()->assertJsonCount(0);

        $senior = $this->account(Role::SuperAdmin);
        $this->actingAs($senior)->get(route('greenhouses.show', $greenhouse))->assertOk()
            ->assertSee('09123456789')->assertSee('نشانی نمونه');
        $this->getJson(route('dashboard', ['q' => '09123456789']))->assertOk()->assertJsonFragment(['id' => $greenhouse->id]);
        $this->actingAs($expert);
        $this->get(route('greenhouses.complete', $greenhouse))->assertForbidden();
    }

    public function test_senior_can_create_the_owner_and_greenhouse_together(): void
    {
        $this->withoutVite();
        $senior = $this->account(Role::SuperAdmin);
        $province = CatalogItem::create(['type' => 'province', 'slug' => 'owner-province', 'label_fa' => 'استان نمونه', 'status' => 'approved']);
        $city = CatalogItem::create(['type' => 'city', 'slug' => 'owner-city', 'label_fa' => 'شهر نمونه', 'parent_id' => $province->id, 'status' => 'approved']);
        Customer::create(['full_name' => 'مالک موجود', 'mobile' => '09123456789']);

        $form = Livewire::actingAs($senior)->test(CreateGreenhouse::class)
            ->set('province_id', (string) $province->id)->set('city', (string) $city->id)->set('name', 'گلخانه با مالک')
            ->set('includeCustomer', true)->set('customer.full_name', 'مالک جدید')->set('customer.mobile', '09123456789');
        $form->call('save')->assertHasErrors('customer.mobile');
        $this->assertDatabaseMissing('greenhouses', ['name' => 'گلخانه با مالک']);
        $this->assertDatabaseMissing('customers', ['full_name' => 'مالک جدید']);

        $form->set('customer.mobile', '۰۹۱۲۳۴۵۶۷۸۰')->call('save')->assertHasNoErrors();
        $customer = Customer::where('full_name', 'مالک جدید')->sole();
        $this->assertDatabaseHas('greenhouses', ['name' => 'گلخانه با مالک', 'customer_id' => $customer->id]);
        $this->assertSame('09123456780', $customer->mobile);
    }

    public function test_lab_permission_exposes_measurements_only_inside_authorized_greenhouses(): void
    {
        $expert = $this->account(Role::Expert);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه مطالعه']);
        $expert->assignedGreenhouses()->attach($greenhouse);
        $crop = CatalogItem::create(['type' => 'crop', 'slug' => 'test-crop', 'label_fa' => 'محصول نمونه', 'status' => 'approved']);
        $substrate = CatalogItem::create(['type' => 'substrate', 'slug' => 'soil', 'label_fa' => 'خاک', 'status' => 'approved']);
        $cycle = CultivationCycle::create([
            'greenhouse_id' => $greenhouse->id, 'crop_id' => $crop->id, 'substrate_id' => $substrate->id,
            'planting_date' => now()->toDateString(), 'status' => 'growing',
        ]);
        $cycle->forceFill(['substrate_details' => ['fields' => ['ph' => 6.91, 'measurement_method' => 'laboratory']]])->save();
        $this->withoutVite();

        $this->actingAs($expert)->get(route('greenhouses.cultivation', $greenhouse))->assertOk()->assertDontSee('6.91');
        $expert->forceFill(['workspace_permissions' => [WorkspacePermission::ViewLabResults->value]])->save();
        $this->actingAs($expert->fresh())->get(route('greenhouses.cultivation', $greenhouse))->assertOk()->assertSee('6.91');

        $expert->assignedGreenhouses()->detach($greenhouse);
        $this->actingAs($expert->fresh())->get(route('greenhouses.cultivation', $greenhouse))->assertNotFound();
    }

    private function account(Role $role): User
    {
        $this->seed(RoleSeeder::class);
        $account = User::factory()->create();
        $account->assignRole($role->value);

        return $account;
    }
}
