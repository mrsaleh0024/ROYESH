@php
    $routeName = request()->route()?->getName();
    $greenhouse = request()->route('greenhouse');
    $customer = request()->route('customer');
    $report = request()->route('report');
    $visit = request()->route('visit');
    $crumb = fn ($label, $route = null, $parameters = []) => [
        'label' => $label,
        'url' => $route ? route($route, $parameters) : null,
    ];

    $trail = [$crumb('داشبورد', 'dashboard')];
    $sections = collect(config('navigation.items'))->keyBy('route');
    $settings = collect(config('navigation.settings'))->keyBy('route');

    if (isset($settings[$routeName])) {
        $trail[] = $crumb('تنظیمات', 'settings.index');
        $trail[] = $crumb($settings[$routeName]['label']);
    } elseif ($routeName !== 'dashboard' && isset($sections[$routeName])) {
        $trail[] = $crumb($sections[$routeName]['label'], $routeName);
        if ($routeName === 'greenhouses.index' && request()->boolean('archived')) {
            $trail[] = $crumb('آرشیو');
        }
    } elseif (request()->routeIs('customers.*')) {
        $trail[] = $crumb('مشتریان', 'customers.index');
        if ($customer instanceof \App\Models\Customer) {
            $trail[] = $crumb($customer->full_name, 'customers.show', $customer);
        }
        if ($routeName !== 'customers.show') {
            $trail[] = $crumb($routeName === 'customers.edit' ? 'ویرایش اطلاعات مشتری' : 'افزودن مشتری');
        }
    } elseif ($greenhouse instanceof \App\Models\Greenhouse || $routeName === 'greenhouses.create') {
        $trail[] = $crumb('گلخانه‌ها', 'greenhouses.index');
        if ($greenhouse instanceof \App\Models\Greenhouse) {
            $trail[] = $crumb($greenhouse->name, $greenhouse->trashed() ? null : 'greenhouses.show', $greenhouse);
        }

        if (request()->routeIs('visits.*')) {
            $trail[] = $crumb('بازدیدها', 'visits.index', $greenhouse);
            if ($visit) {
                $trail[] = $crumb('بازدید شماره '.$visit, 'visits.show', [$greenhouse, $visit]);
            }
        } elseif (request()->routeIs('reports.*')) {
            $trail[] = $crumb('گزارش‌ها', 'reports.index', $greenhouse);
            if ($report instanceof \App\Models\Report) {
                $trail[] = $crumb('گزارش '.$report->number, 'reports.show', [$greenhouse, $report]);
            }
        }

        $page = match ($routeName) {
            'greenhouses.create' => 'افزودن گلخانه',
            'greenhouses.complete' => 'تکمیل پرونده',
            'greenhouses.cultivation' => 'کشت',
            'greenhouses.zones' => 'سالن‌ها',
            'visits.create' => 'ثبت بازدید',
            'visits.edit' => 'ویرایش بازدید',
            'reports.create' => 'نوشتن گزارش',
            'reports.edit' => 'ویرایش گزارش',
            'assistant.show' => 'دستیار گلخانه',
            default => null,
        };
        if ($page) {
            $trail[] = $crumb($page);
        }
    } elseif ($routeName === 'assistant.conversations.show') {
        $trail[] = $crumb('دستیار هوش مصنوعی', 'assistant.general');
        $trail[] = $crumb('گفت‌وگو');
    }
@endphp

@if ($routeName === 'dashboard' || count($trail) > 1)
    <nav aria-label="مسیر پیمایش" class="workspace-breadcrumbs px-5 pt-3 sm:px-6 lg:px-8">
        <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm">
            @foreach ($trail as $item)
                <li class="flex min-w-0 max-w-full items-center gap-1.5">
                    @unless ($loop->first)
                        <x-line-icon name="chevron-left" class="!size-3 shrink-0 text-gray-400" />
                    @endunless
                    @if ($loop->last)
                        <span aria-current="page" class="inline-flex min-h-9 min-w-0 items-center gap-1.5 rounded-xl bg-green-900/10 px-2.5 py-1 text-xs font-bold text-green-950 sm:text-sm">
                            <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-green-800"></span>
                            <bdi class="min-w-0 break-words">{{ $item['label'] }}</bdi>
                        </span>
                    @elseif ($item['url'])
                        <a href="{{ $item['url'] }}" class="inline-flex min-h-9 min-w-0 items-center gap-1.5 rounded-lg px-1.5 py-1 text-xs font-medium text-gray-600 transition-colors hover:bg-green-900/5 hover:text-green-950 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-800 sm:text-sm">
                            @if ($loop->first)
                                <x-line-icon name="layout-dashboard" class="!size-4 shrink-0" />
                            @endif
                            <bdi class="min-w-0 break-words">{{ $item['label'] }}</bdi>
                        </a>
                    @else
                        <bdi class="min-w-0 break-words px-1.5 text-xs text-gray-600 sm:text-sm">{{ $item['label'] }}</bdi>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
