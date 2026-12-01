<x-app-layout>
    <div class="mx-auto max-w-2xl space-y-4 px-4 py-6 sm:px-6">
        <a wire:navigate href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">داشبورد</a>
        <h1 class="text-2xl font-bold">سربرگ گزارش</h1>
        @include('reports.feedback')
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.report-branding.update') }}" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            @csrf
            @method('PUT')
            <p class="text-sm text-gray-600">این تصاویر هنگام نهایی‌سازی به سربرگ نسخه اضافه می‌شوند.</p>
            @foreach (['logo' => 'لوگو', 'stamp' => 'مهر', 'signature' => 'تصویر امضا'] as $key => $label)
                <fieldset class="min-w-0 rounded-xl border border-gray-200 p-3">
                    <legend class="px-1 text-sm font-bold">{{ $label }}</legend>
                    <label class="grid gap-2 text-sm"><span>{{ isset($assets[$key]) ? 'جایگزینی تصویر' : 'انتخاب تصویر' }}</span><input type="file" name="{{ $key }}" accept="image/jpeg,image/png,image/webp" class="w-full min-w-0 text-sm"></label>
                    @isset ($assets[$key])
                        <p class="mt-2 break-all text-sm text-gray-600">{{ $assets[$key]['name'] }}</p>
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="remove_{{ $key }}" value="1" class="rounded text-green-700"> حذف تصویر فعلی</label>
                    @endisset
                </fieldset>
            @endforeach
            <button class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white">ذخیره سربرگ</button>
        </form>
    </div>
</x-app-layout>
