<?php

namespace App\Http\Controllers;

use App\Models\Greenhouse;
use App\Models\ReportLink;
use App\Models\ReportVersion;
use App\Services\ActivityLogger;
use App\Services\ReportWorkspace;
use App\Support\Mobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicReportController extends Controller
{
    public function __construct(private ReportWorkspace $workspace) {}

    public function show(Request $request, string $token, ActivityLogger $audit): Response
    {
        $link = $this->available($token);
        $greenhouse = $this->staffGreenhouse($request, $link);
        $version = $greenhouse || $this->unlocked($request, $link) ? $link->version : null;
        $canSeeLabs = ! $greenhouse || Gate::allows('viewLabResults', $greenhouse);
        if ($greenhouse) {
            $audit->log($greenhouse, 'report_viewed', description: $version->report->number.'/'.$version->number);
        } elseif ($link->recipient_id !== null && ! $request->session()->get('report-access.'.$link->id)) {
            $this->log($link, $audit, 'report_link_opened');
            $request->session()->put('report-access.'.$link->id, true);
        }

        return response()->view('reports.public', compact('version', 'token', 'canSeeLabs'), 200, self::headers());
    }

    public function unlock(Request $request, string $token, ActivityLogger $audit): RedirectResponse
    {
        $link = $this->available($token);
        $key = 'report-code:'.$link->id;
        if ($this->unlocked($request, $link)) {
            return redirect()->route('public-reports.show', $token)->withHeaders(self::headers());
        }
        abort_if(RateLimiter::tooManyAttempts($key, 20), 429);
        RateLimiter::hit($key, 900);
        $input = $request->input('code');
        $code = is_string($input) && strlen($input) <= 32 ? Mobile::latinDigits($input) : '';

        if (! preg_match('/^[0-9]{8}$/D', $code) || ! hash_equals($link->code, $code)) {
            return redirect()->route('public-reports.show', $token)->withErrors(['code' => 'کلید واردشده درست نیست.'])->withHeaders(self::headers());
        }

        $request->session()->regenerate();
        $request->session()->put('report-access.'.$link->id, true);
        $this->log($link, $audit, 'report_link_opened');

        return redirect()->route('public-reports.show', $token)->withHeaders(self::headers());
    }

    public function asset(Request $request, string $token, string $asset, ActivityLogger $audit): StreamedResponse
    {
        $link = $this->available($token);
        $greenhouse = $this->staffGreenhouse($request, $link);
        abort_unless($greenhouse || $this->unlocked($request, $link), 404);
        $response = self::file($link->version, $asset);
        if (isset($link->version->content['assets'][$asset])) {
            if ($greenhouse) {
                $audit->log($greenhouse, 'report_attachment_downloaded', description: $link->version->report->number.'/'.$link->version->number);
            } else {
                $this->log($link, $audit, 'report_attachment_downloaded');
            }
        }

        return $response;
    }

    public static function file(ReportVersion $version, string $key): StreamedResponse
    {
        $asset = $version->content['assets'][$key] ?? $version->content['branding'][$key] ?? null;
        $storage = Storage::disk('local');
        abort_unless($asset && $storage->exists($asset['path']), 404);
        $image = str_starts_with($asset['mime'], 'image/');

        return $storage->response(
            $asset['path'],
            $asset['name'],
            self::headers() + ['Content-Type' => $asset['mime']],
            $image ? 'inline' : 'attachment',
        );
    }

    private function available(string $token): ReportLink
    {
        return ReportLink::available()->where('token', $token)->firstOrFail();
    }

    private function unlocked(Request $request, ReportLink $link): bool
    {
        return $link->recipient_id !== null || $request->session()->get('report-access.'.$link->id) === true;
    }

    private function staffGreenhouse(Request $request, ReportLink $link): ?Greenhouse
    {
        $user = $request->user();
        if (! $user?->canUseWorkspace()) {
            return null;
        }

        $greenhouse = Greenhouse::withTrashed()->findOrFail($link->version->report->greenhouse_id);

        return $this->workspace->canView($user, $greenhouse) ? $greenhouse : null;
    }

    private function log(ReportLink $link, ActivityLogger $audit, string $event): void
    {
        $report = $link->version->report;
        $greenhouse = Greenhouse::withTrashed()->findOrFail($report->greenhouse_id);
        $audit->log($greenhouse, $event, description: $report->number.'/'.$link->version->number, anonymous: true);
    }

    private static function headers(): array
    {
        return [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
        ];
    }
}
