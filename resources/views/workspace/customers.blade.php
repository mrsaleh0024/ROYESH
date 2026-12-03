<x-app-layout title="مشتریان">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="مشتریان" icon="users" :count="$customers->total().' مشتری'" />
        <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
            @forelse ($customers as $customer)
                <li class="flex min-h-16 items-center gap-3 px-3 py-3 text-sm sm:px-5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-gray-100 text-gray-600"><x-line-icon name="user" /></span>
                    <div class="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <span class="min-w-0 break-words font-bold text-gray-900">{{ $customer->full_name }}</span>
                        <bdi class="text-xs text-gray-600">{{ $customer->customer_code }}</bdi>
                    </div>
                </li>
            @empty
                <li class="px-5 py-12 text-center text-sm text-gray-600">مشتری در دسترس نیست.</li>
            @endforelse
        </ul>
        {{ $customers->links() }}
    </div>
</x-app-layout>
