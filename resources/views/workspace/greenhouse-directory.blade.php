<x-app-layout title="گلخانه‌ها">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading :title="$archived ? 'آرشیو گلخانه‌ها' : 'گلخانه‌ها'" icon="warehouse" :count="$greenhouses->total().' گلخانه'">
            @if (!$archived && auth()->user()->can('create', \App\Models\Greenhouse::class))
                <a href="{{ route('greenhouses.create') }}" class="workspace-button workspace-button--primary ms-auto">افزودن گلخانه</a>
            @endif
        </x-workspace-page-heading>

        @if ($canOpenArchive)
            <nav class="flex gap-3" aria-label="وضعیت پرونده‌ها">
                <a href="{{ route('greenhouses.index') }}" @if (!$archived) aria-current="page" @endif class="workspace-button {{ !$archived ? 'workspace-button--primary' : '' }}">گلخانه‌ها</a>
                <a href="{{ route('greenhouses.index', ['archived' => 1]) }}" @if ($archived) aria-current="page" @endif class="workspace-button {{ $archived ? 'workspace-button--primary' : '' }}">آرشیو</a>
            </nav>
        @endif
        @if (session('greenhouse_notice'))
            <p role="status" class="rounded-xl bg-green-50 p-3 text-green-900">{{ session('greenhouse_notice') }}</p>
        @endif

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
                        <tr><td colspan="{{ 4 + (int) $showOwners + (int) $archived }}" class="px-4 py-12 text-center text-gray-600">{{ $archived ? 'گلخانه‌ای در آرشیو نیست.' : 'گلخانه‌ای در دسترس نیست.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
