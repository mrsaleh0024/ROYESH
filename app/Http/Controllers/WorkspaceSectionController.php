<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\DashboardFilters;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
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
        $showCards = ! $archived && $request->query('view') === 'cards';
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
        $records->when($archived, fn ($query) => $query->onlyTrashed());
        if ($showCards) {
            $records->withCount('zones')
                ->with(['zones' => fn ($query) => $query->select('id', 'greenhouse_id', 'name', 'code', 'area_m2', 'capacity_plants', 'status')->orderBy('id')->limit(6)])
                ->latest('updated_at')->orderByDesc('id');
        } else {
            $records->with(['province:id,label_fa', 'city:id,label_fa'])
                ->when($showOwners, fn ($query) => $query->with('customer:id,full_name'))
                ->orderBy('name')->orderBy('id');
        }

        return view('workspace.greenhouse-directory', [
            'archived' => $archived,
            'canOpenArchive' => $canOpenArchive,
            'showOwners' => $showOwners,
            'showCards' => $showCards,
            'canEdit' => $user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse),
            'canSeeVisits' => $canSeeVisits,
            'filters' => $filters,
            'search' => $search,
            'filterOptions' => $archived ? [] : $dashboardFilters->options($visibleGreenhouses),
            'greenhouses' => $records->paginate($showCards ? 9 : 15)->withQueryString(),
        ]);
    }

    public function customers(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        return view('workspace.customers', [
            'customers' => Customer::visibleTo($request->user())->orderBy('full_name')->orderBy('id')->paginate(15),
        ]);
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
