<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class SeniorBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_creates_the_configured_senior_once(): void
    {
        $this->seed(RoleSeeder::class);
        config(['auth.senior_expert_mobile' => '+98 912 345 6789', 'auth.senior_expert_password' => 'StrongPassword1']);

        $this->seed(UserSeeder::class);
        config(['auth.senior_expert_password' => 'AnotherPassword2']);
        $this->seed(UserSeeder::class);

        $senior = User::sole();
        $this->assertSame('09123456789', $senior->mobile);
        $this->assertTrue($senior->isSeniorExpert());
        $this->assertTrue(Hash::check('StrongPassword1', $senior->password));
    }

    public function test_bootstrap_rejects_a_mobile_already_owned_by_another_account(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create(['mobile' => '09123456789', 'password' => 'OriginalPassword1']);
        config(['auth.senior_expert_mobile' => $expert->mobile, 'auth.senior_expert_password' => 'DifferentPassword1']);

        try {
            $this->seed(UserSeeder::class);
            $this->fail('Bootstrap should reject an existing account.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('already belongs', $exception->getMessage());
        }

        $this->assertTrue($expert->fresh()->hasRole(Role::Expert->value));
        $this->assertFalse($expert->fresh()->isSeniorExpert());
        $this->assertTrue(Hash::check('OriginalPassword1', $expert->fresh()->password));
    }
}
