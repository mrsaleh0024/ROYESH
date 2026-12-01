<x-app-layout>
    <div class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6" dir="rtl">
        <a href="{{ route('dashboard') }}" wire:navigate class="inline-block py-2 text-sm font-semibold text-green-800">بازگشت به گلخانه‌ها</a>
        <section class="rounded-2xl border border-gray-200 bg-white p-5">
            <bdi class="text-sm text-green-800">{{ $greenhouse->greenhouse_code }}</bdi>
            <h1 class="mt-2 text-2xl font-bold">{{ $greenhouse->name }}</h1>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-600">مساحت</dt><dd class="mt-1">{{ $greenhouse->area_m2 ? $greenhouse->area_m2 . ' متر مربع' : 'ثبت نشده' }}</dd></div>
                <div><dt class="text-gray-600">تکمیل پرونده</dt><dd class="mt-1">{{ $greenhouse->completeness_percent }}٪</dd></div>
            </dl>
            <div class="mt-5 flex flex-wrap gap-4 text-sm font-semibold text-green-800">
                <a class="py-2" wire:navigate href="{{ route('greenhouses.zones', $greenhouse) }}">بخش‌ها و تجهیزات</a>
                <a class="py-2" wire:navigate href="{{ route('greenhouses.cultivation', $greenhouse) }}">کشت‌ها و سوابق</a>
                @can('update', $greenhouse)
                    <a class="py-2" wire:navigate href="{{ route('greenhouses.complete', $greenhouse) }}">ویرایش پرونده</a>
                @endcan
            </div>
        </section>

        @can('viewContact', $greenhouse)
            <section class="rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-bold">اطلاعات تماس</h2>
                @if ($contact)
                    <p class="mt-3">{{ $contact->full_name }}</p>
                    <p class="mt-1 break-words"><bdi>{{ $contact->mobile }}</bdi> <bdi>{{ $contact->phone }}</bdi> <bdi>{{ $contact->email }}</bdi></p>
                @endif
                <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $greenhouse->address ?: $contact?->address ?: 'نشانی ثبت نشده است.' }}</p>
            </section>
        @endcan

        @if ($notes !== null)
            <section class="rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-bold">یادداشت‌های داخلی</h2>
                @forelse (array_filter($notes) as $note)
                    <p class="mt-3 whitespace-pre-wrap break-words text-sm">{{ $note }}</p>
                @empty
                    <p class="mt-3 text-sm text-gray-600">یادداشتی ثبت نشده است.</p>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
