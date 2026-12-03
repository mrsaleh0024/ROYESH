<?php

namespace App\Policies;

use App\Enums\WorkspacePermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class GreenhousePolicy extends DomainPolicy
{
    public function create(User $user): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::CreateGreenhouse);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse) && $this->view($user, $model);
    }

    public function archive(User $user, Model $model): bool
    {
        return $this->admin($user);
    }

    public function manageZones(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function manageOwners(User $user, Model $model): bool
    {
        return $this->admin($user) && $this->view($user, $model);
    }

    public function manageCycles(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function viewContact(User $user, Model $model): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::ViewContact) && $this->view($user, $model);
    }

    public function viewInternalNotes(User $user, Model $model): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::ViewInternalNotes) && $this->view($user, $model);
    }

    public function viewLabResults(User $user, Model $model): bool
    {
        return $user->hasWorkspacePermission(WorkspacePermission::ViewLabResults) && $this->view($user, $model);
    }
}
