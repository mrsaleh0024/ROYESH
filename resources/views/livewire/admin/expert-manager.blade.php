<div class="mx-auto w-full min-w-0 space-y-5 px-4 py-6 sm:px-6" dir="rtl" x-data
     x-on:expert-selected.window="$nextTick(() => $refs.permissions?.focus())"
     x-on:expert-deleted.window="$nextTick(() => $refs.accounts?.focus())"
     x-on:invitation-ready.window="$nextTick(() => $refs.invitation?.focus())">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">مدیریت کارشناسان</h1>
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 text-sm font-semibold text-gray-700">
            <x-line-icon name="arrow-left" /> داشبورد
        </a>
    </header>

    <details class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5" x-on:invitation-ready.window="$el.open = false">
        <summary class="cursor-pointer rounded-lg py-2 font-bold text-green-800">دعوت کارشناس جدید</summary>
        <form wire:submit="invite" class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-auth.input label="نام کارشناس" name="name" wire:model="name" required />
            <x-auth.input label="شماره موبایل" name="mobile" type="tel" wire:model="mobile" ltr inputmode="numeric" required />
            <button wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-green-700 px-4 py-3 text-sm font-semibold text-white sm:justify-self-start">ساخت لینک دعوت</button>
        </form>
    </details>

    @if ($invitationUrl)
        <section class="rounded-2xl bg-green-50 p-4" aria-labelledby="link-heading">
            <h2 id="link-heading" class="font-bold">لینک یک‌بارمصرف دعوت</h2>
            <p class="mt-1 text-sm">لینک تا ۴۸ ساعت معتبر است. آن را برای کارشناس بفرستید.</p>
            <input readonly value="{{ $invitationUrl }}" dir="ltr" aria-labelledby="link-heading" class="mt-3 w-full rounded-xl border-gray-300 text-sm" x-ref="invitation" x-on:focus="$el.select()">
        </section>
    @endif

    <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="experts-heading">
        <h2 id="experts-heading" class="text-lg font-bold" tabindex="-1" x-ref="accounts">حساب‌های کارشناسان <span class="ms-2 text-sm font-medium text-gray-600">{{ $experts->total() }}</span></h2>
        <ul class="mt-3 divide-y divide-gray-100">
            @forelse ($experts as $expert)
                <li wire:key="expert-{{ $expert->id }}">
                    <button type="button" wire:click="selectExpert({{ $expert->id }})" @class(['flex min-h-12 w-full flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-3 text-start hover:bg-green-50', 'bg-green-50' => $expertId === $expert->id]) aria-pressed="{{ $expertId === $expert->id ? 'true' : 'false' }}">
                        <span class="min-w-0 flex-1 break-words"><strong class="block">{{ $expert->name }}</strong><bdi class="text-sm text-gray-600">{{ $expert->mobile }}</bdi></span>
                        <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-green-100 text-green-900' => $expert->isActive(), 'bg-red-100 text-red-900' => $expert->status === \App\Enums\UserStatus::Suspended, 'bg-amber-100 text-amber-900' => $expert->status === \App\Enums\UserStatus::Pending, 'bg-gray-100 text-gray-700' => $expert->status === \App\Enums\UserStatus::Inactive])>{{ $expert->status->label() }}</span>
                    </button>
                </li>
            @empty
                <li class="py-3 text-sm text-gray-600">هنوز حساب کارشناسی ثبت نشده است.</li>
            @endforelse
        </ul>
        {{ $experts->links() }}
    </section>

    @if (session('workspace_status'))
        <div role="status" wire:key="expert-toast-{{ now()->format('Uu') }}" x-data="{ visible: true }" x-init="setTimeout(() => visible = false, 3800)" x-show="visible" x-transition.opacity
             class="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-md items-center gap-3 rounded-xl bg-green-800 p-4 text-sm font-semibold text-white shadow-lg">
            <svg class="h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path class="visit-success-check" pathLength="1" d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" /></svg>
            {{ session('workspace_status') }}
        </div>
    @endif

    @if ($selected)
        <section class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="permissions-heading" wire:key="selected-{{ $selected->id }}" tabindex="-1" x-ref="permissions">
            <h2 id="permissions-heading" class="text-lg font-bold">{{ $selected->name }}</h2>
            <p class="mt-1 text-sm text-gray-600">وضعیت حساب • {{ $selected->status->label() }}</p>
            <div class="my-4 flex flex-wrap gap-2 border-b border-gray-200 pb-4">
                @if ($selected->status === \App\Enums\UserStatus::Suspended)
                    <button type="button" wire:click="reactivateExpert" wire:loading.attr="disabled" class="min-h-11 rounded-xl border border-green-300 bg-green-50 px-4 text-sm font-semibold text-green-900">رفع مسدودی</button>
                @else
                    <button type="button" x-data @click="if (await $confirmAction('با مسدود شدن دسترسی، نشست‌های کارشناس بسته می‌شوند و لینک دعوت او از کار می‌افتد.', 'مسدود کردن دسترسی', true)) $wire.suspendExpert()" wire:loading.attr="disabled" class="min-h-11 rounded-xl border border-amber-300 bg-amber-50 px-4 text-sm font-semibold text-amber-900">مسدود کردن دسترسی</button>
                @endif
                <button type="button" x-data @click="if (await $confirmAction('حساب کارشناس حذف می‌شود. سوابق کاری او باقی می‌ماند.', 'حذف حساب', true)) $wire.deleteExpert()" wire:loading.attr="disabled" class="min-h-11 rounded-xl border border-red-300 px-4 text-sm font-semibold text-red-800 hover:bg-red-50">حذف حساب</button>
            </div>
            <h3 class="font-bold">مجوزهای دسترسی</h3>
            <p class="mt-2 text-sm text-gray-600">بدون مجوز مشاهده همه گلخانه‌ها، دسترسی به پرونده‌های ارجاع‌شده محدود است.</p>
            <form wire:submit="savePermissions" class="mt-4 space-y-3">
                @foreach (['پرونده‌های گلخانه' => array_diff_key(array_column($permissionOptions, null, 'value'), array_column([...\App\Enums\WorkspacePermission::visits(), ...\App\Enums\WorkspacePermission::reports()], null, 'value')), 'بازدید، مشکل و اقدام' => \App\Enums\WorkspacePermission::visits(), 'گزارش تخصصی' => \App\Enums\WorkspacePermission::reports()] as $label => $group)
                    <fieldset class="rounded-xl border border-gray-200 p-2 sm:p-3">
                        <legend class="px-2 text-sm font-bold text-gray-800">{{ $label }}</legend>
                        @if ($label === 'بازدید، مشکل و اقدام')
                            <p class="px-2 pb-2 text-xs leading-5 text-gray-600">برای ورود به بخش بازدیدها، مجوز مشاهده بازدیدها و تحلیل‌ها را فعال کنید.</p>
                        @endif
                        @foreach ($group as $permission)
                            <label class="flex min-h-11 items-center gap-3 rounded-lg px-2 text-sm hover:bg-green-50"><input type="checkbox" wire:model="permissions" value="{{ $permission->value }}" class="rounded border-gray-300 text-green-700"> {{ $permission->label() }}</label>
                        @endforeach
                    </fieldset>
                @endforeach
                @error('permissions.*') <p data-field-error="permissions.*" role="alert" class="text-sm text-red-700">{{ $message }}</p> @enderror
                <button wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-green-700 px-4 py-3 text-sm font-semibold text-white">ذخیره دسترسی‌ها</button>
            </form>

            @if (! $selected->isActive() && $selected->status !== \App\Enums\UserStatus::Suspended)
                <div class="mt-5 flex flex-wrap justify-end gap-3 border-t border-gray-200 pt-4">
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
