@props(['title', 'icon', 'description' => null, 'count' => null])

<header class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-200 pb-5 sm:pb-6">
    <div class="flex min-w-0 items-start gap-3.5">
        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-green-100 text-green-800">
            <x-line-icon :name="$icon" class="!size-6" />
        </span>
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 class="break-words text-2xl font-bold text-gray-900 sm:text-3xl">{{ $title }}</h1>
                @if ($count !== null)
                    <span class="rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-gray-700">{{ $count }}</span>
                @endif
            </div>
            @if ($description)
                <p class="mt-1 text-sm leading-7 text-gray-600">{{ $description }}</p>
            @endif
        </div>
    </div>
    {{ $slot }}
</header>
