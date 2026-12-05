<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | هوکارو</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f7f7f8; color: #1f2937; font: 1rem/1.8 Tahoma, sans-serif; }
        main { box-sizing: border-box; width: min(28rem, calc(100% - 2rem)); border: 1px solid #e5e7eb; border-radius: 1rem; background: white; padding: clamp(1.25rem, 5vw, 2rem); }
        h1 { margin: 0; font-size: 1.25rem; }
        p { margin: .5rem 0 1rem; }
        a { display: inline-flex; align-items: center; min-height: 44px; color: #14532d; text-underline-offset: .2rem; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $title }}</h1>
        <p>{{ $guidance }}</p>
        <a href="{{ $status === 419 ? route('login') : route('home') }}">{{ $status === 419 ? 'رفتن به صفحه ورود' : 'بازگشت به صفحه اصلی' }}</a>
    </main>
</body>
</html>
