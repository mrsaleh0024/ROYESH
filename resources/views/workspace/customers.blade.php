<x-app-layout title="مشتریان">
    <div class="space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <h1>مشتریان</h1>
        <ul class="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
            @forelse ($customers as $customer)
                <li class="flex flex-wrap justify-between gap-2 px-4 py-3 text-sm">
                    <span class="min-w-0 break-words font-semibold">{{ $customer->full_name }}</span>
                    <bdi>{{ $customer->customer_code }}</bdi>
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-gray-700">مشتری در دسترس نیست.</li>
            @endforelse
        </ul>
        {{ $customers->links() }}
    </div>
</x-app-layout>
