<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Mobile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(fn () => $this->createSeniorExpert());
    }

    private function createSeniorExpert(): void
    {
        if (User::withTrashed()->role(Role::SuperAdmin->value)->exists()) {
            return;
        }

        $mobile = Mobile::normalize(config('auth.senior_expert_mobile'));
        $password = config('auth.senior_expert_password');

        if (! $mobile || ! $password) {
            $this->command?->warn('SUPER_ADMIN_MOBILE / SUPER_ADMIN_PASSWORD not set: no super admin created.');

            return;
        }

        if (! Mobile::isValid($mobile) || mb_strlen($password) < 8 || strlen($password) > 72) {
            throw new \LogicException('Configure a valid SUPER_ADMIN_MOBILE and SUPER_ADMIN_PASSWORD.');
        }

        if (User::withTrashed()->where('mobile', $mobile)->exists()) {
            throw new \LogicException('SUPER_ADMIN_MOBILE already belongs to an existing account.');
        }

        $user = new User(['name' => config('auth.senior_expert_name'), 'mobile' => $mobile, 'password' => $password]);
        $user->forceFill([
            'mobile_verified_at' => now(),
            'status' => UserStatus::Active,
        ])->save();

        $user->assignRole(Role::SuperAdmin->value);
    }
}
