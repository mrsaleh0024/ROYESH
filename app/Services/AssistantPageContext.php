<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use Illuminate\Http\Request;

class AssistantPageContext
{
    public function __construct(private ReportWorkspace $reports, private VisitWorkspace $visits) {}

    public function forRoute(Request $request): ?string
    {
        $report = $request->route('report');
        $customer = $request->route('customer');
        $visit = $request->route('visit');
        $version = $request->query('version');

        return match (true) {
            $report instanceof Report => 'reports:'.$report->id.(is_scalar($version) && ctype_digit((string) $version) ? ':'.$version : ''),
            $customer instanceof Customer => 'customers:'.$customer->id,
            $request->routeIs('visits.show', 'visits.edit') && is_scalar($visit) => 'visits:'.$visit,
            $request->routeIs('reports.*') => 'reports',
            $request->routeIs('customers.*') => 'customers',
            $request->routeIs('visits.*') => 'visits',
            $request->routeIs('greenhouses.*') && ! $request->route('greenhouse') => 'greenhouses',
            $request->routeIs('sms.*') => 'sms',
            $request->routeIs('settings.*') => 'settings',
            $request->routeIs('dashboard') => 'dashboard',
            default => null,
        };
    }

    public function normalize(mixed $context): ?string
    {
        return is_string($context) && preg_match('/\A(?:dashboard|greenhouses|sms|settings|reports(?::[1-9][0-9]{0,9}(?::[1-9][0-9]{0,8})?)?|customers(?::[1-9][0-9]{0,9})?|visits(?::[1-9][0-9]{0,9}(?::[1-9][0-9]{0,9})?)?)\z/', $context)
            ? $context : null;
    }

    public function resolve(Request $request, ?string $context, ?Greenhouse $greenhouse): array
    {
        if ($context === null) {
            return [];
        }

        [$page, $id, $number] = array_pad(explode(':', $context), 3, null);
        $label = match ($page) {
            'reports' => 'گزارش‌ها',
            'customers' => 'مشتریان',
            'visits' => 'بازدیدها و مشکلات',
            'greenhouses' => 'گلخانه‌ها',
            'sms' => 'پیامک',
            'settings' => 'تنظیمات',
            default => 'داشبورد',
        };
        $scope = ['page' => $page, 'label' => $label];
        if ($id === null) {
            return $scope;
        }

        $user = $request->user();
        if ($page === 'customers') {
            $customer = Customer::visibleTo($user)->find($id);
            abort_unless($customer && $user->can('view', $customer), 404);

            return $scope + ['record' => ['name' => $customer->full_name, 'code' => $customer->customer_code]];
        }

        abort_unless($greenhouse, 404);
        if ($page === 'reports') {
            abort_unless($this->reports->canView($user, $greenhouse), 403);
            $report = Report::query()->where('greenhouse_id', $greenhouse->id)->findOrFail($id);
            $version = $number === null ? $report->versions()->latest('number')->firstOrFail()
                : $report->versions()->where('number', $number)->firstOrFail();

            return $scope + ['record' => [
                'number' => $report->number, 'version' => $version->number,
                'sections' => collect($version->content)->only(['findings', 'conclusion', 'recommendation', 'follow_up'])
                    ->filter(fn ($text): bool => is_string($text))->map(fn (string $text): string => mb_substr($text, 0, 3000))->all(),
            ]];
        }

        abort_unless($this->visits->canView($user, $greenhouse), 403);
        $visit = $greenhouse->visits()->findOrFail($id);

        if ($number !== null) {
            abort_unless(in_array($visit->status, ['draft', 'completed'], true), 404);
            $issue = $visit->issues()->findOrFail($number);

            return ['page' => 'visits', 'label' => 'مشکل بازدید', 'record' => [
                'name' => $issue->title, 'status' => $issue->status,
                'description' => mb_substr((string) $issue->description, 0, 3000),
                'actions' => $issue->actions()->latest('id')->limit(8)->get(['title', 'status'])->toArray(),
            ]];
        }

        return $scope + ['record' => [
            'status' => $visit->status, 'summary' => mb_substr((string) $visit->summary, 0, 3000),
            'recommendation' => mb_substr((string) $visit->recommendation, 0, 1500),
            'issues' => in_array($visit->status, ['draft', 'completed'], true)
                ? $visit->issues()->latest('id')->limit(8)->get(['title', 'status'])->toArray() : [],
        ]];
    }
}
