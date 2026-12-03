<x-app-layout title="مشتریان">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="مشتریان" icon="users" :count="$customers->total().' مشتری'">
            @can('create', \App\Models\Customer::class)
                <a href="{{ route('customers.create') }}" class="workspace-button workspace-button--secondary ms-auto"><x-assistant-icon name="plus" /> افزودن مشتری</a>
            @endcan
        </x-workspace-page-heading>
        <div class="flex max-w-lg items-center gap-2">
            <form method="GET" action="{{ route('customers.index') }}" role="search" class="relative min-w-0 flex-1">
                @foreach($filters as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label for="customer-search" class="sr-only">جست‌وجوی مشتریان</label>
                <input id="customer-search" name="q" type="search" maxlength="150" value="{{ $search }}" placeholder="نام، کد یا موبایل"
                    class="block min-h-12 w-full rounded-xl border-gray-300 pe-14 text-base focus:border-green-800 focus:ring-green-800 sm:text-sm" />
                <button type="submit" aria-label="جست‌وجو" title="جست‌وجو" class="absolute inset-y-0.5 end-0.5 grid w-11 place-items-center rounded-lg bg-green-950/[.06] text-green-900 hover:bg-green-100 focus-visible:outline focus-visible:outline-green-800">
                    <x-assistant-icon name="search" />
                </button>
            </form>
            <div x-data class="shrink-0">
                <button type="button" @click="$refs.filters.showModal()" aria-haspopup="dialog" aria-controls="customer-filters"
                    class="inline-flex min-h-12 items-center gap-1.5 rounded-xl border border-gray-300 bg-white px-2.5 text-sm font-semibold text-gray-800 hover:bg-green-50 sm:px-3">
                    <x-line-icon name="sliders-horizontal" class="!size-4" /> فیلترها
                    @if($filters) <span class="rounded-full bg-green-50 px-1.5 text-xs text-green-900">{{ count($filters) }}</span> @endif
                </button>
                <dialog id="customer-filters" x-ref="filters" @click.self="$el.close()" aria-labelledby="customer-filters-title"
                    class="m-auto max-h-[85dvh] w-[calc(100%-1.5rem)] max-w-md rounded-2xl border border-gray-200 bg-white p-4 shadow-xl backdrop:bg-gray-950/40 sm:p-5">
                    <header class="mb-3 flex items-center justify-between">
                        <h2 id="customer-filters-title" class="font-bold">فیلتر مشتریان</h2>
                        <button type="button" @click="$refs.filters.close()" aria-label="بستن فیلترها" class="assistant-icon-button"><x-assistant-icon name="close" /></button>
                    </header>
                    <form method="GET" action="{{ route('customers.index') }}" class="space-y-4">
                        <input type="hidden" name="q" value="{{ $search }}" />
                        <div class="grid grid-cols-2 gap-2.5">
                            @foreach(['customer_type' => 'نوع مشتری', 'status' => 'وضعیت', 'sort' => 'ترتیب نمایش'] as $key => $label)
                                <label class="min-w-0 text-sm font-medium">{{ $label }}
                                    <select name="{{ $key }}" class="mt-1 block w-full rounded-lg border-gray-300 text-base sm:text-sm">
                                        <option value="">{{ $key === 'sort' ? 'نام مشتری' : 'همه' }}</option>
                                        @foreach($filterOptions[$key] as $value => $option)
                                            <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-3">
                            <a href="{{ route('customers.index', array_filter(['q' => $search])) }}" class="inline-flex min-h-11 items-center text-sm text-green-900 hover:underline">پاک کردن فیلترها</a>
                            <button class="workspace-button" type="submit">اعمال فیلترها</button>
                        </div>
                    </form>
                </dialog>
            </div>
        </div>
        @if ($search !== '' || $filters)
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @foreach($filters as $key => $value)
                    <span class="rounded-full bg-green-50 px-2.5 py-1.5 text-green-950">{{ $filterOptions[$key][$value] }}</span>
                @endforeach
                <a href="{{ route('customers.index') }}" class="inline-flex min-h-11 items-center px-1 text-green-900 underline">پاک کردن همه</a>
            </div>
        @endif
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($customers as $customer)
                <li class="min-w-0">
                    <a href="{{ route('customers.show', $customer) }}" class="group flex h-full flex-col gap-3 rounded-2xl border border-green-950/10 bg-white p-3.5 text-sm hover:border-green-800/50 hover:bg-green-50/40 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-800 sm:p-4">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-green-950/[.07] text-green-900"><x-line-icon :name="$customer->customer_type === 'company' ? 'users' : 'user'" /></span>
                            <div class="min-w-0 flex-1">
                                <span class="block break-words font-bold text-gray-900">{{ $customer->full_name }}</span>
                                <bdi class="text-xs text-gray-600">{{ $customer->customer_code }}</bdi>
                            </div>
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg text-green-900 group-hover:bg-green-100"><x-line-icon name="chevron-left" class="!size-4" /></span>
                        </div>
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-green-950/10 pt-2.5">
                            @if($customer->mobile)
                                <span class="inline-flex items-center gap-1.5 text-gray-700"><x-assistant-icon name="phone" class="!size-4" /><bdi>{{ $customer->mobile }}</bdi></span>
                            @endif
                            @if(isset($filterOptions['status'][$customer->status]))
                                <span class="rounded-full px-2 py-1 text-xs {{ $customer->status === 'active' ? 'bg-green-50 text-green-900' : 'bg-gray-100 text-gray-700' }}">{{ $filterOptions['status'][$customer->status] }}</span>
                            @endif
                        </div>
                    </a>
                </li>
            @empty
                <li class="col-span-full rounded-xl border border-gray-200 bg-white px-5 py-12 text-center text-sm text-gray-600">{{ $search === '' && !$filters ? 'مشتری در دسترس نیست.' : 'مشتری مطابق جست‌وجو و فیلترها یافت نشد.' }}</li>
            @endforelse
        </ul>
        {{ $customers->links() }}
    </div>
</x-app-layout>
