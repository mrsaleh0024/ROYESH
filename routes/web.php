<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GreenhouseRecordController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\WorkspaceActivityController;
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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/invite/{token}', [InvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('invitations.show');
    Route::post('/invite/{token}', [InvitationController::class, 'store'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('invitations.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/greenhouses/{id}/restore', function (int $id) {
        $record = Greenhouse::onlyTrashed()->findOrFail($id);
        Gate::authorize('restore', $record);
        $record->restore();

        return new RedirectResponse(route('dashboard'));
    })->name('greenhouses.restore');
    Route::get('/greenhouses/create', CreateGreenhouse::class)->name('greenhouses.create');
    Route::get('/greenhouses/{greenhouse}', GreenhouseRecordController::class)->name('greenhouses.show');
    Route::get('/greenhouses/{greenhouse}/complete', RecordWizard::class)->name('greenhouses.complete');
    Route::get('/greenhouses/{greenhouse}/cultivation', Cultivation::class)->name('greenhouses.cultivation');
    Route::get('/greenhouses/{greenhouse}/zones', Zones::class)->name('greenhouses.zones');

    Route::post('/logout', function (Logout $logout) {
        $logout();

        return redirect()->route('login');
    })->name('logout');

    Route::middleware('role:super_admin')->prefix('admin')->group(function () {
        Route::get('/experts', ExpertManager::class)->name('admin.experts');
        Route::get('/activity', WorkspaceActivityController::class)->name('admin.activity');
        Route::get('/catalog', CatalogManager::class)->name('admin.catalog');
    });
});
