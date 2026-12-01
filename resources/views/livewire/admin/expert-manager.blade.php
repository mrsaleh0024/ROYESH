<div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6" dir="rtl" x-data
     x-on:expert-selected.window="$nextTick(() => $refs.permissions?.focus())"
     x-on:invitation-ready.window="$nextTick(() => $refs.invitation?.focus())">
    <h1 class="text-2xl font-bold text-gray-900">مدیریت کارشناسان</h1>

    <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="invite-heading">
        <h2 id="invite-heading" class="text-lg font-bold">دعوت کارشناس</h2>
        <form wire:submit="invite" class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-auth.input label="نام کارشناس" name="name" wire:model="name" required />
            <x-auth.input label="شماره موبایل" name="mobile" type="tel" wire:model="mobile" ltr inputmode="numeric" required />
            <button wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-green-700 px-4 py-3 text-sm font-semibold text-white sm:justify-self-start">ساخت لینک دعوت</button>
        </form>
    </section>

    @if ($invitationUrl)
        <section class="rounded-2xl bg-green-50 p-4" aria-labelledby="link-heading">
            <h2 id="link-heading" class="font-bold">لینک یک‌بارمصرف دعوت</h2>
            <p class="mt-1 text-sm">لینک تا ۴۸ ساعت معتبر است. آن را برای کارشناس بفرستید.</p>
            <input readonly value="{{ $invitationUrl }}" dir="ltr" aria-labelledby="link-heading" class="mt-3 w-full rounded-xl border-gray-300 text-sm" x-ref="invitation" x-on:focus="$el.select()">
        </section>
    @endif

    <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="experts-heading">
        <h2 id="experts-heading" class="text-lg font-bold">حساب‌ها</h2>
        <ul class="mt-3 divide-y divide-gray-100">
            @forelse ($experts as $expert)
                <li wire:key="expert-{{ $expert->id }}">
                    <button type="button" wire:click="selectExpert({{ $expert->id }})" @class(['flex min-h-12 w-full flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-3 text-start hover:bg-green-50', 'bg-green-50' => $expertId === $expert->id]) aria-pressed="{{ $expertId === $expert->id ? 'true' : 'false' }}">
                        <span><strong>{{ $expert->name }}</strong> <span dir="ltr" class="text-sm text-gray-600">{{ $expert->mobile }}</span></span>
                        <span class="text-sm text-gray-700">{{ $expert->status->label() }}</span>
                    </button>
                </li>
            @empty
                <li class="py-3 text-sm text-gray-600">هنوز حساب کارشناسی ثبت نشده است.</li>
            @endforelse
        </ul>
        {{ $experts->links() }}
    </section>

    @if ($selected)
        <section class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="permissions-heading" wire:key="selected-{{ $selected->id }}" tabindex="-1" x-ref="permissions">
            <h2 id="permissions-heading" class="text-lg font-bold">دسترسی‌های {{ $selected->name }}</h2>
            <p class="mt-2 text-sm text-gray-600">بدون مجوز مشاهده همه گلخانه‌ها، دسترسی به پرونده‌های ارجاع‌شده محدود است.</p>
            <form wire:submit="savePermissions" class="mt-4 space-y-3">
                @foreach ($permissionOptions as $permission)
                    <label class="flex min-h-11 items-center gap-3 rounded-lg px-2 hover:bg-gray-50"><input type="checkbox" wire:model="permissions" value="{{ $permission->value }}" class="rounded border-gray-300 text-green-700"> {{ $permission->label() }}</label>
                @endforeach
                @error('permissions.*') <p role="alert" class="text-sm text-red-700">{{ $message }}</p> @enderror
                @if (session('workspace_status')) <p role="status" class="text-sm text-green-800">{{ session('workspace_status') }}</p> @endif
                <button wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-green-700 px-4 py-3 text-sm font-semibold text-white">ذخیره دسترسی‌ها</button>
            </form>

            @if (! $selected->isActive())
                <div class="mt-5 flex flex-wrap gap-3 border-t border-gray-200 pt-4">
                    <button type="button" wire:click="issueInvitation" wire:loading.attr="disabled" class="min-h-11 rounded-xl border px-4 text-sm font-semibold text-green-800">ساخت لینک جدید</button>
                    @if ($selected->invitation_hash)
                        <button type="button" wire:click="revokeInvitation" wire:loading.attr="disabled" class="min-h-11 rounded-xl border px-4 text-sm font-semibold text-red-700">لغو لینک دعوت</button>
                    @endif
                </div>
            @endif
        </section>

        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="assignments-heading">
            <h2 id="assignments-heading" class="text-lg font-bold">گلخانه‌های ارجاع‌شده به {{ $selected->name }}</h2>
            <form wire:submit="assign" class="mt-4 flex flex-wrap items-end gap-3">
                <div class="min-w-40 flex-1"><x-auth.input label="کد گلخانه" name="greenhouseCode" wire:model="greenhouseCode" ltr required /></div>
                <button wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white">ارجاع گلخانه</button>
            </form>
            <ul class="mt-4 divide-y divide-gray-100">
                @forelse ($assignments as $greenhouse)
                    <li wire:key="assignment-{{ $greenhouse->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ $greenhouse->name }} <bdi class="text-sm text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi></span>
                        <button type="button" wire:click="unassign({{ $greenhouse->id }})" wire:loading.attr="disabled" class="min-h-11 rounded-lg px-3 text-sm text-red-700 hover:bg-red-50">لغو ارجاع</button>
                    </li>
                @empty
                    <li class="py-2 text-sm text-gray-600">هنوز گلخانه‌ای ارجاع نشده است.</li>
                @endforelse
            </ul>
            {{ $assignments->links() }}
        </section>
    @endif
</div>
