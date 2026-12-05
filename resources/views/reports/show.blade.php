<x-app-layout>
    @include('reports.document-styles')
    @php
        $permissions = \App\Enums\WorkspacePermission::class;
        $actor = auth()->user();
        $arguments = [$greenhouse, $report];
        $latestFinal = $versions->first(fn ($item) => $item->finalized_at);
        $button = 'inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-3 text-sm font-semibold text-green-900 hover:bg-green-50';
        $assetUrl = fn ($key) => route('reports.asset', [$greenhouse, $report, $version->number, $key]);
    @endphp
    <div data-error-scope class="mx-auto w-full min-w-0 space-y-4 px-4 py-6 sm:px-6">
        <a href="{{ route('reports.index', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">گزارش‌های {{ $greenhouse->name }}</a>
        @include('reports.feedback')
        <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold">گزارش <bdi>{{ $report->number }}</bdi></h1>
                <span class="rounded-full bg-green-50 px-3 py-1 text-sm font-semibold text-green-900">{{ $version->finalized_at ? 'نهایی' : 'پیش‌نویس' }}</span>
            </div>
            @if ($versions->count() > 1)
                <nav class="flex flex-wrap gap-2" aria-label="نسخه‌های گزارش">
                    @foreach ($versions as $item)
                        <a href="{{ route('reports.show', ['greenhouse' => $greenhouse, 'report' => $report, 'version' => $item->number]) }}" @if ($item->id === $version->id) aria-current="page" @endif class="{{ $button }} aria-[current=page]:border-green-700 aria-[current=page]:bg-green-50">نسخه {{ $item->number }}{{ $item->finalized_at ? '' : ' · پیش‌نویس' }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="flex flex-wrap justify-start gap-2">
                @if (!$version->finalized_at && !$greenhouse->trashed())
                    @if ($actor->hasWorkspacePermission($permissions::WriteReports))
                        <a href="{{ route('reports.edit', $arguments) }}" class="{{ $button }}">ویرایش پیش‌نویس</a>
                    @endif
                    @if ($actor->hasWorkspacePermission($permissions::FinalizeReports))
                        <form method="POST" action="{{ route('reports.finalize', $arguments) }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $version->number }}">
                            <button class="workspace-button">نهایی‌سازی گزارش</button>
                        </form>
                    @endif
                @elseif (!$greenhouse->trashed() && $version->id === $versions->first()->id && $actor->hasWorkspacePermission($permissions::WriteReports))
                    <form method="POST" action="{{ route('reports.revise', $arguments) }}">
                        @csrf
                        <button class="{{ $button }}">ساخت نسخه اصلاحی</button>
                    </form>
                @endif
            </div>
        </section>

        @if ($version->finalized_at && $actor->hasWorkspacePermission($permissions::ShareReports))
            <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5" aria-labelledby="report-delivery">
                <h2 id="report-delivery" class="font-bold">اشتراک‌گذاری با مالکان</h2>
                @foreach ($links as $link)
                    <div class="grid gap-3 rounded-xl border border-gray-200 p-3" x-data="{ copied: '' }">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <strong>{{ $owners->get($link->recipient_id)['name'] ?? ($link->recipient_id ? 'مالک قبلی' : 'گیرنده پرونده') }}</strong>
                        @if ($link->expires_at)
                            <span class="text-xs text-gray-600">انقضا {{ \App\Support\JalaliDate::fromGregorian($link->expires_at->copy()->setTimezone('Asia/Tehran')) }} <bdi>{{ $link->expires_at->copy()->setTimezone('Asia/Tehran')->format('H:i') }}</bdi></span>
                        @endif
                    </div>
                    @if ($link->recipient_id === null)
                        <p class="text-sm text-gray-700">کلید مشاهده همراه پیامک ثبت می‌شود.</p>
                    @endif
                    <div class="space-y-1">
                        <label for="report-public-url-{{ $link->id }}" class="sr-only">نشانی لینک گزارش</label>
                        <div class="flex gap-2">
                            <button type="button" class="{{ $button }} shrink-0" @click="try { await navigator.clipboard.writeText($refs.url.value); copied = 'لینک کپی شد.' } catch { $refs.url.select(); copied = 'لینک انتخاب شد. آن را کپی کنید.' }">کپی لینک</button>
                            <input x-ref="url" id="report-public-url-{{ $link->id }}" type="text" value="{{ $link->publicUrl() }}" readonly dir="ltr" class="block w-full min-w-0 rounded-xl border-gray-300 bg-gray-50 px-3 py-2 text-left text-sm text-gray-800">
                        </div>
                        <p x-cloak x-show="copied" x-text="copied" role="status" class="text-xs text-green-900"></p>
                    </div>
                    <div class="flex flex-wrap justify-start gap-2">
                        <a href="{{ route('public-reports.show', $link->token, false) }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}">{{ $link->recipient_id ? 'باز کردن لینک' : 'مشاهده گزارش بدون کلید' }}</a>
                        @if (!$greenhouse->trashed() && ($link->recipient_id === null || (\App\Support\Mobile::isValid($owners->get($link->recipient_id)['mobile'] ?? '') && $owners->get($link->recipient_id)['mobile'] === $link->mobile)))
                        <form method="POST" action="{{ route('reports.sms', [...$arguments, $link->id]) }}" data-confirm="پیامک گزارش برای این گیرنده ارسال شود؟" data-confirm-action="ارسال پیامک">
                            @csrf
                            <button class="workspace-button">ارسال پیامک گزارش</button>
                        </form>
                        @endif
                        <form method="POST" action="{{ route('reports.revoke', [...$arguments, $link->id]) }}" data-confirm="با لغو این لینک، گیرنده دیگر نمی‌تواند گزارش را از طریق آن باز کند." data-confirm-action="لغو لینک" data-confirm-danger>
                            @csrf
                            @method('DELETE')
                            <button class="{{ $button }} text-red-800">لغو لینک</button>
                        </form>
                    </div>
                    @if ($link->last_sms_at)
                        <p class="text-sm text-gray-600">آخرین اقدام ارسال · {{ \App\Support\JalaliDate::fromGregorian($link->last_sms_at->copy()->setTimezone('Asia/Tehran')) }} <bdi>{{ $link->last_sms_at->copy()->setTimezone('Asia/Tehran')->format('H:i') }}</bdi></p>
                    @endif
                    </div>
                @endforeach
                @if (!$greenhouse->trashed() && $latestFinal?->id === $version->id)
                    <form method="POST" action="{{ route('reports.issue', $arguments) }}" class="grid gap-3" x-data="{ selected: @js(array_map('strval', (array) old('recipients', []))) }">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version->number }}">
                        @if ($owners->isNotEmpty())
                            <fieldset>
                                <legend class="text-sm font-semibold">گیرندگان لینک جدید</legend>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    @foreach ($owners as $id => $owner)
                                        @php($alreadyShared = $links->contains('recipient_id', $id))
                                        <label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm">
                                            @if ($alreadyShared)
                                                <input type="checkbox" disabled checked class="rounded border-gray-300 text-green-800">
                                            @else
                                                <input type="checkbox" name="recipients[]" value="{{ $id }}" x-model="selected" @checked(in_array((string) $id, array_map('strval', (array) old('recipients', [])), true)) class="rounded border-gray-300 text-green-800 focus:ring-green-800">
                                            @endif
                                            <span class="min-w-0 break-words font-medium">{{ $owner['name'] }}
                                                <small class="block font-normal text-gray-600">{{ $alreadyShared ? 'لینک فعال دارد' : (\App\Support\Mobile::isValid($owner['mobile']) ? \App\Support\Mobile::mask($owner['mobile']) : 'فقط اشتراک‌گذاری با لینک') }}</small>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <p class="text-xs text-gray-700">هر فردی که لینک را داشته باشد می‌تواند همین نسخه گزارش را باز کند.</p>
                        @else
                            <p class="text-sm text-gray-700">هنوز مالکی به این گلخانه متصل نیست.</p>
                            @if ($actor->can('create', \App\Models\Customer::class) && $actor->can('manageOwners', $greenhouse))
                                <a href="{{ route('reports.owners.create', $arguments) }}" class="workspace-button justify-self-start">افزودن مشتری به‌عنوان مالک</a>
                            @else
                                <p class="text-sm text-gray-700">برای افزودن مالک با مدیر پنل هماهنگ کنید.</p>
                            @endif
                        @endif
                        @if ($owners->isNotEmpty())
                            <div class="flex flex-wrap items-end justify-start gap-2">
                                <label class="grid gap-1 text-sm font-medium">اعتبار لینک
                                    <select name="days" class="min-h-11 rounded-xl border-gray-300 text-sm">
                                        @foreach ([1 => 'یک روز', 7 => 'هفت روز', 30 => 'سی روز'] as $days => $label)
                                            <option value="{{ $days }}" @selected((int) old('days', 7) === $days)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="workspace-button" :disabled="!selected.length">{{ $activeVersion && $activeVersion !== $version->id ? 'صدور لینک و لغو لینک‌های نسخه قبلی' : 'ساخت لینک برای گیرندگان' }}</button>
                            </div>
                        @endif
                    </form>
                @elseif ($links->isEmpty())
                    <p class="text-sm text-gray-600">برای این نسخه لینک فعالی وجود ندارد.</p>
                @endif
            </section>
        @endif

        @include('reports.document')
    </div>
</x-app-layout>
