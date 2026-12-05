<x-app-layout>
    <x-slot:title>سربرگ گزارش</x-slot:title>
    @php
        $slots = [
            'logo' => ['label' => 'لوگو', 'icon' => 'greenhouse'],
            'stamp' => ['label' => 'مهر', 'icon' => 'clipboard-check'],
            'signature' => ['label' => 'تصویر امضا', 'icon' => 'users'],
        ];
        $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700';
    @endphp

    <div class="mx-auto grid w-full min-w-0 gap-4 px-4 pb-24 pt-5 sm:px-6 sm:pt-8">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            <div class="flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-green-50 text-green-800"><x-line-icon name="clipboard-check" /></span>
                <h1 class="text-xl font-bold text-gray-900 sm:text-2xl">سربرگ گزارش</h1>
            </div>
            <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-semibold text-green-800 hover:bg-green-50 {{ $focus }}"><x-line-icon name="arrow-left" class="!size-4 rotate-180" />داشبورد</a>
        </header>

        @include('reports.feedback')

        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.report-branding.update') }}"
            class="rounded-2xl border border-gray-200 bg-white px-4 sm:px-6" aria-labelledby="branding-assets-heading"
            x-data="{ images: {}, removed: {}, setImage(key, input) { if (this.images[key]) URL.revokeObjectURL(this.images[key]); this.images[key] = input.files[0] ? URL.createObjectURL(input.files[0]) : null; }, destroy() { Object.values(this.images).filter(Boolean).forEach(url => URL.revokeObjectURL(url)); } }">
            @csrf
            @method('PUT')
            <div class="grid gap-1 py-4">
                <h2 id="branding-assets-heading" class="text-base font-bold text-gray-900">تصاویر سربرگ</h2>
                <p id="branding-file-help" class="text-xs leading-6 text-gray-700">برای گزارش‌های تازه نهایی‌شده · JPG، PNG یا WebP، حداکثر ۲ مگابایت برای هر تصویر</p>
            </div>

            @foreach ($slots as $key => $slot)
                @php($asset = $assets[$key] ?? null)
                <fieldset class="min-w-0 border-t border-gray-200 py-3.5" x-data="{ fileName: '' }">
                    <legend class="sr-only">{{ $slot['label'] }}</legend>
                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-2.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-green-50 text-green-800">
                                @if ($key === 'logo' && ! $asset)
                                    <img src="{{ asset(config('branding.logo')) }}" alt="" class="size-8 object-contain" width="32" height="32">
                                @else
                                    <x-line-icon :name="$slot['icon']" />
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-gray-900">{{ $slot['label'] }}</p>
                                @if ($asset)
                                    <p class="mt-0.5 break-all text-xs leading-5 text-gray-700"><bdi>{{ $asset['name'] }}</bdi></p>
                                @else
                                    <p class="mt-0.5 text-xs leading-5 text-gray-700">{{ $key === 'logo' ? 'نشان پیش‌فرض '.config('branding.name') : 'تصویری ثبت نشده' }}</p>
                                @endif
                            </div>
                        </div>
                        <label class="block w-fit cursor-pointer">
                            <input type="file" name="{{ $key }}" accept="image/jpeg,image/png,image/webp"
                                aria-label="{{ ($asset ? 'جایگزینی ' : 'انتخاب ').$slot['label'] }}" aria-describedby="branding-file-help"
                                @change="fileName = $event.target.files?.[0]?.name ?? ''; setImage(@js($key), $event.target)" class="peer sr-only">
                            <span class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-3 text-xs font-semibold text-green-800 hover:bg-green-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-green-700">
                                {{ $asset ? 'جایگزینی تصویر' : 'انتخاب تصویر' }}
                            </span>
                        </label>
                    </div>
                    <p x-cloak x-show="fileName" role="status" class="mt-2 break-all rounded-lg bg-green-50 px-3 py-2 text-xs leading-5 text-green-800">
                        فایل انتخاب‌شده <bdi x-text="fileName"></bdi>
                    </p>
                    @if ($asset)
                        <label class="mt-1 flex min-h-11 w-fit cursor-pointer items-center gap-2 rounded-lg text-xs font-semibold text-gray-700">
                            <input type="checkbox" name="remove_{{ $key }}" value="1" @checked(old('remove_'.$key)) @change="removed[@js($key)] = $event.target.checked" class="size-4 rounded border-gray-400 text-green-700 focus:ring-green-700">
                            حذف تصویر فعلی
                        </label>
                    @endif
                </fieldset>
            @endforeach
            <section class="my-4 rounded-xl border border-gray-200 bg-gray-50 p-4">
                <h2 class="mb-3 text-sm font-semibold">پیش‌نمایش سربرگ برای مالک</h2>
                <div class="flex flex-wrap items-center gap-4 rounded-xl border border-gray-200 bg-white p-4">
                    @foreach ($slots as $key => $slot)
                        @php($saved = isset($assets[$key]) ? route('admin.report-branding.asset', $key) : null)
                        @php($fallback = $key === 'logo' ? asset(config('branding.logo')) : null)
                        <div class="{{ $key === 'logo' ? 'order-first' : 'order-last' }}">
                            <img x-cloak x-show="images[@js($key)] || (removed[@js($key)] ? @js($fallback) : @js($saved ?? $fallback))"
                                :src="images[@js($key)] || (removed[@js($key)] ? @js($fallback) : @js($saved ?? $fallback))"
                                class="h-14 max-w-28 object-contain" alt="{{ $slot['label'] }}">
                        </div>
                    @endforeach
                    <div class="min-w-32 flex-1">
                        <p class="text-sm font-bold text-green-900">{{ config('branding.name') }}</p>
                        <p class="mt-1 text-sm text-gray-700">گزارش بازدید گلخانه</p>
                    </div>
                </div>
            </section>
            <div class="flex justify-start border-t border-gray-200 py-4">
                <button class="min-h-11 w-full rounded-lg bg-green-700 px-5 text-sm font-bold text-white hover:bg-green-600 sm:w-auto {{ $focus }}">ذخیره سربرگ</button>
            </div>
        </form>
    </div>
</x-app-layout>
