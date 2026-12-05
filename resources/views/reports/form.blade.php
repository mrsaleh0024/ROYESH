<x-app-layout>
    @php
        $fieldClass = 'block w-full rounded-xl border-gray-300 text-sm focus:border-green-700 focus:ring-green-700';
        $canSeeVisits = auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::ViewVisits);
        $visitLabels = $visits->mapWithKeys(fn ($visit) => [$visit->id => \App\Models\Visit::TYPES[$visit->type].' · '.($visit->visited_at ? \App\Support\JalaliDate::fromGregorian($visit->visited_at->copy()->setTimezone('Asia/Tehran')) : $visit->id)]);
        $defaultDate = \App\Support\JalaliDate::fromGregorian($draft?->report_date ?? now('Asia/Tehran'));
        $editorFields = ['findings' => 'یافته‌ها', 'conclusion' => 'جمع‌بندی', 'recommendation' => 'شرح اقدامات توصیه‌شده', 'follow_up' => 'موعد یا شرط پیگیری'];
    @endphp
    <div data-error-scope class="mx-auto w-full min-w-0 space-y-4 px-4 py-6 sm:px-6">
        <a href="{{ $report ? route('reports.show', [$greenhouse, $report]) : route('reports.index', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">بازگشت به گزارش‌ها</a>
        <header>
            <h1 class="text-2xl font-bold">{{ $draft ? 'ویرایش پیش‌نویس' : 'گزارش جدید' }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $greenhouse->name }} · {{ $content['customer_name'] ?? $greenhouse->customer?->full_name ?? 'مشتری جدید' }} · {{ $content['expert_name'] ?? auth()->user()->name }}</p>
        </header>
        @include('reports.feedback')
        <form method="POST" enctype="multipart/form-data" action="{{ $report ? route('reports.update', [$greenhouse, $report]) : route('reports.store', $greenhouse) }}" class="space-y-4"
              x-data="{ preparing: false, suggestion: null, notice: '', generatedFindings: @js(old('findings') === null ? ($content['findings'] ?? null) : null), generatedRecommendation: @js(old('recommendation') === null ? ($content['recommendation'] ?? null) : null), latestRequest: 0 }">
            @csrf
            @if ($report)
                @method('PUT')
            @endif
            <section class="grid gap-4 rounded-2xl border border-gray-200 bg-white p-4 sm:grid-cols-2 sm:p-6">
                @if (!$report && !$greenhouse->customer_id)
                    <label class="grid gap-2 text-sm font-semibold sm:col-span-2">
                        نام مشتری
                        <input name="customer_name" value="{{ old('customer_name') }}" required maxlength="120" class="{{ $fieldClass }}">
                    </label>
                @endif
                <x-jalali-calendar name="report_date" label="تاریخ گزارش" :value="old('report_date', $defaultDate)" />
                @if ($canSeeVisits)
                    <label class="grid gap-2 text-sm font-semibold">
                        بازدید اصلی <span class="sr-only">اختیاری</span>
                        <select x-ref="reportVisit" name="visit_id" class="{{ $fieldClass }}" @change="suggestion = null; notice = ''" @unless($draft)
                            data-source-url="{{ route('reports.visit-source', [$greenhouse, 0]) }}"
                            x-on:change="
                                const select = $el;
                                const chosen = select.value;
                                const request = ++latestRequest;
                                const findings = select.form.elements.namedItem('findings');
                                const recommendation = select.form.elements.namedItem('recommendation');
                                if (findings.value === generatedFindings) findings.value = '';
                                if (recommendation.value === generatedRecommendation) recommendation.value = '';
                                generatedFindings = generatedRecommendation = null;
                                if (!chosen || (findings.value.trim() && recommendation.value.trim())) return;
                                fetch(select.dataset.sourceUrl.replace(/0$/, chosen), { headers: { Accept: 'application/json' } })
                                    .then(response => response.ok ? response.json() : null)
                                    .then(source => {
                                        if (!source || latestRequest !== request) return;
                                        if (!findings.value.trim()) findings.value = generatedFindings = source.findings ?? '';
                                        if (!recommendation.value.trim()) recommendation.value = generatedRecommendation = source.recommendation ?? '';
                                    })
                                    .catch(() => {});
                            "
                        @endunless>
                            <option value="">بدون بازدید اصلی</option>
                            @foreach ($visitLabels as $id => $label)
                                <option value="{{ $id }}" @selected((string) old('visit_id', $selectedVisit) === (string) $id)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="sm:col-span-2 rounded-xl border border-green-100 bg-green-50/60 p-3">
                        <button type="button" class="workspace-button workspace-button--secondary" :disabled="preparing"
                                data-draft-url="{{ route('reports.visit-draft', [$greenhouse, 0]) }}"
                                @click="
                                    const visit = $refs.reportVisit.value;
                                    if (!visit) { $fieldError($refs.reportVisit, 'برای ساخت پیش‌نویس، بازدید اصلی را انتخاب کنید.'); return; }
                                    ++latestRequest;
                                    preparing = true; notice = ''; suggestion = null;
                                    fetch($el.dataset.draftUrl.replace('/0/draft', '/' + visit + '/draft'), {
                                        method: 'POST',
                                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': $el.form.elements._token.value }
                                    }).then(async response => {
                                        const data = await response.json();
                                        if ($refs.reportVisit.value !== visit) { notice = 'بازدید تغییر کرده است. دوباره پیش‌نویس بگیرید.'; return; }
                                        if (!response.ok) { notice = response.status === 422 || response.status === 503 ? data.message : 'درخواست کامل نشد. دوباره تلاش کنید.'; return; }
                                        suggestion = data;
                                    }).catch(() => { notice = 'ارتباط برقرار نشد. دوباره تلاش کنید.'; }).finally(() => { preparing = false; });
                                ">
                            <x-line-icon name="bot" class="!size-4" />
                            <span x-text="preparing ? 'در حال آماده‌سازی…' : 'پیش‌نویس با دستیار'">پیش‌نویس با دستیار</span>
                        </button>
                        <p class="mt-2 text-xs text-gray-600">یادداشت بازدید برای تهیه پیشنهاد به سرویس دستیار فرستاده می‌شود.</p>
                        <p x-cloak x-show="notice" x-text="notice" role="status" class="mt-2 text-sm text-gray-700"></p>
                        <div x-cloak x-show="suggestion" class="mt-3 grid gap-3 rounded-xl bg-white p-3">
                            <h2 class="text-sm font-bold">پیشنهاد دستیار</h2>
                            @foreach ($editorFields as $field => $label)
                                <div x-show="suggestion?.['{{ $field }}']" class="grid gap-1 text-sm">
                                    <span class="font-semibold">{{ $label }}</span>
                                    <p x-text="suggestion?.['{{ $field }}']" class="whitespace-pre-wrap break-words text-gray-700"></p>
                                </div>
                            @endforeach
                            <div class="flex flex-wrap justify-start gap-2">
                                <button type="button" class="workspace-button workspace-button--secondary" @click="suggestion = null">کنار گذاشتن</button>
                                <button type="button" class="workspace-button" @click="
                                    if (!await $confirmAction('بخش‌های متناظر گزارش با متن پیشنهادی جایگزین می‌شوند.', 'جایگزینی متن')) return;
                                    Object.entries(suggestion).forEach(([field, value]) => {
                                        if (value) $el.form.elements.namedItem(field).value = value;
                                    });
                                    suggestion = null; notice = 'پیشنهاد به فرم منتقل شد. می‌توانید متن را ویرایش کنید.';
                                ">انتقال به فرم</button>
                            </div>
                        </div>
                    </div>
                @endif
            </section>
            <section class="grid gap-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                @foreach ($editorFields as $field => $label)
                    <label class="grid gap-2 text-sm font-semibold">
                        {{ $label }}
                        @if ($field === 'follow_up')
                            <input name="{{ $field }}" value="{{ old($field, $content[$field] ?? '') }}" maxlength="500" class="{{ $fieldClass }}" placeholder="مثلاً یک هفته پس از اجرای اقدام">
                        @else
                            <textarea name="{{ $field }}" rows="{{ $field === 'findings' ? 5 : 3 }}" maxlength="{{ $field === 'findings' ? 30000 : 15000 }}" class="{{ $fieldClass }}">{{ old($field, $content[$field] ?? '') }}</textarea>
                        @endif
                    </label>
                @endforeach
                <p class="text-sm text-gray-600">برای نهایی‌سازی، یافته‌ها و جمع‌بندی را کامل کنید. اگر اقدامی توصیه می‌کنید، موعد یا شرط پیگیری آن را بنویسید.</p>
            </section>
            @if ($visits->isNotEmpty() || $canSeeLabs)
                <details @if (!empty($content['references']) || !empty($content['samples']) || filled($content['lab_results'] ?? null) || $errors->hasAny(['references', 'references.*']) || $errors->hasAny(['samples', 'samples.*']) || $errors->has('lab_results')) open @endif class="rounded-2xl border border-gray-200 bg-white p-4 sm:px-6">
                    <summary class="cursor-pointer py-2 text-sm font-bold">بازدیدهای مرتبط و آزمایش‌ها</summary>
                    <div class="mt-3 grid gap-3">
                        @if ($visits->isNotEmpty())
                            <fieldset>
                                <legend class="text-sm font-semibold">بازدیدهای مرتبط</legend>
                                <div class="max-h-52 overflow-y-auto">
                                    @foreach ($visitLabels as $id => $label)
                                        <label class="flex min-h-11 items-center gap-2 text-sm">
                                            <input type="checkbox" name="references[]" value="{{ $id }}" @checked(in_array($id, old('references', array_column($content['references'] ?? [], 'id')))) class="rounded text-green-700"> {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                        @if ($canSeeLabs)
                            <label class="grid gap-2 text-sm font-semibold">
                                نتایج آزمایش قابل انتشار
                                <textarea name="lab_results" rows="3" maxlength="10000" class="{{ $fieldClass }}">{{ old('lab_results', $content['lab_results'] ?? '') }}</textarea>
                            </label>
                            @if ($samples->isNotEmpty())
                                <fieldset>
                                    <legend class="text-sm font-semibold">ارجاع به نمونه‌های قبلی</legend>
                                    <div class="max-h-52 overflow-y-auto">
                                        @foreach ($samples as $sample)
                                            <label class="flex min-h-11 items-center gap-2 text-sm">
                                                <input type="checkbox" name="samples[]" value="{{ $sample->id }}" @checked(in_array($sample->id, old('samples', array_column($content['samples'] ?? [], 'id')))) class="rounded text-green-700">
                                                {{ $sample->title }} {{ $sample->sample_code ? '· '.$sample->sample_code : '' }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endif
                        @endif
                    </div>
                </details>
            @endif
            <details @if (!empty($content['assets']) || $errors->hasAny(['attachments', 'attachments.*']) || $errors->hasAny(['photos', 'photos.*'])) open @endif class="rounded-2xl border border-gray-200 bg-white p-4 sm:px-6">
                <summary class="cursor-pointer py-2 text-sm font-bold">عکس‌ها و پیوست‌های قابل انتشار</summary>
                <div class="mt-3 grid gap-3">
                    <p class="text-sm text-gray-600">فایل‌های انتخاب‌شده پس از صدور لینک در گزارش مشتری دیده می‌شوند.</p>
                    @foreach ($content['assets'] ?? [] as $key => $asset)
                        <label class="flex min-h-11 items-center gap-2 break-all text-sm"><input type="checkbox" name="keep_assets[]" value="{{ $key }}" @checked(in_array($key, old('keep_assets', array_keys($content['assets'])))) class="rounded text-green-700">{{ $asset['name'] }}</label>
                    @endforeach
                    @if ($photos->isNotEmpty())
                        <fieldset>
                            <legend class="text-sm font-semibold">انتخاب از عکس‌های بازدید</legend>
                            <div class="grid max-h-64 grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-4">
                                @foreach ($photos as $photo)
                                    <div class="min-w-0 rounded-lg border border-gray-200 p-2">
                                        <a href="{{ route('visits.photos.show', [$greenhouse, $photo->visit_id, $photo->id]) }}" target="_blank" rel="noopener noreferrer" class="block text-xs font-semibold text-green-800">دیدن عکس {{ $photo->id }}</a>
                                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="photos[]" value="{{ $photo->id }}" @checked(in_array($photo->id, old('photos', []))) class="rounded text-green-700"> افزودن عکس</label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <label class="grid gap-2 text-sm font-semibold">
                        افزودن فایل PDF یا تصویر
                        <input type="file" multiple name="attachments[]" accept="application/pdf,image/jpeg,image/png,image/webp" class="w-full min-w-0 text-sm">
                    </label>
                </div>
            </details>
            <button type="submit" class="workspace-button flex w-full sm:w-fit">ذخیره پیش‌نویس</button>
        </form>
    </div>
</x-app-layout>
