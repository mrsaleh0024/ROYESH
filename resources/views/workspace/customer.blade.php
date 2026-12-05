<x-app-layout :title="$customer->full_name">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <a href="{{ route('customers.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm font-semibold text-green-900 hover:bg-green-50"><x-line-icon name="arrow-left" class="!size-4 rotate-180" />بازگشت به مشتریان</a>
        <x-workspace-page-heading :title="$customer->full_name" icon="user">
            <a href="{{ route('customers.index') }}" class="workspace-button workspace-button--secondary ms-auto">فهرست مشتریان</a>
        </x-workspace-page-heading>
        @if (session('customer_notice'))
            <p role="status" class="rounded-xl border border-gray-200 bg-white p-3 text-sm text-green-900">{{ session('customer_notice') }}</p>
        @endif

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <section aria-labelledby="customer-contact" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="customer-contact" class="font-bold text-gray-900">اطلاعات مشتری</h2>
                    @can('updateContact', $customer)
                        <a href="{{ route('customers.edit', $customer) }}" class="workspace-button workspace-button--secondary">ویرایش اطلاعات</a>
                    @endcan
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-gray-600">کد مشتری</dt><dd class="mt-1 font-semibold"><bdi>{{ $customer->customer_code }}</bdi></dd></div>
                    <div><dt class="text-gray-600">وضعیت</dt><dd class="mt-1 font-semibold">{{ $hasLinkedGreenhouse ? 'فعال' : 'غیرفعال' }}</dd></div>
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
                <h2 id="customer-greenhouses" class="font-bold text-gray-900">{{ $canSeePlans ? 'گلخانه‌های مرتبط و برنامه‌های پیشِ رو' : 'گلخانه‌های مرتبط' }}</h2>
                <ul class="mt-4 grid gap-3 text-sm">
                    @forelse ($greenhouses as $greenhouse)
                        <li class="min-w-0 rounded-xl border border-gray-200 px-3">
                            <a href="{{ route('greenhouses.show', $greenhouse) }}" class="flex min-h-11 items-center justify-between gap-3 rounded-lg py-2 font-semibold text-green-800 hover:underline">
                                <span class="flex min-w-0 items-center gap-2"><x-line-icon name="warehouse" class="shrink-0" /><span class="min-w-0 break-words">{{ $greenhouse->name }}</span></span>
                                <bdi class="shrink-0 text-xs text-gray-600">{{ $greenhouse->greenhouse_code }}</bdi>
                            </a>
                            @if ($canSeePlans)
                                <div class="border-t border-gray-100 pt-2 text-xs text-gray-700">
                                    @if ($visit = $greenhouse->visits->first())
                                        <p>بازدید بعدی <bdi>{{ \App\Support\JalaliDate::fromGregorian($visit->scheduled_at->copy()->tz('Asia/Tehran')) }}</bdi></p>
                                    @endif
                                    @if ($event = $greenhouse->schedules->first())
                                        <p class="break-words">{{ $event->title }} · <bdi>{{ \App\Support\JalaliDate::fromGregorian($event->scheduled_at->copy()->tz('Asia/Tehran')) }}</bdi></p>
                                    @endif
                                    @if (!$visit && !$event)
                                        <p>برنامه پیشِ رو ندارد.</p>
                                    @endif
                                    <a href="{{ route('greenhouses.show', $greenhouse) }}#greenhouse-history" class="inline-flex min-h-11 items-center gap-1 font-semibold text-green-900 hover:underline">
                                        برنامه‌های گلخانه <x-line-icon name="chevron-left" class="!size-4" />
                                    </a>
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="py-3 text-gray-600">گلخانه‌ای در دسترس نیست.</li>
                    @endforelse
                </ul>
                {{ $greenhouses->links() }}
            </section>
            @if ($canSeeNotes)
                <x-internal-notes :notes="$customer->notes" :action="route('customers.notes.update', $customer)" :editable="auth()->user()->can('update', $customer)" />
            @endif
        </div>
    </div>
</x-app-layout>
