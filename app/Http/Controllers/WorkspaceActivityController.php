<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class WorkspaceActivityController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless(auth()->user()?->isSeniorExpert(), 403);

        $groups = [
            'files' => ['پرونده‌ها', ['created', 'updated', 'deleted', 'restored', 'status_changed', 'owner_added', 'owner_removed'], [Greenhouse::class, Customer::class]],
            'reports' => ['انتشار گزارش', ['report_finalized'], []],
            'sms' => ['پیامک', [
                'report_sms_sent', 'report_sms_logged', 'report_sms_failed', 'greenhouse_sms_requested', 'greenhouse_reminder_scheduled',
                'greenhouse_sms_simulated', 'greenhouse_sms_failed', 'greenhouse_sms_cancelled',
            ], []],
        ];
        $group = $request->query('group');
        $group = is_string($group) && isset($groups[$group]) ? $group : null;
        $activities = Activity::with('actor:id,name')
            ->when($group, function ($query) use ($group, $groups): void {
                [, $events, $subjects] = $groups[$group];
                $query->whereIn('event', $events)->when($subjects, fn ($query) => $query->whereIn('subject_type', $subjects));
            })->orderByDesc('id')->simplePaginate(25)->withQueryString();
        $assignments = ['greenhouse_assigned', 'greenhouse_unassigned'];
        $expertIds = $activities->getCollection()->map(function (Activity $activity) use ($assignments): ?int {
            if (in_array($activity->event, $assignments, true)) {
                return (int) $activity->description;
            }

            return $activity->subject_type === User::class ? (int) $activity->subject_id : null;
        })->filter()->unique();

        return view('workspace.activity', [
            'activities' => $activities,
            'groups' => $groups,
            'group' => $group,
            'experts' => User::withTrashed()->whereKey($expertIds->all())->pluck('name', 'id'),
            'customers' => Customer::withTrashed()->whereKey($activities->pluck('customer_id')->filter()->unique()->all())
                ->pluck('full_name', 'id'),
            'greenhouses' => Greenhouse::withTrashed()->whereKey($activities->pluck('greenhouse_id')->filter()->unique()->all())
                ->pluck('greenhouse_code', 'id'),
        ]);
    }
}
