<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Greenhouse;
use App\Models\User;
use Illuminate\Contracts\View\View;

class WorkspaceActivityController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(auth()->user()?->isSeniorExpert(), 403);

        $activities = Activity::with('actor:id,name')->orderByDesc('id')->simplePaginate(25);
        $assignments = ['greenhouse_assigned', 'greenhouse_unassigned'];
        $expertIds = $activities->getCollection()->map(function (Activity $activity) use ($assignments): ?int {
            if (in_array($activity->event, $assignments, true)) {
                return (int) $activity->description;
            }

            return $activity->subject_type === User::class ? (int) $activity->subject_id : null;
        })->filter()->unique();

        return view('workspace.activity', [
            'activities' => $activities,
            'experts' => User::withTrashed()->whereKey($expertIds->all())->pluck('name', 'id'),
            'greenhouses' => Greenhouse::withTrashed()->whereKey($activities->pluck('greenhouse_id')->filter()->unique()->all())
                ->pluck('greenhouse_code', 'id'),
        ]);
    }
}
