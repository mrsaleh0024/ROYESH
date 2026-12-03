<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkspaceSectionController extends Controller
{
    public function greenhouses(Request $request): View
    {
        $user = $request->user();
        $showOwners = $user->hasWorkspacePermission(WorkspacePermission::ViewContact);
        $canOpenArchive = $user->isSeniorExpert();
        $archived = $request->boolean('archived');
        abort_if($archived && ! $canOpenArchive, 403);

        return view('workspace.greenhouse-directory', [
            'archived' => $archived,
            'canOpenArchive' => $canOpenArchive,
            'showOwners' => $showOwners,
            'greenhouses' => Greenhouse::visibleTo($user)
                ->when($archived, fn ($query) => $query->onlyTrashed())
                ->with(['province:id,label_fa', 'city:id,label_fa'])
                ->when($showOwners, fn ($query) => $query->with('customer:id,full_name'))
                ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString(),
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
