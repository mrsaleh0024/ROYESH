<x-app-layout>
    <x-slot:title>منابع بانک دانش</x-slot:title>
    <div class="mx-auto grid max-w-4xl gap-4 px-4 py-6 sm:px-6">
        <h1 class="text-2xl font-bold">منابع بانک دانش</h1>
        <form method="GET" action="{{ route('assistant.sources') }}" data-navigate-search class="grid gap-3 rounded-2xl border border-gray-200 bg-white p-4">
            <label class="grid gap-1 text-sm font-bold" for="source-search">جست‌وجوی منابع
                <input id="source-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100"
                    placeholder="نام یا کد گلخانه، شماره منبع یا علامت" class="min-h-11 min-w-0 rounded-xl border-gray-300 text-base font-normal">
            </label>
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="grid gap-1 text-sm font-bold">وضعیت منبع
                    <span class="relative block">
                    <select name="status" class="min-h-11 w-full min-w-0 appearance-none rounded-xl border-gray-300 bg-none pe-9 ps-3 text-base font-normal">
                        @foreach (['' => 'همه وضعیت‌ها', 'included' => 'در بانک دانش', 'outside' => 'خارج از بانک دانش', 'excluded' => 'خارج‌شده دستی', 'inactive' => 'غیرفعال'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <span aria-hidden="true" class="pointer-events-none absolute end-4 top-1/2 size-2 -translate-y-3/4 rotate-45 border-b-2 border-r-2 border-gray-600"></span>
                    </span>
                </label>
                <label class="grid gap-1 text-sm font-bold">نوع منبع
                    <span class="relative block">
                    <select name="kind" class="min-h-11 w-full min-w-0 appearance-none rounded-xl border-gray-300 bg-none pe-9 ps-3 text-base font-normal">
                        <option value="">همه نوع‌ها</option>
                        @foreach (\App\Models\AssistantSource::LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['kind'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <span aria-hidden="true" class="pointer-events-none absolute end-4 top-1/2 size-2 -translate-y-3/4 rotate-45 border-b-2 border-r-2 border-gray-600"></span>
                    </span>
                </label>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="min-h-11 rounded-xl bg-green-900 px-4 text-sm font-bold text-white hover:bg-green-800">اعمال فیلتر</button>
                @if (array_filter($filters))
                    <a wire:navigate href="{{ route('assistant.sources') }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 px-3 text-sm font-semibold text-gray-800 hover:bg-gray-50">پاک کردن فیلترها</a>
                @endif
            </div>
        </form>
        @if (session('assistant_status'))<p role="status" class="rounded-xl bg-green-50 p-3 text-sm">{{ session('assistant_status') }}</p>@endif
        <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
            @forelse ($sources as $source)
                <li class="flex flex-wrap items-center justify-between gap-2 p-4">
                    <div class="grid gap-1">
                        <strong class="text-sm">{{ \App\Models\AssistantSource::LABELS[$source->kind] }}</strong>
                        @can('view', $source->greenhouse)
                            <p class="text-sm text-gray-700">{{ $source->greenhouse->name }} · {{ $source->greenhouse->greenhouse_code }}</p>
                        @endcan
                        <p class="flex flex-wrap items-center gap-2 text-xs text-gray-700">
                            <span>منبع {{ $source->id }}</span>
                            <span @class(['rounded-full px-2 py-1 font-semibold', 'bg-green-100 text-green-950' => $source->eligible && !$source->excluded, 'bg-amber-100 text-amber-950' => $source->excluded, 'bg-gray-100 text-gray-800' => !$source->eligible && !$source->excluded])>{{ $source->excluded ? 'خارج‌شده دستی' : ($source->eligible ? 'در بانک دانش' : 'غیرفعال') }}</span>
                        </p>
                        @if ($source->eligible && !$source->excluded && $source->embedding_error)
                            <p class="text-xs font-semibold leading-6 text-red-800">{{ \App\Services\AssistantGateway::errorLabel($source->embedding_error) }}</p>
                        @elseif ($source->eligible && !$source->excluded && $source->embedding_recovered_at?->gte(now()->subDay()))
                            <p class="text-xs font-semibold text-green-900">خطای امبدینگ برطرف شد.</p>
                        @endif
                        @if ($source->confirmed_by)<p class="text-xs font-semibold text-green-900">تجربه تأییدشده</p>@endif
                    </div>
                    @if ($source->kind === 'issue' && $source->eligible && !$source->excluded && !$source->confirmed_by && filled($source->facts['actions'] ?? []) && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::ViewVisits))
                        @can('view', $source->greenhouse)
                            <form method="POST" action="{{ route('assistant.sources.confirm', $source) }}">
                                @csrf
                                <input type="hidden" name="fingerprint" value="{{ $source->fingerprint }}">
                                <button class="min-h-11 rounded-xl border border-green-700 px-3 text-sm font-semibold text-green-950">تأیید به‌عنوان تجربه</button>
                            </form>
                        @endcan
                    @endif
                    <form method="POST" action="{{ route('assistant.sources.update', $source) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="excluded" value="{{ $source->excluded ? 0 : 1 }}">
                        <button @class(['inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm font-bold', 'border-transparent bg-green-900 text-white hover:bg-green-800' => $source->excluded, 'border-amber-300 bg-amber-50 text-amber-950 hover:bg-amber-100' => !$source->excluded])>
                            <span aria-hidden="true" class="text-base">{{ $source->excluded ? '↶' : '−' }}</span>
                            {{ $source->excluded ? 'بازگرداندن منبع' : ($source->eligible ? 'خارج کردن منبع' : 'حذف از دستیار') }}
                        </button>
                    </form>
                </li>
            @empty
                <li class="p-4 text-sm text-gray-700">{{ array_filter($filters) ? 'منبعی با این فیلترها پیدا نشد.' : 'هنوز منبعی آماده نشده است.' }}</li>
            @endforelse
        </ul>
        {{ $sources->links() }}
    </div>
</x-app-layout>
