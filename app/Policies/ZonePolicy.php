<?php

namespace App\Policies;

use App\Enums\WorkspacePermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ZonePolicy extends DomainPolicy
{
    public function update(User $user, Model $model): bool
    {
        return $this->admin($user)
            || ($user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse) && $this->view($user, $model));
    }
}
