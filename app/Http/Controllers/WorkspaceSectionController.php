<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\Report;
use App\Services\DashboardFilters;
use App\Services\WorkspaceRecords;
use App\Support\JalaliDate;
use App\Support\Mobile;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkspaceSectionController extends Controller
{
    public function greenhouses(Request $request, DashboardFilters $dashboardFilters): View
    {
        $user = $request->user();
        $showOwners = $user->hasWorkspacePermission(WorkspacePermission::ViewContact);
        $canOpenArchive = $user->isSeniorExpert();
        $archived = $request->boolean('archived');
        abort_if($archived && ! $canOpenArchive, 403);
        $canSeeVisits = $user->hasWorkspacePermission(WorkspacePermission::ViewVisits);
        $visibleGreenhouses = Greenhouse::visibleTo($user);
        $records = clone $visibleGreenhouses;
        $filters = $archived ? [] : $dashboardFilters->read($request, $showOwners, $canSeeVisits);
        $search = $archived ? '' : $dashboardFilters->text($request, 'q');
        $normalized = PersianText::normalize($search);
        if ($normalized !== '') {
            $dashboardFilters->search($records, $normalized, $showOwners);
        } else {
            $search = '';
        }
        $dashboardFilters->apply($records, $filters);
        $records->with(['province:id,label_fa', 'city:id,label_fa'])
            ->when($showOwners, fn ($query) => $query->with(['customer:id,full_name', 'additionalOwners:id,full_name']));
        if ($archived) {
            $records->onlyTrashed()->latest('deleted_at')->orderByDesc('id');
        } else {
            $records->withCount('zones')
                ->with(['zones' => fn ($query) => $query->select('id', 'greenhouse_id', 'name', 'code', 'area_m2', 'capacity_plants', 'status')->orderBy('id')->limit(6)])
                ->latest('updated_at')->orderByDesc('id');
        }

        return view('workspace.greenhouse-directory', [
            'archived' => $archived,
            'canOpenArchive' => $canOpenArchive,
            'showOwners' => $showOwners,
            'canEdit' => $user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse),
            'canSeeVisits' => $canSeeVisits,
            'filters' => $filters,
            'search' => $search,
            'filterOptions' => $archived ? [] : $dashboardFilters->options($visibleGreenhouses),
            'greenhouses' => $records->paginate(9)->appends($archived ? ['archived' => 1] : array_filter(['q' => $search]) + $filters),
        ]);
    }

    public function customers(Request $request, DashboardFilters $filters): View
    {
        Gate::authorize('viewAny', Customer::class);
        $search = $filters->text($request, 'q');
        $normalized = PersianText::normalize($search);
        $customers = Customer::visibleTo($request->user());
        $filterOptions = [
            'status' => ['active' => 'فعال', 'inactive' => 'غیرفعال'],
            'sort' => ['updated' => 'آخرین ویرایش', 'newest' => 'جدیدترین ثبت'],
        ];
        $selected = [];
        foreach ($filterOptions as $key => $options) {
            $value = $filters->text($request, $key);
            if (isset($options[$value])) {
                $selected[$key] = $value;
            }
        }

        if ($normalized !== '') {
            $customers->where(function ($matches) use ($normalized): void {
                $matches->whereLike('search_text', '%'.$normalized.'%');
                $mobile = Mobile::normalize($normalized);
                if (ctype_digit($mobile)) {
                    $matches->orWhereLike('mobile', '%'.$mobile.'%');
                }
            });
        }

        $linkedGreenhouses = Greenhouse::withTrashed()->selectRaw('1')
            ->where(fn ($owners) => $owners->whereColumn('greenhouses.customer_id', 'customers.id')
                ->orWhereExists(DB::table('customer_greenhouse')->selectRaw('1')
                    ->whereColumn('customer_greenhouse.greenhouse_id', 'greenhouses.id')
                    ->whereColumn('customer_greenhouse.customer_id', 'customers.id')));

        $customers->addSelect(['has_linked_greenhouse' => (clone $linkedGreenhouses)->limit(1)]);
        match ($selected['status'] ?? null) {
            'active' => $customers->whereExists($linkedGreenhouses),
            'inactive' => $customers->whereNotExists($linkedGreenhouses),
            default => null,
        };
        match ($selected['sort'] ?? null) {
            'updated' => $customers->latest('updated_at')->orderByDesc('id'),
            'newest' => $customers->latest('id'),
            default => $customers->orderBy('full_name')->orderBy('id'),
        };

        return view('workspace.customers', [
            'search' => $search,
            'filters' => $selected,
            'filterOptions' => $filterOptions,
            'customers' => $customers->paginate(15)->appends(array_filter(['q' => $search]) + $selected),
        ]);
    }

    public function createCustomer(): View
    {
        Gate::authorize('create', Customer::class);

        return view('workspace.customer-form', ['customer' => new Customer]);
    }

    public function storeCustomer(Request $request, WorkspaceRecords $records): RedirectResponse
    {
        $customer = $records->createCustomer($request->user(), $request->all());

        return to_route('customers.show', $customer)->with('customer_notice', 'مشتری ثبت شد.');
    }

    public function editCustomer(Customer $customer): View
    {
        Gate::authorize('view', $customer);
        Gate::authorize('updateContact', $customer);

        return view('workspace.customer-form', compact('customer'));
    }

    public function updateCustomer(Request $request, Customer $customer, WorkspaceRecords $records): RedirectResponse
    {
        Gate::authorize('view', $customer);
        Gate::authorize('updateContact', $customer);
        $customer->update($records->customerData($request->user(), $request->all(), $customer));

        return to_route('customers.show', $customer)->with('customer_notice', 'اطلاعات مشتری ذخیره شد.');
    }

    public function customer(Request $request, Customer $customer): View
    {
        Gate::authorize('view', $customer);
        $user = $request->user();

        $canSeePlans = $user->hasWorkspacePermission(WorkspacePermission::ViewVisits);

        return view('workspace.customer', [
            'customer' => $customer,
            'hasLinkedGreenhouse' => Greenhouse::withTrashed()->forCustomer($customer)->exists(),
            'canSeeNotes' => $user->hasWorkspacePermission(WorkspacePermission::ViewInternalNotes),
            'canSeePlans' => $canSeePlans,
            'greenhouses' => Greenhouse::visibleTo($user)->forCustomer($customer)
                ->when($canSeePlans, fn ($query) => $query->with([
                    'visits' => fn ($visits) => $visits->where('status', 'scheduled')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->orderBy('id')->limit(1),
                    'schedules' => fn ($schedules) => $schedules->where('kind', 'event')->where('status', 'recorded')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->orderBy('id')->limit(1),
                ]))->orderBy('name')->orderBy('id')
                ->paginate(12, ['greenhouses.id', 'name', 'greenhouse_code']),
        ]);
    }

    public function updateCustomerNotes(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('view', $customer);
        Gate::authorize('update', $customer);
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ViewInternalNotes), 403);
        $data = $request->validateWithBag('notes', ['notes' => ['present', 'nullable', 'string', 'max:10000']]);
        $customer->update($data);

        return redirect()->to(route('customers.show', $customer).'#internal-notes')->with('notes_notice', 'یادداشت ذخیره شد.');
    }

    public function reports(Request $request, DashboardFilters $directory): View
    {
        $user = $request->user();
        abort_unless(collect(WorkspacePermission::reports())->contains($user->hasWorkspacePermission(...)), 403);

        $search = $directory->text($request, 'q');
        $greenhouses = Greenhouse::withTrashed()->visibleTo($user);
        $reports = Report::whereIn('greenhouse_id', (clone $greenhouses)->select('id'))
            ->with(['greenhouse' => fn ($query) => $query->withTrashed()->select('id', 'name', 'deleted_at'), 'latestVersion:id,report_id,number,report_date,finalized_at']);
        $canFilterCustomer = Gate::allows('viewAny', Customer::class);
        $customerOptions = $canFilterCustomer ? Customer::visibleTo($user)->orderBy('full_name')->get(['id', 'full_name', 'customer_code']) : collect();
        $filters = [];

        if ($greenhouseId = $request->integer('greenhouse')) {
            $filters['greenhouse'] = $greenhouseId;
            $reports->where('greenhouse_id', $greenhouseId);
        }
        if ($canFilterCustomer && ($customerId = $request->integer('customer'))) {
            $filters['customer'] = $customerId;
            $customer = $customerOptions->find($customerId);
            if ($customer) {
                $reports->where(fn ($query) => $query->where('customer_id', $customer->id)
                    ->orWhereIn('greenhouse_id', (clone $greenhouses)->forCustomer($customer)->select('id')));
            } else {
                $reports->whereRaw('1 = 0');
            }
        }

        $dateError = null;
        $date = $directory->text($request, 'report_date');
        if ($date !== '') {
            try {
                $gregorian = JalaliDate::toGregorian($date, 'report_date');
                $filters['report_date'] = JalaliDate::fromGregorian($gregorian);
                $reports->whereHas('latestVersion', fn ($version) => $version->whereDate('report_date', $gregorian));
            } catch (ValidationException $exception) {
                $dateError = $exception->errors()['report_date'][0];
            }
        }

        $normalized = PersianText::normalize($search);
        if ($normalized !== '') {
            $reports->where(function ($query) use ($greenhouses, $normalized): void {
                $query->whereIn('greenhouse_id', (clone $greenhouses)->whereLike('search_text', '%'.$normalized.'%')->select('id'));
                if (preg_match('/^(?:rpt)?0*([0-9]{1,18})$/', $normalized, $number)) {
                    $query->orWhere('id', (int) $number[1]);
                }
            });
        }

        return view('reports.overview', [
            'search' => $search,
            'filters' => $filters,
            'dateError' => $dateError,
            'canFilterCustomer' => $canFilterCustomer,
            'customerOptions' => $customerOptions,
            'greenhouseOptions' => $greenhouses->orderBy('name')->get(['id', 'name', 'greenhouse_code', 'deleted_at']),
            'reports' => $reports->latest('id')->paginate(20)->appends(array_filter(['q' => $search]) + $filters),
        ]);
    }

    public function sms(Request $request): View
    {
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ShareReports), 403);

        $visible = Greenhouse::visibleTo($request->user());
        $greenhouse = $request->filled('greenhouse') ? (clone $visible)->findOrFail($request->integer('greenhouse')) : null;
        $owners = collect();
        if ($greenhouse) {
            Gate::authorize('viewContact', $greenhouse);
            $greenhouse->load(['customer', 'additionalOwners']);
            $owners = $greenhouse->additionalOwners->concat([$greenhouse->customer])->filter()
                ->unique('id')->filter(fn (Customer $owner) => Mobile::isValid(Mobile::normalize($owner->mobile)));
        }

        $history = GreenhouseSchedule::query()->whereIn('kind', ['sms', 'reminder'])
            ->with(['greenhouse:id,name', 'recipient:id,full_name'])
            ->whereIn('greenhouse_id', (clone $visible)->select('id'))
            ->when($greenhouse, fn ($query) => $query->where('greenhouse_id', $greenhouse->id))
            ->latest('id')->simplePaginate(20)->withQueryString();

        return view('workspace.sms', [
            'greenhouse' => $greenhouse,
            'greenhouses' => $request->user()->hasWorkspacePermission(WorkspacePermission::ViewContact)
                ? $visible->orderBy('name')->get(['id', 'name', 'greenhouse_code']) : collect(),
            'owners' => $owners,
            'history' => $request->user()->hasWorkspacePermission(WorkspacePermission::ViewContact) ? $history : null,
            'templates' => $greenhouse ? DB::table('sms_templates')->orderBy('name')->get(['id', 'name', 'body', 'default_key']) : collect(),
        ]);
    }
}
