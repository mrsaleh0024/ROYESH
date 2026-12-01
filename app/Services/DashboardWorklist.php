<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\User;
use App\Models\VisitIssue;
use App\Support\JalaliDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardWorklist
{
    public function forDashboard(Request $request, User $user, Builder $visibleGreenhouses, array $recordParams): array
    {
        $day = CarbonImmutable::today('Asia/Tehran');
        $tomorrow = $day->addDay();
        $experts = $user->isSeniorExpert()
            ? User::whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', [Role::SuperAdmin->value, Role::Expert->value]))
                ->where('status', 'active')
                ->orderBy('name')->get(['id', 'name'])
            : collect();
        $expert = $request->query('work_expert');
        $expert = is_string($expert) && ctype_digit($expert) ? $experts->firstWhere('id', (int) $expert) : null;

        $visits = DB::table('visits')->joinSub(
            (clone $visibleGreenhouses)->select('greenhouses.id', 'greenhouses.name'),
            'work_greenhouses',
            'work_greenhouses.id',
            '=',
            'visits.greenhouse_id',
        );
        $findings = (clone $visits)->join('visit_issues', function (JoinClause $join): void {
            $join->on('visit_issues.visit_id', '=', 'visits.id')
                ->on('visit_issues.greenhouse_id', '=', 'visits.greenhouse_id');
        })->whereIn('visits.status', ['completed', 'draft']);

        $issues = (clone $findings)->whereIn('visit_issues.status', ['open', 'in_progress'])
            ->when($expert, fn ($query) => $query->where('visits.expert_id', $expert->id));
        $scheduled = (clone $visits)->where('visits.status', 'scheduled')
            ->whereNotNull('visits.scheduled_at')
            ->when($expert, fn ($query) => $query->where('visits.expert_id', $expert->id));
        $actions = $findings->join('visit_actions', 'visit_actions.visit_issue_id', '=', 'visit_issues.id')
            ->where('visit_actions.status', 'completed')
            ->whereNull('visit_actions.outcome')
            ->whereRaw("coalesce(trim(visit_actions.result), '') = ''")
            ->when($expert, fn ($query) => $query->where('visit_actions.expert_id', $expert->id));

        $counts = ['issues' => $issues->count(), 'visits' => $scheduled->count(), 'actions' => $actions->count()];
        $section = $request->query('work');
        if (! is_string($section) || ! array_key_exists($section, $counts)) {
            $section = array_key_first(array_filter($counts)) ?? 'issues';
        }
        $withoutAction = $section === 'issues' && $request->query('work_without_action') === '1';
        $params = $recordParams + ($expert ? ['work_expert' => $expert->id] : []);
        $activeParams = ['work' => $section] + $params + ($withoutAction ? ['work_without_action' => '1'] : []);
        $columns = ['visits.id as visit_id', 'visits.greenhouse_id', 'work_greenhouses.name as greenhouse_name'];

        $latestAction = DB::table('visit_actions')->whereColumn('visit_actions.visit_issue_id', 'visit_issues.id')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(1);

        $rows = match ($section) {
            'issues' => $issues->select([...$columns, 'visit_issues.id as issue_id', 'visit_issues.title', 'visit_issues.status', 'visit_issues.created_at'])
                ->selectSub((clone $latestAction)->select('title'), 'last_action')
                ->when($withoutAction, fn ($query) => $query->whereNotExists((clone $latestAction)->select('id')))
                ->orderBy('visit_issues.created_at')->orderBy('visit_issues.id'),
            'visits' => $scheduled->select([...$columns, 'visits.scheduled_at', 'visits.schedule_note'])
                ->orderByRaw('case when visits.scheduled_at >= ? then 2 when visits.scheduled_at >= ? then 0 else 1 end', [$tomorrow->utc(), $day->utc()])
                ->orderBy('visits.scheduled_at')->orderBy('visits.id'),
            'actions' => $actions->select([...$columns, 'visit_actions.id as action_id', 'visit_actions.title', 'visit_actions.performed_on', 'visit_issues.title as issue_title'])
                ->orderBy('visit_actions.created_at')->orderBy('visit_actions.id'),
        };

        $canRecord = $user->hasWorkspacePermission(WorkspacePermission::RecordVisits);
        $items = $rows->simplePaginate(4, pageName: 'work_page')->appends($activeParams)->fragment('worklist');
        $items->through(function (object $row) use ($section, $day, $tomorrow, $canRecord): array {
            $visit = [$row->greenhouse_id, $row->visit_id];
            $url = route('visits.show', $visit);
            $opened = $section === 'issues' && $row->created_at
                ? CarbonImmutable::parse($row->created_at, 'UTC')->tz($day->tz)
                : null;
            $scheduledAt = $section === 'visits' ? CarbonImmutable::parse($row->scheduled_at, 'UTC')->tz($day->tz) : null;

            return ['greenhouse' => $row->greenhouse_name] + match ($section) {
                'issues' => [
                    'title' => $row->title,
                    'status' => VisitIssue::STATUSES[$row->status],
                    'date' => $opened ? JalaliDate::fromGregorian($opened) : null,
                    'days_open' => $opened ? max(0, (int) $opened->startOfDay()->diffInDays($day)) : null,
                    'detail' => $row->last_action ? 'آخرین اقدام · '.$row->last_action : 'هنوز اقدامی ثبت نشده',
                    'url' => $url.'#issue-'.$row->issue_id,
                ],
                'visits' => [
                    'title' => $row->greenhouse_name,
                    'status' => match (true) {
                        $scheduledAt->lessThan($day) => 'عقب‌افتاده',
                        $scheduledAt->lessThan($tomorrow) => 'امروز',
                        default => 'پیش رو',
                    },
                    'date' => JalaliDate::fromGregorian($scheduledAt),
                    'detail' => $row->schedule_note,
                    'url' => $canRecord ? route('visits.edit', $visit + ['mode' => 'completed']) : $url,
                ],
                'actions' => [
                    'title' => $row->title,
                    'status' => 'در انتظار نتیجه',
                    'date' => $row->performed_on ? JalaliDate::fromGregorian($row->performed_on) : null,
                    'detail' => $row->issue_title,
                    'url' => $url.'#action-'.$row->action_id,
                ],
            };
        });

        return compact('counts', 'section', 'experts', 'expert', 'withoutAction', 'params', 'items', 'recordParams', 'canRecord');
    }
}
