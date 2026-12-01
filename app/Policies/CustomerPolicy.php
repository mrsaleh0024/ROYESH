<?php

namespace App\Policies;

use App\Enums\WorkspacePermission;
use App\Models\User;

class CustomerPolicy extends DomainPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::ViewContact);
    }
}
