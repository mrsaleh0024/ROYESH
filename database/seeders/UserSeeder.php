<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role as RoleModel;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSuperAdmin();

    }

    /**
     * The first super admin comes from .env (SUPER_ADMIN_*), never from a
     * hard-coded password. Skipped when the variables are not set.
     */
    private function seedSuperAdmin(): void
    {
        if (User::role(RoleModel::findOrCreate(Role::SuperAdmin->value, 'web'))->exists()) {
            return;
        }

        $mobile = config('auth.senior_expert_mobile');
        $password = env('SUPER_ADMIN_PASSWORD');

        if (! $mobile || ! $password) {
            $this->command?->warn('SUPER_ADMIN_MOBILE / SUPER_ADMIN_PASSWORD not set: no super admin created.');

            return;
        }

        $this->makeUser($mobile, env('SUPER_ADMIN_NAME', 'مدیر ارشد سیستم'), $password, Role::SuperAdmin);
    }

    private function makeUser(string $mobile, string $name, string $password, Role $role): void
    {
        $user = User::firstOrNew(['mobile' => $mobile]);
        $user->fill(['name' => $name, 'password' => $password]);
        $user->forceFill([
            'mobile_verified_at' => $user->mobile_verified_at ?? now(),
            'status' => UserStatus::Active,
        ])->save();

        $user->syncRoles([$role->value]);
    }
}
