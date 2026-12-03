<x-app-layout>
    <div class="mx-auto w-full min-w-0 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        @if (session('greenhouse_notice'))
            <div role="status" class="mb-6 flex items-start gap-3 rounded-2xl border border-green-700/20 bg-green-50 p-5 text-sm leading-7 text-green-800">
                <x-line-icon name="clipboard" /><p>{{ session('greenhouse_notice') }}</p>
            </div>
        @endif
        <header class="rounded-2xl border border-green-100 bg-green-50 p-4 sm:p-6">
            <h1 class="break-words text-2xl font-bold text-gray-900 sm:text-3xl">{{ auth()->user()->name }}، خوش آمدید</h1>
            <div class="mt-4 flex flex-wrap items-center gap-x-2 gap-y-3">
                <a href="#records-heading" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white px-3 text-sm font-semibold text-green-800 ring-1 ring-inset ring-green-700/20 hover:bg-green-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">
                    <x-line-icon name="warehouse" /> فهرست گلخانه‌ها
                </a>
                @if ($work)
                    <a href="#worklist" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white px-3 text-sm font-semibold text-green-800 ring-1 ring-inset ring-green-700/20 hover:bg-green-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">
                        <x-line-icon name="clipboard-check" /> میز کار
                    </a>
                @endif
            </div>
            <div class="mt-4 flex max-w-3xl flex-wrap items-end gap-2">
                <form method="GET" action="{{ route('dashboard') }}#records-heading" role="search" class="min-w-0 flex-1 basis-full sm:basis-60">
                    @foreach ($filters as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label for="greenhouse-search" class="sr-only">جست‌وجوی گلخانه</label>
                    <div class="flex gap-2">
                        <input id="greenhouse-search" type="search" name="q" value="{{ $search }}" maxlength="150" dir="auto"
                               placeholder="{{ $canViewContact ? 'نام گلخانه یا مالک، کد، تلفن' : 'نام یا کد گلخانه' }}" class="min-h-11 min-w-0 flex-1 rounded-xl border-gray-300 px-3 text-sm focus:border-green-700 focus:ring-green-700">
                        <button type="submit" class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">جست‌وجو</button>
                    </div>
                </form>
                <x-greenhouse-filters :filters="$filters" :options="$filterOptions" :search="$search" :can-view-contact="$canViewContact" :can-see-visits="$canSeeVisits" />
                @if ($search !== '')
                    <a href="{{ route('dashboard', $filters) }}" class="inline-flex min-h-11 items-center px-2 text-sm font-semibold text-green-800 hover:underline">پاک کردن جست‌وجو</a>
                @endif
            </div>
            @error('visit_from') <p role="alert" class="mt-2 text-sm text-red-800">{{ $message }}</p> @enderror
            @error('visit_to') <p role="alert" class="mt-2 text-sm text-red-800">{{ $message }}</p> @enderror
        </header>

        @if ($overview)
            <x-dashboard-overview :overview="$overview" />
        @endif

        @if ($work)
            <x-dashboard-worklist :work="$work" />
        @endif

        <section aria-labelledby="records-heading" class="mt-10">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold text-green-700">{{ $records->total() }} {{ $search === '' && $filters === [] ? 'پرونده' : 'نتیجه' }}</p>
                    <h2 id="records-heading" class="mt-2 scroll-mt-4 text-xl font-bold text-gray-900">گلخانه‌ها</h2>
                </div>
                @can('create', \App\Models\Greenhouse::class)
                    <a href="{{ route('greenhouses.create') }}" class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-xl border border-green-700/20 bg-white px-4 py-2.5 text-sm font-semibold text-green-700 hover:border-green-700/40 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-green-700">
                        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
                        افزودن گلخانه
                    </a>
                @endcan
            </div>

            @php
                $canRecordVisits = $canSeeVisits && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::RecordVisits);
                $cardAction = 'inline-flex min-h-11 min-w-0 items-center justify-center gap-1 rounded-xl border px-1.5 py-1.5 text-center text-xs font-semibold leading-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700 md:gap-2 md:px-4 md:text-sm';
                $cardSecondary = $cardAction.' border-gray-300 text-green-800 hover:bg-green-50';
            @endphp
            <div class="mt-3 grid gap-3 md:mt-4 md:gap-4 lg:grid-cols-2">
                @forelse ($records as $record)
                    <article class="min-w-0 rounded-2xl border border-gray-200 bg-white p-3.5 md:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="break-words text-base font-bold text-gray-900 md:text-lg">
                                    <a href="{{ route('greenhouses.show', $record) }}" class="inline-flex min-h-11 items-center hover:text-green-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700 md:min-h-0">{{ $record->name }}</a>
                                </h3>
                                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600 md:mt-2 md:text-sm">
                                    <bdi class="font-semibold text-green-800">{{ $record->greenhouse_code }}</bdi>
                                    @if ($record->area_m2)<span>{{ number_format((float) $record->area_m2, 0) }} متر مربع</span>@endif
                                    @if ($canEdit)<span class="md:hidden">· {{ $record->completeness_percent }}٪ تکمیل</span>@endif
                                </p>
                            </div>
                            <span class="shrink-0 rounded-full bg-green-50 px-2 py-1 text-xs font-semibold text-green-800">{{ \App\Services\DashboardFilters::STATUSES[$record->status] ?? 'غیرفعال' }}</span>
                        </div>
                        <div @class(['mt-2 grid gap-2 border-t border-gray-100 pt-2 md:mt-4 md:flex md:flex-wrap md:border-0 md:pt-0', 'grid-cols-3' => $canSeeVisits, 'grid-cols-2' => ! $canSeeVisits])>
                            @if ($canSeeVisits)
                                <a href="{{ route($canRecordVisits ? 'visits.create' : 'visits.index', $record) }}" class="{{ $cardAction }} border-transparent bg-green-600 text-white hover:bg-green-700"><x-line-icon name="calendar-days" /><span>{{ $canRecordVisits ? 'ثبت بازدید' : 'بازدیدها' }}</span></a>
                            @endif
                            <a href="{{ route('greenhouses.zones', $record) }}" class="{{ $cardSecondary }}"><x-line-icon name="layers" /><span>{{ $record->zones_count }} بخش</span></a>
                            <a href="{{ route('greenhouses.cultivation', $record) }}" class="{{ $cardSecondary }}"><x-line-icon name="sprout" /><span>کشت‌ها و سوابق</span></a>
                        </div>
                        <div class="hidden md:block">
                        @if ($canEdit)
                            <div class="mt-6 border-t border-gray-200 pt-5"><div class="w-full max-w-sm"><div class="flex justify-between gap-4 text-xs font-semibold text-gray-700"><span>تکمیل پرونده</span><span>{{ $record->completeness_percent }}٪</span></div><progress class="record-progress mt-3 w-full" max="100" value="{{ $record->completeness_percent }}" aria-label="میزان تکمیل پرونده {{ $record->name }}">{{ $record->completeness_percent }}%</progress></div></div>
                        @else
                            <p class="mt-5 border-t border-gray-200 pt-4 text-xs leading-6 text-gray-500">دسترسی شما به اطلاعات این گلخانه فقط برای مشاهده است.</p>
                        @endif
                    <x-zone-overview :greenhouse="$record" :can-edit-zones="$canEdit" mode="owner" />
                        </div>
                    </article>
                @empty
                    <div class="col-span-full">
                        @if ($search !== '')
                            <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700">گلخانه‌ای مطابق جست‌وجو پیدا نشد.</p>
                        @elseif ($filters !== [])
                            <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700">گلخانه‌ای با فیلترهای انتخاب‌شده پیدا نشد.</p>
                        @else
                            <div class="rounded-2xl border border-gray-200 bg-white px-6 py-10"><div class="grid h-11 w-11 place-items-center rounded-xl bg-green-50 text-green-700" aria-hidden="true"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 11 12 3l9 8v9H3v-9Zm4 0v9m10-9v9M3 14h18" stroke-linecap="round" stroke-linejoin="round"/></svg></div><h3 class="mt-5 text-base font-bold text-gray-900">هنوز پرونده‌ای در دسترس نیست</h3><p class="mt-2 max-w-lg text-sm leading-7 text-gray-600">پس از ارجاع گلخانه، پرونده و سوابق آن اینجا نمایش داده می‌شود.</p></div>
                        @endif
                    </div>
                @endforelse
            </div>
            <div class="mt-6">{{ $records->links() }}</div>
        </section>
        @if ($archivedRecords->isNotEmpty())
            <details class="mt-8 rounded-2xl border border-gray-200 bg-white p-5">
                <summary class="cursor-pointer font-bold">پرونده‌های بایگانی‌شده</summary>
                @foreach ($archivedRecords as $record)
                    <form method="POST" action="{{ route('greenhouses.restore', $record->id) }}" class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                        @csrf
                        <span>{{ $record->name }} <bdi>{{ $record->greenhouse_code }}</bdi></span>
                        <button class="min-h-11 rounded-lg px-3 text-sm font-semibold text-green-800">بازیابی پرونده</button>
                    </form>
                @endforeach
                {{ $archivedRecords->links() }}
            </details>
        @endif
    </div>
</x-app-layout>
