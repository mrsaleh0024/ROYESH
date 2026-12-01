<x-app-layout>
    @include('reports.document-styles')
    @php
        $permissions = \App\Enums\WorkspacePermission::class;
        $actor = auth()->user();
        $arguments = [$greenhouse, $report];
        $latestFinal = $versions->first(fn ($item) => $item->finalized_at);
        $button = 'inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-3 text-sm font-semibold text-green-900 hover:bg-green-50';
        $assetUrl = fn ($key) => route('reports.asset', [$greenhouse, $report, $version->number, $key]);
    @endphp
    <div class="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6">
        <a wire:navigate href="{{ route('reports.index', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">گزارش‌های {{ $greenhouse->name }}</a>
        @include('reports.feedback')
        <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-bold">گزارش <bdi>{{ $report->number }}</bdi></h1>
                <span class="rounded-full bg-green-50 px-3 py-1 text-sm font-semibold text-green-900">{{ $version->finalized_at ? 'نهایی' : 'پیش‌نویس' }}</span>
            </div>
            @if ($versions->count() > 1)
                <nav class="flex flex-wrap gap-2" aria-label="نسخه‌های گزارش">
                    @foreach ($versions as $item)
                        <a wire:navigate href="{{ route('reports.show', ['greenhouse' => $greenhouse, 'report' => $report, 'version' => $item->number]) }}" @if ($item->id === $version->id) aria-current="page" @endif class="{{ $button }} aria-[current=page]:border-green-700 aria-[current=page]:bg-green-50">نسخه {{ $item->number }}{{ $item->finalized_at ? '' : ' · پیش‌نویس' }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="flex flex-wrap gap-2">
                @if (!$version->finalized_at && !$greenhouse->trashed())
                    @if ($actor->hasWorkspacePermission($permissions::WriteReports))
                        <a wire:navigate href="{{ route('reports.edit', $arguments) }}" class="{{ $button }}">ویرایش پیش‌نویس</a>
                    @endif
                    @if ($actor->hasWorkspacePermission($permissions::FinalizeReports))
                        <form method="POST" action="{{ route('reports.finalize', $arguments) }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $version->number }}">
                            <button class="min-h-11 rounded-xl bg-green-700 px-3 text-sm font-semibold text-white hover:bg-green-800">نهایی‌سازی گزارش</button>
                        </form>
                    @endif
                @elseif (!$greenhouse->trashed() && $version->id === $versions->first()->id && $actor->hasWorkspacePermission($permissions::WriteReports))
                    <form method="POST" action="{{ route('reports.revise', $arguments) }}">
                        @csrf
                        <button class="{{ $button }}">ساخت نسخه اصلاحی</button>
                    </form>
                @endif
            </div>
        </section>

        @if ($version->finalized_at && $actor->hasWorkspacePermission($permissions::ShareReports))
            <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5" aria-labelledby="report-delivery">
                <h2 id="report-delivery" class="font-bold">لینک مشتری و پیامک</h2>
                @if ($link)
                    <p class="text-sm text-gray-700">لینک فعال است. کلید مشاهده همراه پیامک ثبت می‌شود.</p>
                    <div class="space-y-1">
                        <label for="report-public-url" class="text-sm font-semibold text-gray-700">نشانی لینک مشتری</label>
                        <input id="report-public-url" type="text" value="{{ $link->publicUrl() }}" readonly dir="ltr" class="block w-full min-w-0 rounded-xl border-gray-300 bg-gray-50 px-3 py-2 text-left text-sm text-gray-800">
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('public-reports.show', $link->token, false) }}" class="{{ $button }}">مشاهده گزارش بدون کلید</a>
                        @unless ($greenhouse->trashed())
                        <form method="POST" action="{{ route('reports.sms', [...$arguments, $link->id]) }}" x-data x-on:submit="if (!confirm('پیامک این گزارش برای شماره ثبت‌شده گلخانه‌دار آماده شود؟')) $event.preventDefault()">
                            @csrf
                            <button class="min-h-11 rounded-xl bg-green-700 px-3 text-sm font-semibold text-white hover:bg-green-800">ارسال پیامک گزارش</button>
                        </form>
                        @endunless
                        <form method="POST" action="{{ route('reports.revoke', [...$arguments, $link->id]) }}" x-data x-on:submit="if (!confirm('دسترسی مشتری از طریق این لینک قطع شود؟')) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button class="{{ $button }} text-red-800">لغو لینک</button>
                        </form>
                    </div>
                    @if ($link->last_sms_at)
                        <p class="text-sm text-gray-600">آخرین اقدام ارسال · {{ \App\Support\JalaliDate::fromGregorian($link->last_sms_at->copy()->setTimezone('Asia/Tehran')) }} <bdi>{{ $link->last_sms_at->copy()->setTimezone('Asia/Tehran')->format('H:i') }}</bdi></p>
                    @endif
                @elseif (!$greenhouse->trashed() && $latestFinal?->id === $version->id)
                    <p class="text-sm text-gray-700">{{ $activeVersion ? 'صدور لینک این نسخه، لینک نسخه قبلی را لغو می‌کند.' : 'با صدور لینک، کلید مشاهده خودکار ساخته می‌شود.' }}</p>
                    <form method="POST" action="{{ route('reports.issue', $arguments) }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version->number }}">
                        <button class="{{ $button }}">{{ $activeVersion ? 'انتشار اصلاحیه و صدور لینک' : 'صدور لینک مشتری' }}</button>
                    </form>
                @else
                    <p class="text-sm text-gray-600">برای این نسخه لینک فعالی وجود ندارد.</p>
                @endif
            </section>
        @endif

        @include('reports.document')
    </div>
</x-app-layout>
