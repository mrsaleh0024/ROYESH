<x-app-layout title="تنظیمات پیامک">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="تنظیمات پیامک" icon="layers" />
        <section class="max-w-2xl space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold">روش ارسال</h2>
                <span class="rounded-lg bg-gray-50 px-3 py-1 text-sm text-green-900">لاگ آزمایشی</span>
            </div>
            <p class="text-sm leading-7 text-gray-700">آزمون یک پیام نمونه در لاگ سرور ثبت می‌کند و نیازی به شماره همراه یا کلید سرویس ندارد.</p>
            <form method="post" action="{{ route('admin.sms-settings.test') }}">
                @csrf
                <button class="min-h-11 rounded-xl bg-green-800 px-4 text-sm font-semibold text-white hover:bg-green-900">آزمون ثبت در لاگ</button>
                @error('connection') <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                @if (session('sms_notice')) <p role="status" class="mt-2 text-sm text-green-900">{{ session('sms_notice') }}</p> @endif
            </form>
        </section>
    </div>
</x-app-layout>
