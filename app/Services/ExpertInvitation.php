<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpertInvitation
{
    public function issue(User $expert, User $senior): string
    {
        return DB::transaction(function () use ($expert, $senior): string {
            $expert = User::lockForUpdate()->findOrFail($expert->id);
            abort_unless($senior->isSeniorExpert() && ! $expert->hasRole(Role::SuperAdmin->value)
                && in_array($expert->status, [UserStatus::Pending, UserStatus::Inactive], true), 403);
            $logger = app(ActivityLogger::class);
            if ($expert->invitation_hash) {
                $logger->log($expert, 'invitation_revoked', actor: $senior);
            }

            $token = Str::random(64);
            $expert->syncRoles([Role::Expert->value]);
            $expert->forceFill([
                'status' => UserStatus::Pending,
                'invitation_hash' => hash('sha256', $token),
                'invitation_expires_at' => now()->addDays(2),
            ])->save();
            $logger->log($expert, 'invitation_created', actor: $senior);

            return route('invitations.show', ['token' => $token]);
        });
    }

    public function revoke(User $expert, User $senior): void
    {
        DB::transaction(function () use ($expert, $senior): void {
            $expert = User::lockForUpdate()->findOrFail($expert->id);
            abort_unless($senior->isSeniorExpert() && ! $expert->hasRole(Role::SuperAdmin->value) && $expert->status === UserStatus::Pending, 403);

            $expert->forceFill([
                'status' => UserStatus::Inactive,
                'invitation_hash' => null,
                'invitation_expires_at' => null,
            ])->save();
            app(ActivityLogger::class)->log($expert, 'invitation_revoked', actor: $senior);
        });
    }

    public function open(string $token): void
    {
        DB::transaction(function () use ($token): void {
            $expert = $this->pendingAccount($token);
            app(ActivityLogger::class)->log($expert, 'invitation_opened');
        });
    }

    public function accept(string $token, string $password): void
    {
        DB::transaction(function () use ($token, $password): void {
            $expert = $this->pendingAccount($token);
            $expert->forceFill([
                'status' => UserStatus::Active,
                'password' => $password,
                'remember_token' => null,
                'invitation_hash' => null,
                'invitation_expires_at' => null,
            ])->save();
            $expert->forgetSessions();
            app(ActivityLogger::class)->log($expert, 'invitation_accepted', actor: $expert);
        });
    }

    private function pendingAccount(string $token): User
    {
        $expert = User::where('invitation_hash', hash('sha256', $token))
            ->where('status', UserStatus::Pending->value)
            ->where('invitation_expires_at', '>', now())
            ->lockForUpdate()
            ->first();

        abort_unless($expert?->hasRole(Role::Expert->value) && ! $expert->hasRole(Role::SuperAdmin->value), 404);

        return $expert;
    }
}
