<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PreventSearchIndexing;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(PreventSearchIndexing::class);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
        ]);

        // Already-authenticated users who open /login etc. go to the dashboard.
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['api_key', 'embedding_api_key', 'question', 'previous_questions']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $response->headers->set('X-Robots-Tag', PreventSearchIndexing::DIRECTIVES);
            $status = $response->getStatusCode();

            if (! str_starts_with($response->headers->get('Content-Type', ''), 'text/html')
                || $request->expectsJson()
                || $request->is('api/*')) {
                return $response;
            }

            $feedback = match ($status) {
                400 => ['درخواست قابل انجام نیست', 'به صفحه قبل برگردید و دوباره تلاش کنید.'],
                403 => ['دسترسی محدود است', 'اگر برای انجام این کار به دسترسی نیاز دارید، از مدیر پنل بخواهید دسترسی‌تان را بررسی کند.'],
                404 => ['این صفحه در دسترس نیست', 'نشانی را بررسی کنید یا از صفحه اصلی مسیر دلخواه را باز کنید.'],
                405 => ['این عملیات از این صفحه در دسترس نیست', 'به صفحه اصلی برگردید و عملیات را از مسیر مربوط انجام دهید.'],
                413 => ['حجم فایل‌ها بیش از حد مجاز است', 'به فرم برگردید و فایل کوچک‌تری انتخاب کنید.'],
                419 => ['نشست این صفحه پایان یافته است', 'صفحه را دوباره باز کنید. اگر از حساب خارج شده‌اید، دوباره وارد شوید.'],
                429 => ['تعداد درخواست‌ها زیاد است', 'کمی صبر کنید و دوباره تلاش کنید.'],
                500, 502, 503, 504 => ['درخواست کامل نشد', 'هوکارو موقتاً نتوانست این درخواست را کامل کند. کمی بعد دوباره تلاش کنید.'],
                default => null,
            };

            if ($feedback === null) {
                return $response;
            }

            [$title, $guidance] = $feedback;
            $response->setContent(view('errors.feedback', compact('status', 'title', 'guidance'))->render());
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });
    })->create();
