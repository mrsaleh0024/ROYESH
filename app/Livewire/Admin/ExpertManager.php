<?php

namespace App\Livewire\Admin;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ExpertInvitation;
use App\Support\Mobile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('مدیریت کارشناسان')]
class ExpertManager extends Component
{
    use WithPagination;

    public string $name = '';

    public string $mobile = '';

    public string $greenhouseCode = '';

    public array $permissions = [];

    #[Locked]
    public ?int $expertId = null;

    #[Locked]
    public ?string $invitationUrl = null;

    public function selectExpert(int $id): void
    {
        $expert = $this->expert($id);
        $this->expertId = $expert->id;
        $this->permissions = $expert->workspace_permissions ?? [];
        $this->reset('invitationUrl', 'greenhouseCode');
        $this->resetPage('assignments');
        $this->resetValidation();
        $this->dispatch('expert-selected');
    }

    public function invite(ExpertInvitation $invitations): void
    {
        $senior = $this->senior();
        $this->mobile = Mobile::normalize($this->mobile);
        $this->name = trim($this->name);
        $fields = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:/^09\d{9}$/', Rule::unique('users', 'mobile')],
        ], [
            'name.required' => 'نام کارشناس را وارد کنید.',
            'name.max' => 'نام بیش از حد بلند است.',
            'mobile.required' => 'شماره موبایل را وارد کنید.',
            'mobile.regex' => 'شماره موبایل معتبر نیست.',
            'mobile.unique' => 'این شماره از قبل ثبت شده است. حساب را از فهرست انتخاب کنید.',
        ]);

        try {
            [$expert, $url] = DB::transaction(function () use ($fields, $senior, $invitations): array {
                $expert = User::create($fields);

                return [$expert, $invitations->issue($expert, $senior)];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::withTrashed()->where('mobile', $this->mobile)->exists()) {
                throw $exception;
            }
            $this->addError('mobile', 'این شماره از قبل ثبت شده است.');

            return;
        }
        $this->selectExpert($expert->id);
        $this->invitationUrl = $url;
        $this->reset('name', 'mobile');
        $this->dispatch('invitation-ready');
    }

    public function issueInvitation(ExpertInvitation $invitations): void
    {
        $this->invitationUrl = $invitations->issue($this->expert($this->expertId), $this->senior());
        $this->dispatch('invitation-ready');
    }

    public function revokeInvitation(ExpertInvitation $invitations): void
    {
        $invitations->revoke($this->expert($this->expertId), $this->senior());
        $this->reset('invitationUrl');
    }

    public function savePermissions(): void
    {
        $this->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(WorkspacePermission::class)],
        ], ['permissions.*' => 'مجوز انتخاب‌شده معتبر نیست.']);

        DB::transaction(function (): void {
            $senior = $this->senior();
            $expert = $this->expert($this->expertId, lock: true);
            $before = $expert->workspace_permissions ?? [];
            $after = $this->permissions;
            sort($before);
            sort($after);
            if ($before !== $after) {
                $expert->forceFill(['workspace_permissions' => $after])->save();
                app(ActivityLogger::class)->log($expert, 'permissions_changed', description: json_encode([
                    'before' => $before, 'after' => $after,
                ], JSON_THROW_ON_ERROR), actor: $senior);
            }
        });
        session()->flash('workspace_status', 'دسترسی‌ها ذخیره شدند.');
    }

    public function assign(): void
    {
        $code = strtoupper(trim($this->greenhouseCode));
        $greenhouse = Greenhouse::where('greenhouse_code', $code)->first();
        if (! $greenhouse) {
            $this->addError('greenhouseCode', 'گلخانه‌ای با این کد پیدا نشد.');

            return;
        }

        DB::transaction(function () use ($greenhouse): void {
            $expert = $this->expert($this->expertId, lock: true);
            if ($expert->assignedGreenhouses()->syncWithoutDetaching([$greenhouse->id])['attached'] !== []) {
                app(ActivityLogger::class)->log($greenhouse, 'greenhouse_assigned', description: (string) $expert->id, actor: $this->senior());
            }
        });
        $this->reset('greenhouseCode');
        $this->resetValidation('greenhouseCode');
    }

    public function unassign(int $greenhouseId): void
    {
        DB::transaction(function () use ($greenhouseId): void {
            $expert = $this->expert($this->expertId, lock: true);
            $greenhouse = $expert->assignedGreenhouses()->findOrFail($greenhouseId);
            if ($expert->assignedGreenhouses()->detach($greenhouseId)) {
                app(ActivityLogger::class)->log($greenhouse, 'greenhouse_unassigned', description: (string) $expert->id, actor: $this->senior());
            }
        });
    }

    private function senior(): User
    {
        $user = auth()->user();
        abort_unless($user?->isSeniorExpert(), 403);

        return $user;
    }

    private function expert(?int $id, bool $lock = false): User
    {
        $this->senior();
        $query = User::whereDoesntHave('roles', fn ($role) => $role->where('name', Role::SuperAdmin->value));
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    public function render()
    {
        $this->senior();
        $selected = $this->expertId ? $this->expert($this->expertId) : null;

        return view('livewire.admin.expert-manager', [
            'experts' => User::whereDoesntHave('roles', fn ($role) => $role->where('name', Role::SuperAdmin->value))
                ->select('id', 'name', 'mobile', 'status')->orderBy('name')->orderBy('id')->paginate(12),
            'selected' => $selected,
            'assignments' => $selected?->assignedGreenhouses()->orderBy('greenhouses.id')->paginate(12, ['greenhouses.id', 'greenhouses.name', 'greenhouses.greenhouse_code'], 'assignments'),
            'permissionOptions' => WorkspacePermission::cases(),
        ]);
    }
}
