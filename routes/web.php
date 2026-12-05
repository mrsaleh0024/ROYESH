<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GreenhouseRecordController;
use App\Http\Controllers\GreenhouseScheduleController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PublicReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SmsTemplateController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\WorkspaceActivityController;
use App\Http\Controllers\WorkspaceSectionController;
use App\Livewire\Actions\Logout;
use App\Livewire\Admin\CatalogManager;
use App\Livewire\Admin\ExpertManager;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Greenhouse\CreateGreenhouse;
use App\Livewire\Greenhouse\Cultivation;
use App\Livewire\Greenhouse\RecordWizard;
use App\Livewire\Greenhouse\Zones;
use App\Models\Greenhouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/invite/{token}', [InvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('invitations.show');
    Route::post('/invite/{token}', [InvitationController::class, 'store'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('invitations.store');
});

Route::prefix('r/{token}')->where(['token' => '(?:[a-f0-9]{64}|[A-Za-z0-9_-]{22})'])->name('public-reports.')->controller(PublicReportController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'unlock')->middleware('throttle:8,1')->name('unlock');
    Route::get('/files/{asset}', 'asset')->name('asset');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/assistant', [AssistantConversationController::class, 'index'])->name('assistant.general');
    Route::get('/assistant/panel/{greenhouse?}', [AssistantConversationController::class, 'panel'])->whereNumber('greenhouse')->name('assistant.panel');
    Route::prefix('assistant/conversations')->name('assistant.conversations.')->controller(AssistantConversationController::class)->group(function () {
        Route::get('/greenhouses', 'searchGreenhouses')->middleware('throttle:60,1')->name('draft-greenhouses');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::patch('/{conversation}', 'rename')->whereNumber('conversation')->name('rename');
        Route::delete('/{conversation}', 'destroy')->whereNumber('conversation')->name('destroy');
        Route::get('/{conversation}', 'index')->whereNumber('conversation')->name('show');
        Route::get('/{conversation}/greenhouses', 'searchGreenhouses')->whereNumber('conversation')->middleware('throttle:60,1')->name('greenhouses');
        Route::post('/{conversation}/greenhouse', 'assignGreenhouse')->whereNumber('conversation')->name('greenhouse');
        Route::post('/{conversation}/messages', 'send')->whereNumber('conversation')->middleware('throttle:20,1')->name('send');
        Route::post('/{conversation}/cancel', 'cancel')->whereNumber('conversation')->middleware('throttle:30,1')->name('cancel');
        Route::post('/{conversation}/messages/{message}/edit', 'edit')->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('edit');
        Route::post('/{conversation}/messages/{message}/review', 'review')->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('review');
        Route::post('/{conversation}/messages/{message}/retry', 'retry')->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('retry');
        Route::post('/{conversation}/messages/{message}/confirm', 'confirm')->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('confirm');
        Route::get('/{conversation}/messages/{message}/{kind}', 'media')->whereNumber(['conversation', 'message'])->whereIn('kind', ['image', 'audio'])->name('media');
    });
    Route::post('/assistant/chat/{greenhouse?}', [AssistantController::class, 'chat'])->middleware('throttle:20,1')->name('assistant.chat');
    Route::get('/greenhouses/{greenhouse}/assistant', [AssistantController::class, 'show'])->name('assistant.show');
    Route::post('/greenhouses/{greenhouse}/assistant', [AssistantController::class, 'ask'])->middleware('throttle:20,1')->name('assistant.ask');
    Route::get('/assistant/sources', [AssistantController::class, 'sources'])->name('assistant.sources');
    Route::put('/assistant/sources/{source}', [AssistantController::class, 'changeSource'])->name('assistant.sources.update');
    Route::post('/assistant/sources/{source}/confirm', [AssistantController::class, 'confirmSource'])->name('assistant.sources.confirm');
    Route::prefix('greenhouses/{greenhouse}/reports')->name('reports.')->controller(ReportController::class)->group(function () {
        Route::get('/', 'index')->withTrashed()->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/visit-source/{visit}', 'visitSource')->whereNumber('visit')->name('visit-source');
        Route::post('/visit-source/{visit}/draft', 'visitDraft')->whereNumber('visit')->middleware('throttle:10,1')->name('visit-draft');
        Route::post('/', 'store')->name('store');

        Route::prefix('{report}')->where(['report' => '[0-9]+'])->group(function () {
            Route::get('/', 'show')->withTrashed()->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::post('/revise', 'revise')->name('revise');
            Route::post('/finalize', 'finalize')->name('finalize');
            Route::get('/owners/create', 'createOwner')->name('owners.create');
            Route::post('/owners', 'storeOwner')->name('owners.store');
            Route::post('/links', 'issue')->name('issue');
            Route::delete('/links/{link}', 'revoke')->whereNumber('link')->withTrashed()->name('revoke');
            Route::post('/links/{link}/sms', 'sms')->whereNumber('link')->name('sms');
            Route::get('/versions/{version}/files/{asset}', 'asset')->whereNumber('version')->withTrashed()->name('asset');
        });
    });
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/greenhouses', [WorkspaceSectionController::class, 'greenhouses'])->name('greenhouses.index');
    Route::get('/customers', [WorkspaceSectionController::class, 'customers'])->name('customers.index');
    Route::get('/customers/create', [WorkspaceSectionController::class, 'createCustomer'])->name('customers.create');
    Route::post('/customers', [WorkspaceSectionController::class, 'storeCustomer'])->name('customers.store');
    Route::get('/customers/{customer}', [WorkspaceSectionController::class, 'customer'])->name('customers.show');
    Route::get('/customers/{customer}/edit', [WorkspaceSectionController::class, 'editCustomer'])->name('customers.edit');
    Route::patch('/customers/{customer}', [WorkspaceSectionController::class, 'updateCustomer'])->name('customers.update');
    Route::patch('/customers/{customer}/notes', [WorkspaceSectionController::class, 'updateCustomerNotes'])->name('customers.notes.update');
    Route::get('/reports', [WorkspaceSectionController::class, 'reports'])->name('reports.overview');
    Route::get('/sms', [WorkspaceSectionController::class, 'sms'])->name('sms.index');
    Route::view('/settings', 'workspace.settings')->name('settings.index');
    Route::post('/greenhouses/{id}/restore', function (Request $request, int $id) {
        $record = Greenhouse::onlyTrashed()->findOrFail($id);
        Gate::authorize('restore', $record);
        $record->restore();

        return new RedirectResponse($request->boolean('from_archive')
            ? route('greenhouses.index', ['archived' => 1])
            : route('dashboard'));
    })->name('greenhouses.restore');
    Route::get('/greenhouses/create', CreateGreenhouse::class)->name('greenhouses.create');
    Route::get('/greenhouses/{greenhouse}', GreenhouseRecordController::class)->name('greenhouses.show');
    Route::post('/greenhouses/{greenhouse}/owners', [GreenhouseRecordController::class, 'addOwner'])->name('greenhouses.owners.store');
    Route::delete('/greenhouses/{greenhouse}/owners/{customer}', [GreenhouseRecordController::class, 'removeOwner'])->name('greenhouses.owners.destroy');
    Route::post('/greenhouses/{greenhouse}/schedule', [GreenhouseScheduleController::class, 'store'])
        ->middleware('throttle:20,1')->name('greenhouses.schedule.store');
    Route::patch('/greenhouses/{greenhouse}/schedule/{schedule}', [GreenhouseScheduleController::class, 'update'])
        ->whereNumber('schedule')->name('greenhouses.schedule.update');
    Route::delete('/greenhouses/{greenhouse}/schedule/{schedule}', [GreenhouseScheduleController::class, 'destroy'])
        ->whereNumber('schedule')->name('greenhouses.schedule.destroy');
    Route::patch('/greenhouses/{greenhouse}/notes', [GreenhouseRecordController::class, 'updateNotes'])->name('greenhouses.notes.update');
    Route::get('/greenhouses/{greenhouse}/complete', RecordWizard::class)->name('greenhouses.complete');
    Route::get('/greenhouses/{greenhouse}/cultivation', Cultivation::class)->name('greenhouses.cultivation');
    Route::get('/greenhouses/{greenhouse}/zones', Zones::class)->name('greenhouses.zones');
    Route::prefix('greenhouses/{greenhouse}/visits')->name('visits.')->controller(VisitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{visit}', 'show')->whereNumber('visit')->name('show');
        Route::get('/{visit}/edit', 'edit')->whereNumber('visit')->name('edit');
        Route::put('/{visit}', 'update')->whereNumber('visit')->name('update');
        Route::post('/{visit}/status', 'status')->whereNumber('visit')->name('status');
        Route::post('/{visit}/entries', 'entry')->whereNumber('visit')->name('entries.store');
        Route::put('/{visit}/entries/{entry}', 'updateEntry')->whereNumber(['visit', 'entry'])->name('entries.update');
        Route::post('/{visit}/issues', 'issue')->whereNumber('visit')->name('issues.store');
        Route::put('/{visit}/issues/{issue}', 'updateIssue')->whereNumber(['visit', 'issue'])->name('issues.update');
        Route::post('/{visit}/issues/{issue}/actions', 'action')->whereNumber(['visit', 'issue'])->name('actions.store');
        Route::put('/{visit}/issues/{issue}/actions/{action}', 'updateAction')->whereNumber(['visit', 'issue', 'action'])->name('actions.update');
        Route::get('/{visit}/photos/{photo}', 'photo')->whereNumber(['visit', 'photo'])->name('photos.show');
    });

    Route::post('/logout', function (Logout $logout) {
        $logout();

        return redirect()->route('login');
    })->name('logout');

    Route::middleware('role:super_admin')->prefix('admin')->group(function () {
        Route::get('/sms-templates', [SmsTemplateController::class, 'index'])->name('admin.sms-templates');
        Route::post('/sms-templates', [SmsTemplateController::class, 'save'])->name('admin.sms-templates.store');
        Route::put('/sms-templates/{template}', [SmsTemplateController::class, 'save'])->whereNumber('template')->name('admin.sms-templates.update');
        Route::view('/sms-settings', 'workspace.sms-settings')->name('admin.sms-settings');
        Route::post('/sms-settings/test', [SmsTemplateController::class, 'testLog'])->middleware('throttle:5,1')->name('admin.sms-settings.test');
        Route::get('/assistant', [AssistantController::class, 'settings'])->name('admin.assistant');
        Route::get('/assistant/health', [AssistantController::class, 'health'])->name('admin.assistant.health');
        Route::put('/assistant', [AssistantController::class, 'saveSettings'])->name('admin.assistant.update');
        Route::post('/assistant/test', [AssistantController::class, 'test'])->middleware('throttle:5,1')->name('admin.assistant.test');
        Route::get('/report-branding', [ReportController::class, 'branding'])->name('admin.report-branding');
        Route::get('/report-branding/{asset}', [ReportController::class, 'brandingAsset'])->whereIn('asset', ['logo', 'stamp', 'signature'])->name('admin.report-branding.asset');
        Route::put('/report-branding', [ReportController::class, 'updateBranding'])->name('admin.report-branding.update');
        Route::get('/experts', ExpertManager::class)->name('admin.experts');
        Route::get('/activity', WorkspaceActivityController::class)->name('admin.activity');
        Route::get('/catalog', CatalogManager::class)->name('admin.catalog');
    });
});
