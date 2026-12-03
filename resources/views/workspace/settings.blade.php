<x-app-layout title="تنظیمات">
    <div class="space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <h1>تنظیمات</h1>
        <ul class="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
            @php($items = collect(config('navigation.settings'))->filter(fn ($item) =>
                (empty($item['roles']) || auth()->user()->hasAnyRole($item['roles']))
                && (empty($item['permission']) || auth()->user()->hasWorkspacePermission($item['permission']))))
            @forelse ($items as $item)
                    <li><a href="{{ route($item['route']) }}" class="block rounded-lg px-4 py-3 text-sm font-semibold text-green-800 hover:bg-green-50">{{ $item['label'] }}</a></li>
            @empty
                <li class="px-4 py-3 text-sm text-gray-700">تنظیماتی برای سطح دسترسی شما در دسترس نیست.</li>
            @endforelse
        </ul>
    </div>
</x-app-layout>
