<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\DashboardFilters;
use App\Services\WorkspaceRecords;
use App\Support\Mobile;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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
            'customer_type' => ['individual' => 'حقیقی', 'company' => 'حقوقی'],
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

        $customers->where(array_diff_key($selected, ['sort' => true]));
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

    public function reports(Request $request): View
    {
        abort_unless(collect(WorkspacePermission::reports())->contains($request->user()->hasWorkspacePermission(...)), 403);

        return $this->greenhouseLinks($request, 'گزارش‌ها', 'reports.index', 'برای مشاهده گزارش‌ها، گلخانه را انتخاب کنید.');
    }

    public function sms(Request $request): View
    {
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::ShareReports), 403);

        return $this->greenhouseLinks($request, 'پیامک', 'reports.index', 'برای ارسال لینک گزارش با پیامک، گلخانه و سپس گزارش را انتخاب کنید.');
    }

    private function greenhouseLinks(Request $request, string $title, string $destination, ?string $description = null): View
    {
        return view('workspace.greenhouses', [
            'title' => $title,
            'destination' => $destination,
            'description' => $description,
            'greenhouses' => Greenhouse::visibleTo($request->user())->orderBy('name')->orderBy('id')->paginate(15),
        ]);
    }
}
