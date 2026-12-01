<x-app-layout>
    <div class="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6">
        <a wire:navigate href="{{ $greenhouse->trashed() ? route('dashboard') : route('greenhouses.show', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">{{ $greenhouse->name }}</a>
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">گزارش‌های تخصصی</h1>
            <div class="flex flex-wrap items-center gap-2">
                @if (auth()->user()->isSeniorExpert())
                    <a wire:navigate href="{{ route('admin.report-branding') }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 bg-white px-3 text-sm font-semibold text-green-900">تنظیم سربرگ</a>
                @endif
                @if (!$greenhouse->trashed() && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::WriteReports))
                    <a wire:navigate href="{{ route('reports.create', $greenhouse) }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white"><x-line-icon name="clipboard" />گزارش جدید</a>
                @endif
            </div>
        </header>
        @if ($greenhouse->customer_id)
            <nav aria-label="دامنه آرشیو" class="flex flex-wrap gap-2">
                <a wire:navigate href="{{ route('reports.index', $greenhouse) }}" @unless($customerArchive) aria-current="page" @endunless class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-green-900 aria-[current=page]:bg-green-100">این گلخانه</a>
                <a wire:navigate href="{{ route('reports.index', ['greenhouse' => $greenhouse, 'customer' => 1]) }}" @if($customerArchive) aria-current="page" @endif class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-green-900 aria-[current=page]:bg-green-100">پرونده مشتری</a>
            </nav>
        @endif
        <ul class="divide-y divide-gray-200 rounded-2xl border border-gray-200 bg-white">
            @forelse ($reports as $report)
                <li>
                    <a wire:navigate href="{{ route('reports.show', [$report->greenhouse_id, $report]) }}" class="flex min-h-16 flex-wrap items-center justify-between gap-2 px-4 py-3 text-green-900 hover:bg-green-50">
                        <bdi class="text-sm font-bold">{{ $report->number }}</bdi>
                        <span class="text-sm text-gray-700">@if ($customerArchive) {{ $report->greenhouse?->name }} · @endif {{ $report->versions_count }} نسخه · ایجاد در {{ \App\Support\JalaliDate::fromGregorian($report->created_at->copy()->setTimezone('Asia/Tehran')) }}</span>
                    </a>
                </li>
            @empty
                <li class="p-4 text-sm text-gray-600">هنوز گزارشی در این پرونده ثبت نشده است.</li>
            @endforelse
        </ul>
        {{ $reports->links() }}
    </div>
</x-app-layout>
