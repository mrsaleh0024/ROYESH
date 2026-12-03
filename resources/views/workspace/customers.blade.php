<x-app-layout title="مشتریان">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="مشتریان" icon="users" :count="$customers->total().' مشتری'">
            @can('create', \App\Models\Customer::class)
                <a href="{{ route('customers.create') }}" class="workspace-button ms-auto">افزودن مشتری</a>
            @endcan
        </x-workspace-page-heading>
        <form action="{{ route('customers.index') }}" class="flex max-w-xl items-end gap-2">
            <div class="min-w-0 flex-1">
                <x-input-label for="customer-search" value="جست‌وجوی مشتریان" />
                <x-text-input id="customer-search" name="q" type="search" maxlength="150" :value="$search" placeholder="نام، کد یا موبایل" class="mt-1 w-full" />
            </div>
            <button class="workspace-button" type="submit">جست‌وجو</button>
        </form>
        @if ($search !== '')
            <a href="{{ route('customers.index') }}" class="inline-block text-sm font-semibold text-green-800 underline">نمایش همه مشتریان</a>
        @endif
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($customers as $customer)
                <li class="min-w-0">
                    <a href="{{ route('customers.show', $customer) }}" class="flex min-h-16 items-center gap-3 rounded-xl border border-gray-200 bg-white px-3 py-3 text-sm hover:border-green-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-800">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-gray-100 text-gray-600"><x-line-icon name="user" /></span>
                        <div class="min-w-0 flex-1">
                            <span class="block break-words font-bold text-gray-900">{{ $customer->full_name }}</span>
                            <bdi class="text-xs text-gray-600">{{ $customer->customer_code }}</bdi>
                        </div>
                        <x-line-icon name="chevron-left" class="!size-4 shrink-0 text-green-800" />
                    </a>
                </li>
            @empty
                <li class="col-span-full rounded-xl border border-gray-200 bg-white px-5 py-12 text-center text-sm text-gray-600">{{ $search === '' ? 'مشتری در دسترس نیست.' : 'مشتری مطابق جست‌وجو یافت نشد.' }}</li>
            @endforelse
        </ul>
        {{ $customers->links() }}
    </div>
</x-app-layout>
