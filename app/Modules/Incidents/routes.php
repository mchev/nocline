<?php

use App\Modules\Incidents\Http\Controllers\IncidentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('incidents')->name('incidents.')->group(function () {
    Route::get('/', [IncidentController::class, 'index'])->name('index');
    Route::get('{incident}', [IncidentController::class, 'show'])->name('show');
    Route::post('{incident}/acknowledge', [IncidentController::class, 'acknowledge'])->name('acknowledge');
    Route::post('{incident}/resolve', [IncidentController::class, 'resolve'])->name('resolve');
    Route::post('{incident}/notes', [IncidentController::class, 'storeNote'])->name('notes.store');
});
