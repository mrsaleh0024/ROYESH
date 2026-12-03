<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\CultivationCycle;
use App\Support\JalaliDate;
use App\Support\Mobile;
use App\Support\PersianText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DashboardFilters
{
    public const STATUSES = [
        'active' => 'فعال',
        'under_construction' => 'در حال ساخت',
        'inactive' => 'غیرفعال',
    ];

    public function read(Request $request, bool $canViewContact, bool $canSeeVisits): array
    {
        $filters = [];
        foreach (['province', 'county', 'city', 'crop'] as $field) {
            $value = $request->query($field);
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $filters[$field] = (int) $value;
            }
        }

        $status = $request->query('status');
        if (is_string($status) && isset(self::STATUSES[$status])) {
            $filters['status'] = $status;
        }

        if ($canViewContact && ($customer = $this->text($request, 'customer')) !== '' && PersianText::normalize($customer) !== '') {
            $filters['customer'] = $customer;
        }

        if ($canSeeVisits) {
            if ($request->query('open_issue') === '1') {
                $filters['open_issue'] = '1';
            }
            foreach (['visit_from', 'visit_to'] as $key) {
                $date = $this->text($request, $key);
                if ($date !== '') {
                    try {
                        JalaliDate::toGregorian($date, $key);
                    } catch (ValidationException $error) {
                        throw $error->redirectTo(route('greenhouses.index'));
                    }
                    $filters[$key] = $date;
                }
            }
            if (isset($filters['visit_from'], $filters['visit_to']) &&
                JalaliDate::toGregorian($filters['visit_from']) > JalaliDate::toGregorian($filters['visit_to'])) {
                throw ValidationException::withMessages(['visit_to' => 'تاریخ پایان باید برابر یا پس از تاریخ شروع باشد.'])->redirectTo(route('greenhouses.index'));
            }
        }

        return $filters;
    }

    public function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 150) : '';
    }

    public function search(Builder $greenhouses, string $normalized, bool $canViewContact): void
    {
        $pattern = '%'.$normalized.'%';
        $greenhouses->where(function (Builder $matches) use ($pattern, $normalized, $canViewContact): void {
            $matches->whereLike('greenhouses.search_text', $pattern)
                ->orWhereRaw("replace(lower(greenhouses.greenhouse_code), '-', '') like ?", [$pattern]);

            if ($canViewContact) {
                $matches->orWhereHas('customer', fn (Builder $customers) => $this->matchCustomer($customers, $normalized))
                    ->orWhereHas('additionalOwners', fn (Builder $customers) => $this->matchCustomer($customers, $normalized));
                $mobile = Mobile::normalize($normalized);
                if (ctype_digit($mobile)) {
                    $matches->orWhereLike('greenhouses.contact_mobile', '%'.$mobile.'%');
                }
            }
        });
    }

    public function apply(Builder $greenhouses, array $filters): void
    {
        foreach (['province' => 'province_id', 'city' => 'city_id', 'status' => 'status'] as $key => $column) {
            if (isset($filters[$key])) {
                $greenhouses->where('greenhouses.'.$column, $filters[$key]);
            }
        }

        if (isset($filters['crop'])) {
            $greenhouses->whereHas('cycles', fn (Builder $cycles) => $this->activeCycles($cycles)->where('crop_id', $filters['crop']));
        }
        if (isset($filters['county'])) {
            $greenhouses->whereIn('greenhouses.city_id', CatalogItem::where('type', 'city')
                ->whereJsonContains('meta->county_id', $filters['county'])->select('id'));
        }

        if (isset($filters['customer'])) {
            $normalized = PersianText::normalize($filters['customer']);
            $greenhouses->where(fn (Builder $owners) => $owners
                ->whereHas('customer', fn (Builder $customers) => $this->matchCustomer($customers, $normalized))
                ->orWhereHas('additionalOwners', fn (Builder $customers) => $this->matchCustomer($customers, $normalized)));
        }

        if (isset($filters['open_issue'])) {
            $greenhouses->whereHas('visitIssues', fn (Builder $issues) => $issues->whereIn('status', ['open', 'in_progress']));
        }
        if (isset($filters['visit_from']) || isset($filters['visit_to'])) {
            $completed = fn (Builder $visits) => $visits->where('status', 'completed')->whereNotNull('visited_at');
            $greenhouses->whereHas('visits', function (Builder $visits) use ($filters, $completed): void {
                $completed($visits);
                if (isset($filters['visit_from'])) {
                    $from = Carbon::parse(JalaliDate::toGregorian($filters['visit_from']), 'Asia/Tehran')->utc();
                    $visits->where('visited_at', '>=', $from);
                }
            });
            if (isset($filters['visit_to'])) {
                $after = Carbon::parse(JalaliDate::toGregorian($filters['visit_to']), 'Asia/Tehran')->addDay()->utc();
                $greenhouses->whereDoesntHave('visits', fn (Builder $visits) => $completed($visits)->where('visited_at', '>=', $after));
            }
        }
    }

    public function options(Builder $greenhouses): array
    {
        $options = [];
        foreach (['province', 'city'] as $type) {
            $options[$type] = CatalogItem::where('type', $type)
                ->whereIn('id', (clone $greenhouses)->select('greenhouses.'.$type.'_id'))
                ->orderBy('label_fa')->get(['id', 'parent_id', 'label_fa', 'meta', 'location_context']);
        }

        $options['county'] = $options['city']->filter(fn (CatalogItem $city) => isset($city->meta['county_id']))
            ->groupBy(fn (CatalogItem $city) => $city->meta['county_id'])
            ->map(function ($cities, int $countyId): array {
                $city = $cities->first();
                $context = $cities->pluck('location_context')->first(fn ($label) => is_string($label) && str_starts_with($label, 'شهرستان '));

                return ['id' => $countyId, 'parent_id' => $city->parent_id, 'label' => $context ?? 'شهرستانِ شامل '.$city->label_fa];
            })->values();

        $options['crop'] = CatalogItem::where('type', 'crop')
            ->whereIn('id', $this->activeCycles(CultivationCycle::query())
                ->whereIn('greenhouse_id', (clone $greenhouses)->select('greenhouses.id'))->select('crop_id'))
            ->orderBy('label_fa')->get(['id', 'label_fa']);

        return $options;
    }

    private function activeCycles(Builder $cycles): Builder
    {
        return $cycles->whereIn('status', ['growing', 'harvesting'])
            ->where('planting_date', '<=', today()->toDateString())->whereNull('harvest_ended_on');
    }

    private function matchCustomer(Builder $customers, string $normalized): void
    {
        $pattern = '%'.$normalized.'%';
        $customers->where(function (Builder $matches) use ($normalized, $pattern): void {
            $matches->whereLike('customers.search_text', $pattern);
            if (ctype_digit($normalized)) {
                $phone = "replace(replace(replace(replace(customers.phone, ' ', ''), '-', ''), '(', ''), ')', '')";
                if ($matches->getConnection()->getDriverName() === 'pgsql') {
                    $phone = "translate($phone, '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', '01234567890123456789')";
                }
                $matches->orWhereLike('customers.mobile', '%'.Mobile::normalize($normalized).'%')
                    ->orWhereRaw("$phone like ?", [$pattern]);
            }
        });
    }
}
