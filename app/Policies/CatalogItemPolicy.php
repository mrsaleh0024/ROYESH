<?php

namespace App\Policies;

use App\Models\CatalogItem;
use App\Models\User;

class CatalogItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUseWorkspace();
    }

    public function view(User $user, CatalogItem $item): bool
    {
        return $this->viewAny($user) && ($item->status === 'approved' || ($item->status === 'pending' && $user->id === $item->created_by));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, CatalogItem $item): bool
    {
        return $user->isSeniorExpert();
    }

    public function approve(User $user, CatalogItem $item): bool
    {
        return $this->update($user, $item);
    }

    public function merge(User $user, CatalogItem $item): bool
    {
        return $this->update($user, $item);
    }

    public function reject(User $user, CatalogItem $item): bool
    {
        return $this->update($user, $item);
    }
}
