<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\DashboardFilters;
use App\Support\Mobile;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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

        if ($normalized !== '') {
            $customers->where(function ($matches) use ($normalized): void {
                $matches->whereLike('search_text', '%'.$normalized.'%');
                $mobile = Mobile::normalize($normalized);
                if (ctype_digit($mobile)) {
                    $matches->orWhereLike('mobile', '%'.$mobile.'%');
                }
            });
        }

        return view('workspace.customers', [
            'search' => $search,
            'customers' => $customers->orderBy('full_name')->orderBy('id')->paginate(15)->appends(['q' => $search]),
        ]);
    }

    public function createCustomer(): View
    {
        Gate::authorize('create', Customer::class);

        return view('workspace.customer-form', ['customer' => new Customer]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);
        $customer = new Customer;
        $customer->fill($this->customerData($request, $customer))->save();

        return to_route('customers.show', $customer)->with('customer_notice', 'مشتری ثبت شد.');
    }

    public function editCustomer(Customer $customer): View
    {
        Gate::authorize('view', $customer);
        Gate::authorize('updateContact', $customer);

        return view('workspace.customer-form', compact('customer'));
    }

    public function updateCustomer(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('view', $customer);
        Gate::authorize('updateContact', $customer);
        $customer->update($this->customerData($request, $customer));

        return to_route('customers.show', $customer)->with('customer_notice', 'اطلاعات مشتری ذخیره شد.');
    }

    private function customerData(Request $request, Customer $customer): array
    {
        $mobile = $request->input('mobile');
        if (is_string($mobile)) {
            $request->merge(['mobile' => Mobile::normalize($mobile)]);
        }

        return $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'mobile' => [Rule::requiredIf(! $customer->exists || filled($customer->mobile)), 'nullable', 'regex:/^09[0-9]{9}$/', Rule::unique(Customer::class)->ignore($customer->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:5000'],
            ...($request->user()->hasWorkspacePermission(WorkspacePermission::ViewInternalNotes)
                ? ['notes' => ['nullable', 'string', 'max:10000']]
                : []),
        ]);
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
