<x-app-layout title="گلخانه‌ها">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading :title="$archived ? 'آرشیو گلخانه‌ها' : 'گلخانه‌ها'" icon="warehouse" :count="$greenhouses->total().' گلخانه'">
            @if (!$archived && auth()->user()->can('create', \App\Models\Greenhouse::class))
                <a href="{{ route('greenhouses.create') }}" class="workspace-button ms-auto">افزودن گلخانه</a>
            @endif
        </x-workspace-page-heading>

        @if ($canOpenArchive)
            <nav class="flex gap-3" aria-label="وضعیت پرونده‌ها">
                <a href="{{ route('greenhouses.index') }}" @if (!$archived) aria-current="page" @endif class="workspace-button {{ $archived ? 'workspace-button--secondary' : '' }}">گلخانه‌ها</a>
                <a href="{{ route('greenhouses.index', ['archived' => 1]) }}" @if ($archived) aria-current="page" @endif class="workspace-button {{ !$archived ? 'workspace-button--secondary' : '' }}">آرشیو</a>
            </nav>
        @endif
        @if (session('greenhouse_notice'))
            <p role="status" class="rounded-xl bg-green-50 p-3 text-green-900">{{ session('greenhouse_notice') }}</p>
        @endif

        @unless ($archived)
            @php($directoryParams = array_filter(['q' => $search]) + $filters)
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('greenhouses.index') }}" role="search" class="flex min-w-0 flex-1 basis-full gap-2 sm:basis-60">
                    @foreach ($filters as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    @if ($showCards)<input type="hidden" name="view" value="cards">@endif
                    <label for="directory-search" class="sr-only">جست‌وجوی گلخانه‌ها</label>
                    <input id="directory-search" type="search" name="q" value="{{ $search }}" maxlength="150" placeholder="{{ $showOwners ? 'نام گلخانه، مالک یا کد' : 'نام یا کد گلخانه' }}" class="min-w-0 flex-1 rounded-xl border-gray-300 text-sm focus:border-green-700 focus:ring-green-700">
                    <button class="workspace-button">جست‌وجو</button>
                </form>
                <x-greenhouse-filters :filters="$filters" :options="$filterOptions" :search="$search" :can-view-contact="$showOwners" :can-see-visits="$canSeeVisits" :show-cards="$showCards" />
                @if ($search !== '')
                    <a href="{{ route('greenhouses.index', $filters + ($showCards ? ['view' => 'cards'] : [])) }}" class="workspace-button workspace-button--secondary">پاک کردن جست‌وجو</a>
                @endif
                <nav class="flex gap-1" aria-label="نمای فهرست گلخانه‌ها">
                    <a href="{{ route('greenhouses.index', $directoryParams) }}" @unless ($showCards) aria-current="page" @endunless class="workspace-button {{ $showCards ? 'workspace-button--secondary' : '' }}">جدول</a>
                    <a href="{{ route('greenhouses.index', $directoryParams + ['view' => 'cards']) }}" @if ($showCards) aria-current="page" @endif class="workspace-button {{ !$showCards ? 'workspace-button--secondary' : '' }}">کارت‌ها</a>
                </nav>
            </div>
            @error('visit_from') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
            @error('visit_to') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
        @endunless

        @if ($showCards)
            @include('workspace.greenhouse-cards', ['records' => $greenhouses])
        @else
        <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white" tabindex="0" role="region" aria-label="جدول گلخانه‌ها">
            <table class="w-full min-w-[36rem] text-start text-sm">
                <thead class="bg-gray-50 text-gray-700">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">نام گلخانه</th>
                        @if ($showOwners)
                            <th scope="col" class="px-4 py-3 text-start">مالک</th>
                        @endif
                        <th scope="col" class="px-4 py-3 text-start">موقعیت</th>
                        <th scope="col" class="px-4 py-3 text-start">وضعیت</th>
                        <th scope="col" class="px-4 py-3 text-start">آخرین ویرایش</th>
                        @if ($archived)
                            <th scope="col" class="px-4 py-3 text-start">عملیات</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($greenhouses as $greenhouse)
                        <tr class="hover:bg-green-50 focus-within:bg-green-50"
                            @unless ($archived)
                                x-data style="cursor: pointer"
                                @click="if (!$event.target.closest('a, button, form') && !window.getSelection()?.toString()) $refs.record.click()"
                            @endunless>
                            <th scope="row" class="px-4 py-3 text-start">
                                @if ($archived)
                                    {{ $greenhouse->name }}
                                @else
                                    <a x-ref="record" href="{{ route('greenhouses.show', $greenhouse) }}" class="font-bold text-green-800 hover:underline">{{ $greenhouse->name }}</a>
                                @endif
                                <bdi class="block text-xs font-normal text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi>
                            </th>
                            @if ($showOwners)
                                <td class="px-4 py-3">{{ $greenhouse->customer?->full_name ?? '—' }}</td>
                            @endif
                            <td class="px-4 py-3">{{ collect([$greenhouse->province?->label_fa, $greenhouse->city?->label_fa])->filter()->join('، ') ?: '—' }}</td>
                            <td class="px-4 py-3">{{ \App\Services\DashboardFilters::STATUSES[$greenhouse->status] ?? 'نامشخص' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><bdi>{{ $greenhouse->updated_at ? \App\Support\JalaliDate::fromGregorian($greenhouse->updated_at->copy()->tz('Asia/Tehran')) : '—' }}</bdi></td>
                            @if ($archived)
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('greenhouses.restore', $greenhouse->id) }}">
                                        @csrf
                                        <input type="hidden" name="from_archive" value="1">
                                        <button class="workspace-button whitespace-nowrap">بازگردانی</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ 4 + (int) $showOwners + (int) $archived }}" class="px-4 py-12 text-center text-gray-600">{{ $archived ? 'گلخانه‌ای در آرشیو نیست.' : ($filters !== [] || $search !== '' ? 'گلخانه‌ای مطابق جست‌وجو و فیلترها پیدا نشد.' : 'گلخانه‌ای در دسترس نیست.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
