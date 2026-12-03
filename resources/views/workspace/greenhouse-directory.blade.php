<x-app-layout title="گلخانه‌ها">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="گلخانه‌ها" icon="warehouse" :count="$greenhouses->total().' گلخانه'">
            @can('create', \App\Models\Greenhouse::class)
                <a href="{{ route('greenhouses.create') }}" class="workspace-button workspace-button--primary ms-auto">افزودن گلخانه</a>
            @endcan
        </x-workspace-page-heading>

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
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($greenhouses as $greenhouse)
                        <tr x-data class="cursor-pointer hover:bg-green-50 focus-within:bg-green-50"
                            @click="if (!$event.target.closest('a, button, form') && !window.getSelection()?.toString()) $refs.record.click()">
                            <th scope="row" class="px-4 py-3 text-start">
                                <a x-ref="record" href="{{ route('greenhouses.show', $greenhouse) }}" class="font-bold text-green-800 hover:underline">{{ $greenhouse->name }}</a>
                                <bdi class="block text-xs font-normal text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi>
                            </th>
                            @if ($showOwners)
                                <td class="px-4 py-3">{{ $greenhouse->customer?->full_name ?? '—' }}</td>
                            @endif
                            <td class="px-4 py-3">{{ collect([$greenhouse->province?->label_fa, $greenhouse->city?->label_fa])->filter()->join('، ') ?: '—' }}</td>
                            <td class="px-4 py-3">{{ \App\Services\DashboardFilters::STATUSES[$greenhouse->status] ?? 'نامشخص' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><bdi>{{ $greenhouse->updated_at ? \App\Support\JalaliDate::fromGregorian($greenhouse->updated_at->copy()->tz('Asia/Tehran')) : '—' }}</bdi></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $showOwners ? 5 : 4 }}" class="px-4 py-12 text-center text-gray-600">گلخانه‌ای در دسترس نیست.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
