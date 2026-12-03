<x-app-layout>
    <div class="mx-auto w-full min-w-0 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <header class="rounded-2xl border border-green-100 bg-green-50 p-4 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">داشبورد</h1>
                    <p class="mt-1 break-words text-sm text-gray-700">{{ auth()->user()->name }}، خوش آمدید</p>
                </div>
                <a href="{{ route('greenhouses.index') }}" class="workspace-button workspace-button--secondary">
                    <x-line-icon name="warehouse" /> فهرست گلخانه‌ها
                </a>
            </div>
            <div class="mt-5 max-w-2xl" x-data="dashboardSearch(@js($search))" @keydown.escape="clear()">
                <form method="GET" action="{{ route('dashboard') }}" role="search" @submit.prevent="run()">
                    <label for="greenhouse-search" class="block text-sm font-semibold text-gray-900">جست‌وجوی سریع گلخانه</label>
                    <div class="mt-2 flex gap-2">
                        <div class="min-w-0 flex-1">
                            <input id="greenhouse-search" x-ref="input" type="search" name="q" value="{{ $search }}" :value="query"
                                   @input="change($event.target.value)" maxlength="150" dir="auto" autocomplete="off"
                                   aria-controls="dashboard-search-results"
                                   placeholder="{{ $canViewContact ? 'نام گلخانه، نام مالک یا کد' : 'نام یا کد گلخانه' }}"
                                   class="min-h-11 w-full rounded-xl border-gray-300 px-3 text-base focus:border-green-700 focus:ring-green-700 sm:text-sm">
                        </div>
                        <button type="submit" class="workspace-button">جست‌وجو</button>
                    </div>
                </form>
                <div id="dashboard-search-results" class="text-sm" aria-live="polite">
                    @if ($search !== '')
                        <div x-show="!interactive" class="mt-2 overflow-hidden rounded-xl border border-green-100 bg-white">
                            <div class="flex items-center justify-between gap-2 px-3 py-1">
                                <p class="font-semibold text-gray-700">نتایج جست‌وجو</p>
                                <a href="{{ route('dashboard') }}" @click.prevent="clear()" class="inline-flex min-h-11 items-center px-2 font-semibold text-green-800 hover:underline">پاک کردن</a>
                            </div>
                            <ul class="divide-y divide-gray-100 border-t border-gray-100">
                                @forelse ($searchResults as $result)
                                    <li>
                                        <a href="{{ $result['url'] }}" class="flex min-h-11 items-center gap-3 px-3 py-2 hover:bg-green-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-green-700">
                                            <span class="min-w-0 flex-1 break-words font-semibold">{{ $result['name'] }}</span>
                                            <bdi class="shrink-0 text-xs text-gray-600">{{ $result['code'] }}</bdi>
                                            <x-line-icon name="chevron-left" class="!size-4 shrink-0 text-green-800" />
                                        </a>
                                    </li>
                                @empty
                                    <li class="px-3 py-3 text-gray-700">گلخانه‌ای مطابق جست‌وجو پیدا نشد.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                    <div x-cloak x-show="interactive && query.trim()" class="mt-2 overflow-hidden rounded-xl border border-green-100 bg-white" :aria-busy="loading">
                        <div class="flex items-center justify-between gap-2 px-3 py-1">
                            <p class="font-semibold text-gray-700">نتایج جست‌وجو</p>
                            <button type="button" @click="clear()" class="min-h-11 px-2 font-semibold text-green-800 hover:underline">پاک کردن</button>
                        </div>
                        <p x-show="loading" role="status" class="border-t border-gray-100 px-3 py-3 text-gray-600">در حال جست‌وجو…</p>
                        <p x-show="!loading && failed" role="status" class="border-t border-gray-100 px-3 py-3 text-red-800">جست‌وجو انجام نشد. دوباره تلاش کنید.</p>
                        <p x-show="!loading && !failed && results.length === 0" role="status" class="border-t border-gray-100 px-3 py-3 text-gray-700">گلخانه‌ای مطابق جست‌وجو پیدا نشد.</p>
                        <ul x-show="!loading && results.length" class="divide-y divide-gray-100 border-t border-gray-100">
                            <template x-for="result in results" :key="result.id">
                                <li>
                                    <a :href="result.url" class="flex min-h-11 items-center gap-3 px-3 py-2 hover:bg-green-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-green-700">
                                        <span x-text="result.name" class="min-w-0 flex-1 break-words font-semibold"></span>
                                        <bdi x-text="result.code" class="shrink-0 text-xs text-gray-600"></bdi>
                                        <x-line-icon name="chevron-left" class="!size-4 shrink-0 text-green-800" />
                                    </a>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </header>

        <x-dashboard-overview :overview="$overview" />

        @if ($work)
            <x-dashboard-worklist :work="$work" />
        @elseif ($canSeeVisits)
            <a href="{{ route('dashboard', ['work' => 'visits']) }}#worklist" class="workspace-button workspace-button--secondary mt-6">باز کردن میز کار بازدیدها</a>
        @endif
    </div>
</x-app-layout>
