<x-guest-layout>
    <h1 class="mb-5 text-center text-xl font-bold text-gray-900">فعال‌سازی دعوت همکاری</h1>

    @if ($token)
        <form method="POST" action="{{ route('invitations.store', $token) }}" class="space-y-4">
        @csrf
        <x-auth.input label="رمز عبور جدید" name="password" type="password" autocomplete="new-password" required />
        <x-auth.input label="تکرار رمز عبور" name="password_confirmation" type="password" autocomplete="new-password" required />
        <button class="min-h-11 w-full rounded-xl bg-green-700 px-4 py-3 font-semibold text-white" type="submit">فعال‌سازی حساب</button>
        </form>
    @else
        <p class="text-center text-sm leading-7 text-gray-700">این لینک در دسترس نیست. برای دریافت لینک جدید با کارشناس ارشد تماس بگیرید.</p>
        <a href="{{ route('login') }}" class="mt-4 block text-center text-sm font-semibold text-green-800">رفتن به صفحه ورود</a>
    @endif
</x-guest-layout>
