<x-app-layout :title="$title">
    <div class="space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1>{{ $title }}</h1>
            @if ($destination === 'greenhouses.show' && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::CreateGreenhouse))
                <a href="{{ route('greenhouses.create') }}" class="ms-auto rounded-xl bg-green-700 px-4 py-3 text-sm font-semibold text-white hover:bg-green-800">افزودن گلخانه</a>
            @endif
        </header>
        @if ($description)
            <p class="text-sm text-gray-700">{{ $description }}</p>
        @endif
        <ul class="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
            @forelse ($greenhouses as $greenhouse)
                <li>
                    <a href="{{ route($destination, $greenhouse) }}" class="flex flex-wrap justify-between gap-2 rounded-lg px-4 py-3 text-sm font-semibold text-green-800 hover:bg-green-50">
                        <span class="min-w-0 break-words">{{ $greenhouse->name }}</span>
                        <bdi>{{ $greenhouse->greenhouse_code }}</bdi>
                    </a>
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-gray-700">گلخانه‌ای در دسترس نیست.</li>
            @endforelse
        </ul>
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
