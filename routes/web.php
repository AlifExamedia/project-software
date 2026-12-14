<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesktopAppController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SystemStatsController;
use App\Http\Controllers\TerminalController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('home');

Route::post('projects/refresh', [ProjectController::class, 'refresh'])->name('projects.refresh');

Route::prefix('apps/{app}')->name('apps.')->controller(DesktopAppController::class)->group(function (): void {
    Route::post('open', 'open')->name('open');
    Route::post('quit', 'quit')->name('quit');
    Route::post('windows/focus', 'focusWindow')->name('windows.focus');
    Route::post('windows/close', 'closeWindow')->name('windows.close');
});

Route::get('apps', [DesktopAppController::class, 'index'])->name('apps.index');

Route::get('system', SystemStatsController::class)->name('system');

Route::post('settings/{pane}', [DesktopAppController::class, 'openSettings'])
    ->whereIn('pane', ['accessibility', 'automation'])
    ->name('settings.open');

Route::controller(TerminalController::class)->name('terminals.')->group(function (): void {
    Route::get('terminals', 'index')->name('index');
    Route::post('projects/{project}/terminals', 'store')->name('store');
    Route::post('projects/{project}/terminals/stop', 'stopProject')->name('stop-project');
    Route::get('terminals/{terminal}/output', 'output')->name('output');
    Route::post('terminals/{terminal}/stop', 'stop')->name('stop');
    Route::delete('terminals/{terminal}', 'destroy')->name('destroy');
});
