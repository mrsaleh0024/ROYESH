<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Activity;
use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use App\Models\Report;
use App\Models\Visit;
use App\Models\VisitAction;
use App\Services\DashboardFilters;
use App\Services\DashboardWorklist;
use App\Services\VisitWorkspace;
use App\Support\PersianText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardFilters $dashboardFilters, VisitWorkspace $visits, DashboardWorklist $worklist): View|JsonResponse
    {
        $user = $request->user();
        $canViewContact = $user->hasWorkspacePermission(WorkspacePermission::ViewContact);
        $canSeeVisits = $visits->canSeeHistory($user);
        $search = $dashboardFilters->text($request, 'q');
        $normalized = PersianText::normalize($search);
        $results = collect();
        if ($normalized !== '') {
            $matches = Greenhouse::visibleTo($user);
            $dashboardFilters->search($matches, $normalized, $canViewContact);
            $results = $matches->orderBy('name')->orderBy('id')->limit(8)
                ->get(['id', 'name', 'greenhouse_code'])
                ->map(fn (Greenhouse $record) => [
                    'id' => $record->id,
                    'name' => $record->name,
                    'code' => $record->greenhouse_code,
                    'url' => route('greenhouses.show', $record),
                ]);
        } else {
            $search = '';
        }

        if ($request->expectsJson()) {
            return response()->json($results, headers: ['Cache-Control' => 'private, no-store']);
        }

        $showWork = $canSeeVisits && $request->hasAny(['work', 'work_expert', 'work_without_action', 'work_page']);

        return view('dashboard', [
            'overview' => $this->overview($request, $canSeeVisits),
            'search' => $search,
            'searchResults' => $results,
            'canViewContact' => $canViewContact,
            'canSeeVisits' => $canSeeVisits,
            'work' => $showWork ? $worklist->forDashboard($request, $user, Greenhouse::visibleTo($user), []) : null,
        ]);
    }

    private function overview(Request $request, bool $canSeeVisits): array
    {
        $user = $request->user();
        $greenhouses = Greenhouse::visibleTo($user);
        $visibleIds = (clone $greenhouses)->select('greenhouses.id');
        $overview = [];

        if (collect(WorkspacePermission::reports())->contains(fn ($permission) => $user->hasWorkspacePermission($permission))) {
            $overview['reports'] = Report::whereIn('greenhouse_id', clone $visibleIds)
                ->has('versions')->with('greenhouse:id,name')->latest()->orderByDesc('id')->limit(5)->get();
        }

        if ($user->can('viewAny', Activity::class)) {
            $overview['activities'] = Activity::with('actor:id,name')->latest('occurred_at')->orderByDesc('id')
                ->limit(5)->get(['id', 'event', 'actor_id', 'occurred_at']);
        }

        if ($canSeeVisits) {
            $followUps = VisitAction::query()
                ->join('visit_issues', 'visit_issues.id', '=', 'visit_actions.visit_issue_id')
                ->join('visits', 'visits.id', '=', 'visit_issues.visit_id')
                ->join('greenhouses', 'greenhouses.id', '=', 'visits.greenhouse_id')
                ->whereColumn('visit_issues.greenhouse_id', 'visits.greenhouse_id')
                ->whereIn('visits.greenhouse_id', clone $visibleIds)
                ->whereIn('visits.status', ['draft', 'completed'])
                ->whereIn('visit_actions.status', ['pending', 'in_progress'])
                ->where('visit_actions.due_on', '>=', today('Asia/Tehran')->toDateString())
                ->orderBy('visit_actions.due_on')->orderBy('visit_actions.id')->limit(5)
                ->get(['visit_actions.id', 'visit_actions.title', 'visit_actions.due_on', 'visits.id as visit_id', 'visits.greenhouse_id', 'greenhouses.name as greenhouse_name']);

            $events = GreenhouseSchedule::whereIn('greenhouse_id', clone $visibleIds)->where('kind', 'event')
                ->where('scheduled_at', '>=', now())->with('greenhouse:id,name')
                ->orderBy('scheduled_at')->orderBy('id')->limit(5)->get();
            $overview['events'] = $followUps->concat($events)
                ->sortBy(fn ($item) => $item instanceof GreenhouseSchedule
                    ? $item->scheduled_at->copy()->tz('Asia/Tehran')->format('Y-m-d H:i')
                    : $item->due_on->format('Y-m-d').' 00:00')
                ->take(5);

            $overview['visits'] = Visit::whereIn('greenhouse_id', clone $visibleIds)
                ->with('greenhouse:id,name')->where('status', 'scheduled')->where('scheduled_at', '>=', now())
                ->orderBy('scheduled_at')->orderBy('id')->limit(5)->get();
        }

        $overview['greenhouses'] = $greenhouses->latest('updated_at')->orderByDesc('id')->limit(5)
            ->get(['id', 'name', 'updated_at']);

        return $overview;
    }
}
