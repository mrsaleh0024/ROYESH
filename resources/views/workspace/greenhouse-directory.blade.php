<x-app-layout title="گلخانه‌ها">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading :title="$archived ? 'آرشیو گلخانه‌ها' : 'گلخانه‌ها'" icon="warehouse" :count="$greenhouses->total().' گلخانه'">
            @if (!$archived && auth()->user()->can('create', \App\Models\Greenhouse::class))
                <a href="{{ route('greenhouses.create') }}" class="ms-auto inline-flex min-h-11 items-center gap-2 rounded-xl border border-green-800 bg-transparent px-3 text-sm font-semibold text-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-800">
                    <span aria-hidden="true" class="text-xl leading-none">+</span> افزودن گلخانه جدید
                </a>
            @endif
        </x-workspace-page-heading>

        @if ($canOpenArchive)
            <nav class="inline-flex rounded-lg border border-gray-200 bg-gray-50 text-sm" aria-label="وضعیت پرونده‌ها">
                <a href="{{ route('greenhouses.index') }}" @if (!$archived) aria-current="page" @endif class="inline-flex min-h-11 items-center rounded-s-lg px-3 text-gray-700 hover:bg-gray-100 aria-[current=page]:bg-white aria-[current=page]:font-bold aria-[current=page]:text-green-900">گلخانه‌ها</a>
                <a href="{{ route('greenhouses.index', ['archived' => 1]) }}" @if ($archived) aria-current="page" @endif class="inline-flex min-h-11 items-center rounded-e-lg border-s border-gray-200 px-3 text-gray-700 hover:bg-gray-100 aria-[current=page]:bg-white aria-[current=page]:font-bold aria-[current=page]:text-green-900">آرشیو</a>
            </nav>
        @endif
        @if (session('greenhouse_notice'))
            <p role="status" class="rounded-xl bg-green-50 p-3 text-green-900">{{ session('greenhouse_notice') }}</p>
        @endif

        @unless ($archived)
            <div class="flex max-w-lg items-center gap-2">
                <form method="GET" action="{{ route('greenhouses.index') }}" role="search" class="relative min-w-0 flex-1">
                    @foreach ($filters as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label for="directory-search" class="sr-only">جست‌وجوی گلخانه‌ها</label>
                    <input id="directory-search" type="search" name="q" value="{{ $search }}" maxlength="150" placeholder="{{ $showOwners ? 'نام گلخانه، مالک یا کد' : 'نام یا کد گلخانه' }}" class="block h-11 w-full rounded-xl border-gray-300 pe-12 text-base focus:border-green-800 focus:ring-green-800 sm:text-sm">
                    <button type="submit" aria-label="جست‌وجو" class="absolute inset-y-0 end-0 grid w-11 place-items-center rounded-e-xl text-green-900 hover:bg-green-50 focus-visible:outline focus-visible:outline-green-800">
                        <svg aria-hidden="true" class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5 5"/></svg>
                    </button>
                </form>
                <x-greenhouse-filters :filters="$filters" :options="$filterOptions" :search="$search" :can-view-contact="$showOwners" :can-see-visits="$canSeeVisits" />
            </div>
            @if ($search !== '')
                <a href="{{ route('greenhouses.index', $filters) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-900 underline">پاک کردن جست‌وجو</a>
            @endif
            @error('visit_from') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
            @error('visit_to') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
        @endunless

        @include('workspace.greenhouse-cards', ['records' => $greenhouses])
        {{ $greenhouses->links() }}
    </div>
</x-app-layout>
