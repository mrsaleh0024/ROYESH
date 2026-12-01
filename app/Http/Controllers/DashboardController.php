<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Services\DashboardFilters;
use App\Services\DashboardWorklist;
use App\Services\VisitWorkspace;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardFilters $dashboardFilters, VisitWorkspace $visits, DashboardWorklist $worklist): View
    {
        $user = $request->user();
        $canEdit = $user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse);
        $canViewContact = $user->hasWorkspacePermission(WorkspacePermission::ViewContact);
        $visibleGreenhouses = Greenhouse::visibleTo($user);
        $filterOptions = $dashboardFilters->options($visibleGreenhouses);
        $canSeeVisits = $visits->canSeeHistory($user);
        $filters = $dashboardFilters->read($request, $canViewContact, $canSeeVisits);
        $search = $dashboardFilters->text($request, 'q');
        $normalizedSearch = PersianText::normalize($search);
        $showSearch = (clone $visibleGreenhouses)->offset(2)->limit(1)->exists();
        if ($showSearch && $normalizedSearch !== '') {
            $dashboardFilters->search($visibleGreenhouses, $normalizedSearch, $canViewContact);
        } else {
            $search = '';
        }
        $params = $search === '' ? $filters : ['q' => $search] + $filters;
        $work = $canSeeVisits ? $worklist->forDashboard($request, $user, Greenhouse::visibleTo($user), $params) : null;

        $dashboardFilters->apply($visibleGreenhouses, $filters);
        $records = $visibleGreenhouses
            ->select('id', 'greenhouse_code', 'name', 'area_m2', 'status', 'completeness_percent', 'updated_at')
            ->withCount('zones')
            ->with(['zones' => fn ($query) => $query->select('id', 'greenhouse_id', 'name', 'code', 'area_m2', 'capacity_plants', 'status')->orderBy('id')->limit(6)])
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(9)->appends($params);

        return view('dashboard', [
            'records' => $records,
            'search' => $search,
            'showSearch' => $showSearch,
            'canViewContact' => $canViewContact,
            'canSeeVisits' => $canSeeVisits,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'canEdit' => $canEdit,
            'work' => $work,
            'archivedRecords' => $user->isSeniorExpert()
                ? Greenhouse::onlyTrashed()->select('id', 'name', 'greenhouse_code')->latest('deleted_at')->paginate(10, ['*'], 'archived')->appends($params)
                : collect(),
        ]);
    }
}
