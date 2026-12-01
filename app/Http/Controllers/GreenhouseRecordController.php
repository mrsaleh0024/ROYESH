<?php

namespace App\Http\Controllers;

use App\Models\Greenhouse;
use App\Services\ActivityLogger;
use App\Services\VisitWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class GreenhouseRecordController extends Controller
{
    public function __invoke(Greenhouse $greenhouse, ActivityLogger $audit, VisitWorkspace $visits): View
    {
        Gate::authorize('view', $greenhouse);
        $canSeeContact = Gate::allows('viewContact', $greenhouse);
        $canSeeNotes = Gate::allows('viewInternalNotes', $greenhouse);
        $customer = $canSeeContact || $canSeeNotes ? $greenhouse->customer()->first() : null;
        $audit->log($greenhouse, 'record_viewed', description: 'overview');

        return view('workspace.greenhouse', [
            'greenhouse' => $greenhouse,
            'contact' => $canSeeContact ? $customer : null,
            'notes' => $canSeeNotes ? [$greenhouse->notes, $customer?->notes] : null,
            'canSeeVisits' => $visits->canSeeHistory(auth()->user()),
        ]);
    }
}
