<?php

use App\Http\Controllers\FieldController;
use Illuminate\Support\Facades\Route;

Route::prefix('field')->name('field.')->controller(FieldController::class)->group(function () {
    Route::middleware('role:superadmin,admin_gudang,auditor,supervisor,manajemen')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('journal', 'journal')->name('journal');
        Route::get('export', 'export')->middleware('throttle:exports')->name('export');
        Route::get('reports', 'reports')->name('reports');
        Route::post('reports/{report}', 'review')->whereNumber('report')->middleware('role:superadmin,auditor')->name('review');
    });
    Route::get('recoveries', 'recoveries')->middleware('role:superadmin,admin_gudang,staff_gudang,auditor,supervisor,manajemen')->name('recoveries');
    Route::post('recoveries/{recovery}', 'receive')->whereNumber('recovery')->middleware('role:superadmin,staff_gudang')->name('receive');
});
