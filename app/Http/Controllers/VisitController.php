<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Services\VisitWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VisitController extends Controller
{
    public function __construct(private readonly VisitWorkspace $workspace) {}

    public function index(Request $request, Greenhouse $greenhouse): View
    {
        $this->authorizeAccess($request, $greenhouse);

        return view('visits.index', [
            'greenhouse' => $greenhouse,
            'visits' => $greenhouse->visits()->with('expert:id,name')->withCount('issues')
                ->orderByDesc('id')->simplePaginate(15),
            'openIssues' => $greenhouse->visitIssues()->whereIn('status', ['open', 'in_progress'])
                ->withCount('actions')->orderByDesc('id')->simplePaginate(10, ['*'], 'issues'),
        ]);
    }

    public function create(Request $request, Greenhouse $greenhouse): View
    {
        $this->authorizeAccess($request, $greenhouse);
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::RecordVisits), 403);

        return $this->form($request, $greenhouse, null);
    }

    public function store(Request $request, Greenhouse $greenhouse): RedirectResponse
    {
        $this->authorizeAccess($request, $greenhouse);
        abort_unless($request->user()->hasWorkspacePermission(WorkspacePermission::RecordVisits), 403);

        $visit = $this->workspace->save($request, $greenhouse);

        return $this->saved($greenhouse, $visit, $visit->status === 'scheduled' ? 'برنامه بازدید ثبت شد.' : 'بازدید ثبت شد.');
    }

    public function show(Request $request, Greenhouse $greenhouse, int $visit): View
    {
        $visit = $this->record($request, $greenhouse, $visit)->load([
            'expert:id,name', 'zones:id,name', 'cycles:id,cycle_code', 'followUpIssue:id,visit_id,title', 'followUpAction:id,title',
        ]);
        $user = $request->user();
        $canEdit = $this->workspace->canEdit($user, $visit);
        $showsFindings = in_array($visit->status, ['draft', 'completed'], true);
        $canEditEntries = $showsFindings && $canEdit;
        $canManageIssues = $showsFindings && $user->hasWorkspacePermission(WorkspacePermission::ManageVisitIssues);
        $zones = collect();
        $cycles = collect();

        if ($showsFindings) {
            $visit->load(['entries.photos', 'issues.photos', 'issues.actions.expert:id,name']);
            $zonesQuery = $greenhouse->zones()->orderBy('name');
            $cyclesQuery = $greenhouse->cycles()->latest('planting_date');

            if (! $canEditEntries && ! $canManageIssues) {
                $findings = $visit->entries->toBase()->concat($visit->issues);
                $zonesQuery->whereKey($findings->pluck('zone_id')->filter()->unique()->values()->all());
                $cyclesQuery->whereKey($findings->pluck('cycle_id')->filter()->unique()->values()->all());
            }

            $zones = $zonesQuery->get(['id', 'name'])->keyBy('id');
            $cycles = $cyclesQuery->get(['id', 'cycle_code', 'zone_id'])->keyBy('id');
        }

        return view('visits.show', [
            'greenhouse' => $greenhouse, 'visit' => $visit,
            'canEdit' => $canEdit, 'canEditEntries' => $canEditEntries, 'canManageIssues' => $canManageIssues,
            'showsFindings' => $showsFindings, 'zones' => $zones, 'cycles' => $cycles,
            'experts' => $canManageIssues && $visit->issues->isNotEmpty()
                ? $this->workspace->experts($greenhouse, $user)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'revisions' => DB::table('visit_revisions')->join('users', 'users.id', '=', 'visit_revisions.user_id')
                ->where('visit_id', $visit->id)->orderByDesc('visit_revisions.id')
                ->simplePaginate(12, ['visit_revisions.event', 'visit_revisions.created_at', 'users.name'], 'history'),
        ]);
    }

    public function edit(Request $request, Greenhouse $greenhouse, int $visit): View
    {
        $visit = $this->record($request, $greenhouse, $visit);
        abort_unless($this->workspace->canEdit($request->user(), $visit), 403);

        return $this->form($request, $greenhouse, $visit);
    }

    public function update(Request $request, Greenhouse $greenhouse, int $visit): RedirectResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        abort_unless($this->workspace->canEdit($request->user(), $visit), 403);

        return $this->saved($greenhouse, $this->workspace->save($request, $greenhouse, $visit), 'تغییرات بازدید ذخیره شد.');
    }

    public function status(Request $request, Greenhouse $greenhouse, int $visit): RedirectResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        $this->workspace->transition($request, $visit);

        return $this->saved($greenhouse, $visit, 'وضعیت بازدید به‌روزرسانی شد.');
    }

    public function entry(Request $request, Greenhouse $greenhouse, int $visit): RedirectResponse
    {
        return $this->updateEntry($request, $greenhouse, $visit);
    }

    public function updateEntry(Request $request, Greenhouse $greenhouse, int $visit, ?int $entry = null): RedirectResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        $this->workspace->entry($request, $greenhouse, $visit, $entry);

        return $this->saved($greenhouse, $visit, 'اطلاعات بازدید ذخیره شد.');
    }

    public function issue(Request $request, Greenhouse $greenhouse, int $visit): RedirectResponse
    {
        return $this->updateIssue($request, $greenhouse, $visit);
    }

    public function updateIssue(Request $request, Greenhouse $greenhouse, int $visit, ?int $issue = null): RedirectResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        $this->workspace->issue($request, $greenhouse, $visit, $issue);

        return $this->saved($greenhouse, $visit, 'مشکل ذخیره شد.');
    }

    public function action(Request $request, Greenhouse $greenhouse, int $visit, int $issue): RedirectResponse
    {
        return $this->updateAction($request, $greenhouse, $visit, $issue);
    }

    public function updateAction(Request $request, Greenhouse $greenhouse, int $visit, int $issue, ?int $action = null): RedirectResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        $this->workspace->action($request, $greenhouse, $visit, $issue, $action);

        return $this->saved($greenhouse, $visit, 'اقدام ذخیره شد.');
    }

    public function photo(Request $request, Greenhouse $greenhouse, int $visit, int $photo): StreamedResponse
    {
        $visit = $this->record($request, $greenhouse, $visit);
        $photo = VisitPhoto::where('visit_id', $visit->id)->findOrFail($photo);
        $storage = Storage::disk('local');
        abort_unless($storage->exists($photo->path), 404);

        return $storage->response($photo->path, headers: [
            'Content-Type' => $photo->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function form(Request $request, Greenhouse $greenhouse, ?Visit $visit): View
    {
        $scheduling = $request->old('mode', $request->query('mode', $visit?->status === 'scheduled' ? 'scheduled' : 'completed')) === 'scheduled';
        if ($scheduling) {
            return view('visits.form', compact('greenhouse', 'visit', 'scheduling'));
        }

        $issues = $greenhouse->visitIssues()->with('actions:id,visit_issue_id,title')
            ->when($visit, fn ($query) => $query->where('visit_id', '<', $visit->id))
            ->latest('id')->get(['id', 'title']);

        return view('visits.form', [
            'greenhouse' => $greenhouse, 'visit' => $visit, 'issues' => $issues, 'scheduling' => $scheduling,
            'zones' => $greenhouse->zones()->orderBy('name')->get(['id', 'name']),
            'cycles' => $greenhouse->cycles()->latest('planting_date')->get(['id', 'cycle_code', 'zone_id']),
            'selectedZones' => $visit?->zones()->allRelatedIds()->map(fn ($id) => (string) $id)->all() ?? [],
            'selectedCycles' => $visit?->cycles()->allRelatedIds()->map(fn ($id) => (string) $id)->all() ?? [],
        ]);
    }

    private function authorizeAccess(Request $request, Greenhouse $greenhouse): void
    {
        abort_unless($this->workspace->canView($request->user(), $greenhouse), 403);
    }

    private function record(Request $request, Greenhouse $greenhouse, int $visit): Visit
    {
        $this->authorizeAccess($request, $greenhouse);

        return $greenhouse->visits()->findOrFail($visit);
    }

    private function saved(Greenhouse $greenhouse, Visit $visit, string $status): RedirectResponse
    {
        return redirect()->route('visits.show', [$greenhouse, $visit])->with('visit_status', $status);
    }
}
