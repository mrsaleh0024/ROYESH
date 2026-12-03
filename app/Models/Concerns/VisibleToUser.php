<?php

namespace App\Models\Concerns;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait VisibleToUser
{
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->canUseWorkspace()) {
            return $query->whereRaw('1 = 0');
        }

        $assigned = $user->hasWorkspacePermission(WorkspacePermission::AllGreenhouses) ? null
            : DB::table('greenhouse_user')->where('user_id', $user->id)->select('greenhouse_id');

        if ($this->getTable() === 'greenhouses') {
            return $assigned === null ? $query : $query->whereIn('greenhouses.id', $assigned);
        }

        $greenhouses = Greenhouse::query()->select('greenhouses.id');
        if ($assigned !== null) {
            $greenhouses->whereIn('greenhouses.id', $assigned);
        }

        return match ($this->getTable()) {
            'zones', 'cultivation_cycles', 'activities' => $query->whereIn($this->qualifyColumn('greenhouse_id'), $greenhouses),
            'customers' => $user->hasWorkspacePermission(WorkspacePermission::ViewContact)
                ? ($user->isSeniorExpert() ? $query : $query->where(fn (Builder $customers) => $customers
                    ->whereIn('customers.id', (clone $greenhouses)->select('greenhouses.customer_id'))
                    ->orWhereIn('customers.id', DB::table('customer_greenhouse')->select('customer_id')->whereIn('greenhouse_id', $greenhouses))))
                : $query->whereRaw('1 = 0'),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
