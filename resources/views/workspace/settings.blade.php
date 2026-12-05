<x-app-layout title="تنظیمات">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="تنظیمات" icon="sliders-horizontal" />
        @php
            $items = collect(config('navigation.settings'))->filter(fn ($item) =>
                (empty($item['roles']) || auth()->user()->hasAnyRole($item['roles']))
                && (empty($item['permission']) || auth()->user()->hasWorkspacePermission($item['permission'])));
            $details = [
                'admin.sms-templates' => ['layers', 'ساخت و پیش‌نمایش متن‌های آمادهٔ پیامک'],
                'admin.sms-settings' => ['layers', 'مشاهدهٔ روش ارسال و آزمون ثبت در لاگ'],
                'admin.assistant' => ['bot', 'پیکربندی و بررسی اتصال دستیار'],
                'assistant.sources' => ['database', 'مدیریت منابع مورد استفادهٔ دستیار'],
                'admin.experts' => ['users', 'حساب کارشناسان، دسترسی‌ها و ارجاع گلخانه‌ها'],
                'admin.report-branding' => ['clipboard-check', 'لوگو، مهر و امضای گزارش'],
                'admin.activity' => ['calendar-days', 'مشاهدهٔ فعالیت‌های ثبت‌شده در پنل'],
                'admin.catalog' => ['layers', 'مدیریت گزینه‌های قابل انتخاب در فرم‌ها'],
            ];
        @endphp
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($items as $item)
                @php([$icon, $detail] = $details[$item['route']] ?? ['sliders-horizontal', null])
                <li class="min-w-0">
                    <a href="{{ route($item['route']) }}" class="flex h-full items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 hover:border-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-800">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-green-100 text-green-800"><x-line-icon :name="$icon" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold text-gray-900">{{ $item['label'] }}</span>
                            @if ($detail)
                                <span class="mt-1 block text-xs leading-6 text-gray-600">{{ $detail }}</span>
                            @endif
                        </span>
                        <x-line-icon name="chevron-left" class="!size-4 shrink-0 text-green-800" />
                    </a>
                </li>
            @empty
                <li class="rounded-2xl border border-gray-200 bg-white px-5 py-12 text-center text-sm text-gray-600 md:col-span-2 xl:col-span-3">تنظیماتی برای سطح دسترسی شما در دسترس نیست.</li>
            @endforelse
        </ul>
    </div>
</x-app-layout>
