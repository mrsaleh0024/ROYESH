@php
    $document = $version->content;
    $number = $version->report->number;
@endphp
<article class="report-document" aria-labelledby="report-document-heading">
    <header class="report-document-header">
        <div>
            <h2 id="report-document-heading">گزارش تخصصی گلخانه</h2>
            <p><bdi>{{ $number }}</bdi> · نسخه {{ $version->number }}</p>
        </div>
        <div class="report-document-brand">
            @if (isset($document['branding']['logo']))
                <img class="report-brand-image" src="{{ $assetUrl('logo') }}" alt="">
            @else
                <img class="report-default-logo" src="{{ asset(config('branding.logo')) }}" alt="" width="96" height="34">
            @endif
            <span>{{ config('branding.name') }}</span>
        </div>
    </header>
    <dl class="report-metadata">
        <div><dt>گلخانه</dt><dd>{{ $document['greenhouse_name'] }}</dd></div>
        <div><dt>مشتری</dt><dd>{{ $document['customer_name'] }}</dd></div>
        <div><dt>کارشناس</dt><dd>{{ $document['expert_name'] }}</dd></div>
        <div><dt>تاریخ گزارش</dt><dd><bdi>{{ \App\Support\JalaliDate::fromGregorian($version->report_date) }}</bdi></dd></div>
        @if ($primaryVisit = $document['primary_visit'] ?? null)
            <div><dt>بازدید اصلی</dt><dd>{{ $primaryVisit['type'] }} @if ($primaryVisit['date']) · {{ \App\Support\JalaliDate::fromGregorian($primaryVisit['date']) }} @endif</dd></div>
        @endif
    </dl>
    @foreach (['findings' => 'یافته‌ها', 'conclusion' => 'جمع‌بندی', 'recommendation' => 'اقدامات توصیه‌شده', 'follow_up' => 'موعد یا شرط پیگیری'] as $field => $label)
        @if (filled($document[$field] ?? null))
            <section class="report-section"><h3>{{ $label }}</h3><p>{{ $document[$field] }}</p></section>
        @endif
    @endforeach
    @if (!empty($document['references']))
        <section class="report-section">
            <h3>بازدیدهای مرتبط</h3>
            <ul>
                @foreach ($document['references'] as $visit)
                    <li>{{ $visit['type'] }} @if ($visit['date']) · {{ \App\Support\JalaliDate::fromGregorian($visit['date']) }} @endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($canSeeLabs && (filled($document['lab_results'] ?? null) || !empty($document['samples'])))
        <section class="report-section">
            <h3>آزمایش‌ها و نمونه‌های مرتبط</h3>
            @if (filled($document['lab_results'] ?? null))
                <p>{{ $document['lab_results'] }}</p>
            @endif
            @if (!empty($document['samples']))
                <ul>
                    @foreach ($document['samples'] as $sample)
                        <li>{{ $sample['title'] }} {{ $sample['sample_code'] ? '· '.$sample['sample_code'] : '' }}</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
    @if (!empty($document['assets']))
        <section class="report-section">
            <h3>عکس‌ها و پیوست‌ها</h3>
            <ul class="report-assets">
                @foreach ($document['assets'] as $key => $asset)
                    <li>
                        @if (str_starts_with($asset['mime'], 'image/'))
                            <img loading="lazy" src="{{ $assetUrl($key) }}" alt="{{ $asset['name'] }}">
                        @endif
                        <a download href="{{ $assetUrl($key) }}">{{ $asset['name'] }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (isset($document['branding']['stamp']) || isset($document['branding']['signature']))
        <footer class="report-signoff">
            @foreach (['stamp' => 'مهر', 'signature' => 'امضا'] as $key => $label)
                @if (isset($document['branding'][$key]))
                    <img class="report-brand-image" src="{{ $assetUrl($key) }}" alt="{{ $label }}">
                @endif
            @endforeach
        </footer>
    @endif
</article>
