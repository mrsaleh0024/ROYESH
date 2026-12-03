<x-app-layout :title="$customer->full_name">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading :title="$customer->full_name" icon="user">
            <a href="{{ route('customers.index') }}" class="workspace-button workspace-button--secondary ms-auto">فهرست مشتریان</a>
        </x-workspace-page-heading>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section aria-labelledby="customer-contact" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
                <h2 id="customer-contact" class="font-bold text-gray-900">اطلاعات مشتری</h2>
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-gray-600">کد مشتری</dt><dd class="mt-1 font-semibold"><bdi>{{ $customer->customer_code }}</bdi></dd></div>
                    @foreach (['موبایل' => $customer->mobile, 'تلفن' => $customer->phone] as $label => $number)
                        <div>
                            <dt class="text-gray-600">{{ $label }}</dt>
                            <dd class="mt-1">
                                @if (filled($number))
                                    <a class="font-semibold text-green-800 underline" href="tel:{{ $number }}"><bdi>{{ $number }}</bdi></a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    @endforeach
                    <div class="min-w-0"><dt class="text-gray-600">ایمیل</dt><dd class="mt-1 break-all"><bdi>{{ $customer->email ?: '—' }}</bdi></dd></div>
                    <div class="col-span-full"><dt class="text-gray-600">نشانی</dt><dd class="mt-1 whitespace-pre-wrap break-words">{{ $customer->address ?: '—' }}</dd></div>
                </dl>
            </section>
            <section aria-labelledby="customer-greenhouses" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
                <h2 id="customer-greenhouses" class="font-bold text-gray-900">گلخانه‌های مرتبط</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @forelse ($greenhouses as $greenhouse)
                        <li>
                            <a href="{{ route('greenhouses.show', $greenhouse) }}" class="flex min-h-11 items-center justify-between gap-3 rounded-lg py-2 font-semibold text-green-800 hover:underline">
                                <span class="min-w-0 break-words">{{ $greenhouse->name }}</span>
                                <bdi class="shrink-0 text-xs text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi>
                            </a>
                        </li>
                    @empty
                        <li class="py-3 text-gray-600">گلخانه‌ای در دسترس نیست.</li>
                    @endforelse
                </ul>
                {{ $greenhouses->links() }}
            </section>
            @if ($canSeeNotes && filled($customer->notes))
                <section aria-labelledby="customer-notes" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
                    <h2 id="customer-notes" class="font-bold text-gray-900">یادداشت‌ها</h2>
                    <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-7">{{ $customer->notes }}</p>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
