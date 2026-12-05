<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <x-favicon />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>گزارش تخصصی گلخانه | {{ config('branding.name') }}</title>
    @vite(['resources/css/fonts.css', 'resources/css/form-feedback.css', 'resources/js/form-feedback.js'])
    @include('reports.document-styles')
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: #f4f7f5; color: #18251e; font: 1rem/1.75 Vazirmatn, Tahoma, sans-serif; }
        main { width: min(100%, 48rem); margin: auto; padding: 1rem; }
        .unlock { width: min(100%, 26rem); margin: clamp(2rem, 10vh, 6rem) auto; }
        label { display: block; margin-block: 1rem .35rem; font-weight: bold; }
        input, button { font: inherit; min-height: 2.75rem; border-radius: .65rem; }
        input { width: 100%; border: 1px solid #64786a; padding: .5rem; text-align: center; }
        button { border: 0; background: #166534; color: white; padding: .4rem 1rem; cursor: pointer; }
        .unlock button { width: 100%; margin-block-start: .75rem; }
        .print-button { margin-block-end: .75rem; }
        .error { color: #991b1b; font-size: .9rem; }
        @media screen and (prefers-reduced-motion: no-preference) {
            main:not(:focus-within) { animation: report-entry 150ms ease-out; }
            @keyframes report-entry { from { opacity: .88; } to { opacity: 1; } }
        }
        @media print { body { background: white; } main { padding: 0; width: auto; } }
    </style>
</head>
<body>
    <main>
        @if ($version)
            <button type="button" class="print-button report-no-print" onclick="window.print()">چاپ گزارش</button>
            @include('reports.document', ['assetUrl' => fn ($key) => route('public-reports.asset', [$token, $key])])
        @else
            <section class="report-document unlock">
                <h2>مشاهده گزارش گلخانه</h2>
                <p>کلید ۸ رقمی همراه پیامک را وارد کنید.</p>
                <form method="POST" action="{{ route('public-reports.unlock', $token) }}">
                    @csrf
                    <label for="report-code">کلید مشاهده</label>
                    <input id="report-code" name="code" dir="ltr" inputmode="numeric" autocomplete="off" maxlength="8" required @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code') <p data-field-error="code" role="alert" id="code-error" class="error">{{ $message }}</p> @enderror
                    <button type="submit">مشاهده گزارش</button>
                </form>
            </section>
        @endif
    </main>
</body>
</html>
