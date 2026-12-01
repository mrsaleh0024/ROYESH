<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Greenhouse;
use App\Services\GreenhouseCompleteness;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GreenhouseCompleteness $completeness): View
    {
        $user = $request->user();
        $canEdit = $user->hasWorkspacePermission(WorkspacePermission::EditGreenhouse);
        $records = Greenhouse::visibleTo($user)
            ->select('id', 'greenhouse_code', 'name', 'area_m2', 'status', 'completeness_percent', 'updated_at',
                'structure_type_id', 'cultivation_type_id', 'responsible_expert_id', 'province_id', 'city_id', 'address', 'latitude', 'longitude')
            ->withCount(['zones', 'cycles'])
            ->with(['zones' => fn ($query) => $query->select('id', 'greenhouse_id', 'name', 'code', 'area_m2', 'capacity_plants', 'status')->orderBy('id')->limit(6)])
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(9);

        $nextActions = [];
        if ($canEdit && $records->isNotEmpty()) {
            $types = DB::table('greenhouse_options')->join('catalog_items', 'catalog_items.id', '=', 'greenhouse_options.catalog_item_id')
                ->whereIn('greenhouse_options.greenhouse_id', $records->pluck('id'))
                ->get(['greenhouse_options.greenhouse_id', 'catalog_items.type'])->groupBy('greenhouse_id');
            foreach ($records as $record) {
                $nextActions[$record->id] = $completeness->nextAction($record, $types->get($record->id, collect())->pluck('type')->all());
            }
        }

        return view('dashboard', [
            'records' => $records,
            'nextActions' => $nextActions,
            'archivedRecords' => $user->isSeniorExpert()
                ? Greenhouse::onlyTrashed()->select('id', 'name', 'greenhouse_code')->latest('deleted_at')->paginate(10, ['*'], 'archived')
                : collect(),
        ]);
    }
}
