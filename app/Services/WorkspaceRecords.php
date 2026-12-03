<?php

namespace App\Services;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\User;
use App\Support\Mobile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WorkspaceRecords
{
    public function createCustomer(User $actor, array $input): Customer
    {
        Gate::forUser($actor)->authorize('create', Customer::class);
        $customer = new Customer;
        $customer->fill($this->customerData($actor, $input, $customer))->save();

        return $customer;
    }

    public function customerData(User $actor, array $input, Customer $customer): array
    {
        if (is_string($input['mobile'] ?? null)) {
            $input['mobile'] = Mobile::normalize($input['mobile']);
        }

        return Validator::make($input, [
            'full_name' => ['required', 'string', 'max:150'],
            'mobile' => [Rule::requiredIf(! $customer->exists || filled($customer->mobile)), 'nullable', 'regex:/^09[0-9]{9}$/', Rule::unique(Customer::class)->ignore($customer->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:5000'],
            ...($actor->hasWorkspacePermission(WorkspacePermission::ViewInternalNotes)
                ? ['notes' => ['nullable', 'string', 'max:10000']]
                : []),
        ])->validate();
    }

    public function createGreenhouse(User $actor, array $input, ?Customer $owner = null): Greenhouse
    {
        Gate::forUser($actor)->authorize('create', Greenhouse::class);
        if ($owner) {
            Gate::forUser($actor)->authorize('view', $owner);
            abort_unless($actor->isSeniorExpert(), 403);
        }
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'province_id' => ['required', 'integer', Rule::exists('catalog_items', 'id')->where('type', 'province')->where('status', 'approved')],
            'city_id' => ['required', 'integer', Rule::exists('catalog_items', 'id')->where('type', 'city')->where('status', 'approved')->where('parent_id', $input['province_id'] ?? null)],
            'contact_mobile' => ['nullable', 'regex:/^09[0-9]{9}$/'],
            'address' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $data, $owner): Greenhouse {
            $record = Greenhouse::create([
                ...$data, 'status' => 'active', 'responsible_expert_id' => $actor->id, 'customer_id' => $owner?->id,
            ]);
            if (! $actor->isSeniorExpert()) {
                $actor->assignedGreenhouses()->attach($record);
                app(ActivityLogger::class)->log($record, 'greenhouse_assigned', description: (string) $actor->id, actor: $actor);
            }

            return $record;
        }, 3);
    }

    public function recordEvent(User $actor, Greenhouse $greenhouse, string $title, Carbon $scheduledAt): GreenhouseSchedule
    {
        Gate::forUser($actor)->authorize('view', $greenhouse);
        abort_unless($actor->hasWorkspacePermission(WorkspacePermission::ViewVisits)
            && $actor->hasWorkspacePermission(WorkspacePermission::RecordVisits), 403);
        Validator::make(['title' => $title, 'scheduled_at' => $scheduledAt], [
            'title' => ['required', 'string', 'max:120'],
            'scheduled_at' => ['required', 'date', 'after_or_equal:now'],
        ])->validate();

        return DB::transaction(function () use ($actor, $greenhouse, $title, $scheduledAt): GreenhouseSchedule {
            $event = $greenhouse->schedules()->create([
                'actor_id' => $actor->id, 'kind' => 'event', 'status' => 'recorded',
                'title' => $title, 'scheduled_at' => $scheduledAt->copy()->utc(),
            ]);
            app(ActivityLogger::class)->log($greenhouse, 'greenhouse_event_recorded', actor: $actor);

            return $event;
        }, 3);
    }
}
