<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\VisitAction;
use App\Services\ActivityLogger;
use App\Services\ReportWorkspace;
use App\Services\VisitWorkspace;
use App\Support\Mobile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GreenhouseRecordController extends Controller
{
    public function addOwner(Request $request, Greenhouse $greenhouse, ActivityLogger $audit): RedirectResponse
    {
        Gate::authorize('manageOwners', $greenhouse);
        $data = $request->validateWithBag('owner', ['customer_code' => ['required', 'string', 'max:20']]);
        $code = strtoupper(Mobile::latinDigits($data['customer_code']));

        DB::transaction(function () use ($greenhouse, $code, $audit): void {
            $record = Greenhouse::query()->lockForUpdate()->findOrFail($greenhouse->id);
            $customer = Customer::query()->where('customer_code', $code)->lockForUpdate()->first();
            if (! $customer) {
                throw ValidationException::withMessages(['customer_code' => 'مشتری با این کد یافت نشد.'])->errorBag('owner');
            }
            if ($record->customer_id !== $customer->id && $record->additionalOwners()->syncWithoutDetaching([$customer->id])['attached'] !== []) {
                $audit->log($record, 'owner_added', ['owner_customer_id' => ['old' => null, 'new' => $customer->id]]);
            }
        }, 3);

        return redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-owners')->with('owner_notice', 'مشتری در فهرست مالکان گلخانه است.');
    }

    public function removeOwner(Greenhouse $greenhouse, Customer $customer, ActivityLogger $audit): RedirectResponse
    {
        Gate::authorize('manageOwners', $greenhouse);

        DB::transaction(function () use ($greenhouse, $customer, $audit): void {
            $record = Greenhouse::query()->lockForUpdate()->findOrFail($greenhouse->id);
            abort_if($record->customer_id === $customer->id, 422);
            if ($record->additionalOwners()->detach($customer->id)) {
                $audit->log($record, 'owner_removed', ['owner_customer_id' => ['old' => $customer->id, 'new' => null]]);
            }
        }, 3);

        return redirect()->to(route('greenhouses.show', $greenhouse).'#greenhouse-owners')->with('owner_notice', 'ارتباط مالک با گلخانه برداشته شد.');
    }

    public function updateNotes(Request $request, Greenhouse $greenhouse): RedirectResponse
    {
        Gate::authorize('update', $greenhouse);
        Gate::authorize('viewInternalNotes', $greenhouse);
        $data = $request->validateWithBag('notes', ['notes' => ['present', 'nullable', 'string', 'max:10000']]);
        $greenhouse->update($data);

        return redirect()->to(route('greenhouses.show', $greenhouse).'#internal-notes')->with('notes_notice', 'یادداشت ذخیره شد.');
    }

    public function __invoke(Greenhouse $greenhouse, ActivityLogger $audit, VisitWorkspace $visits, ReportWorkspace $reports): View
    {
        Gate::authorize('view', $greenhouse);
        $canSeeContact = Gate::allows('viewContact', $greenhouse);
        $canSeeNotes = Gate::allows('viewInternalNotes', $greenhouse);
        $customer = $canSeeContact || $canSeeNotes ? $greenhouse->customer()->first() : null;
        $user = auth()->user();
        $canSeeVisits = $visits->canSeeHistory($user);
        $focusEvent = $canSeeVisits ? request()->integer('event') : 0;
        $canSeeReports = $reports->canView($user, $greenhouse);
        $canSendSms = $canSeeContact && $user->hasWorkspacePermission(WorkspacePermission::ShareReports);
        $greenhouse->load(['province:id,label_fa', 'city:id,label_fa']);
        $audit->log($greenhouse, 'record_viewed', description: 'overview');

        return view('workspace.greenhouse', [
            'greenhouse' => $greenhouse,
            'canSeeContact' => $canSeeContact,
            'contact' => $canSeeContact ? $customer : null,
            'additionalOwners' => $canSeeContact ? $greenhouse->additionalOwners()->orderBy('full_name')->orderBy('customers.id')->get() : collect(),
            'notes' => $canSeeNotes ? [$greenhouse->notes, $customer?->notes] : null,
            'canSeeVisits' => $canSeeVisits,
            'canSeeReports' => $canSeeReports,
            'canSendSms' => $canSendSms,
            'focusEvent' => $focusEvent,
            'upcomingEvents' => $canSeeVisits ? $greenhouse->schedules()->where('kind', 'event')->where('status', 'recorded')
                ->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->orderBy('id')->limit(5)->get() : null,
            'scheduleHistory' => $greenhouse->schedules()->whereIn('kind', [
                ...($canSeeVisits ? ['event'] : []), ...($canSendSms ? ['sms', 'reminder'] : []),
            ])->when($focusEvent > 0, fn ($query) => $query->where('kind', 'event')->whereKey($focusEvent))
                ->latest('id')->paginate(10, pageName: 'schedule')->withQueryString()->fragment('greenhouse-history'),
            'workHistory' => Activity::where('greenhouse_id', $greenhouse->id)
                ->whereIn('event', [
                    ...($canSeeVisits ? ['visit_created', 'visit_updated', 'visit_completed', 'visit_cancelled'] : []),
                    ...($canSeeReports ? ['report_draft_saved', 'report_revision_started', 'report_finalized'] : []),
                    ...($canSendSms ? ['report_sms_sent', 'report_sms_logged'] : []),
                ])->latest('occurred_at')->latest('id')->paginate(10, pageName: 'work')->withQueryString()->fragment('greenhouse-history'),
            'latestReport' => $canSeeReports ? Report::where('greenhouse_id', $greenhouse->id)->has('versions')->latest('id')->first() : null,
            'latestVisit' => $canSeeVisits ? $greenhouse->visits()->where('status', 'completed')->latest('visited_at')->latest('id')->first() : null,
            'upcomingVisits' => $canSeeVisits ? $greenhouse->visits()->where('status', 'scheduled')
                ->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->orderBy('id')->limit(5)->get() : null,
            'upcomingActions' => $canSeeVisits ? VisitAction::query()
                ->join('visit_issues', 'visit_issues.id', '=', 'visit_actions.visit_issue_id')
                ->join('visits', 'visits.id', '=', 'visit_issues.visit_id')
                ->where('visits.greenhouse_id', $greenhouse->id)->where('visit_issues.greenhouse_id', $greenhouse->id)
                ->whereIn('visits.status', ['draft', 'completed'])
                ->whereIn('visit_actions.status', ['pending', 'in_progress'])
                ->where('due_on', '>=', today('Asia/Tehran')->toDateString())
                ->orderBy('due_on')->orderBy('visit_actions.id')->limit(5)
                ->get(['visit_actions.title', 'visit_actions.due_on', 'visits.id as visit_id']) : null,
        ]);
    }
}
