<x-app-layout :title="$title">
    @php
        [$icon, $action] = match (request()->route()->getName()) {
            'reports.overview' => ['clipboard-check', 'مشاهده گزارش‌ها'],
            'sms.index' => ['layers', 'انتخاب گزارش'],
            default => ['warehouse', 'باز کردن پرونده'],
        };
    @endphp

    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading :title="$title" :icon="$icon" :description="$description" :count="$greenhouses->total().' گلخانه'">
            @if ($destination === 'greenhouses.show' && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::CreateGreenhouse))
                <a href="{{ route('greenhouses.create') }}" class="ms-auto inline-flex min-h-11 items-center rounded-xl bg-green-700 px-4 text-sm font-semibold text-white hover:bg-green-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">افزودن گلخانه</a>
            @endif
        </x-workspace-page-heading>

        <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
            @forelse ($greenhouses as $greenhouse)
                <li>
                    <a href="{{ route($destination, $greenhouse) }}" class="flex min-h-16 items-center gap-3 rounded-xl px-3 py-3 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-green-700 sm:px-5">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-green-50 text-green-800">
                            <x-line-icon name="warehouse" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block break-words text-sm font-bold text-gray-900">{{ $greenhouse->name }}</span>
                            <bdi class="mt-1 inline-block text-xs text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi>
                        </span>
                        <span class="flex shrink-0 items-center gap-2 text-green-800">
                            <span class="sr-only text-sm font-semibold sm:not-sr-only">{{ $action }}</span>
                            <x-line-icon name="chevron-left" class="!size-4" />
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-5 py-12 text-center text-sm text-gray-600">گلخانه‌ای در دسترس نیست.</li>
            @endforelse
        </ul>
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
