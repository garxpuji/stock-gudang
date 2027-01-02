<?php

use App\Http\Controllers\FieldMasterController;
use Illuminate\Support\Facades\Route;

Route::prefix('field-master')->name('field-master.')->controller(FieldMasterController::class)->group(function () {
    Route::get('/', 'index')->middleware('role:superadmin,admin_gudang,admin_integrasi')->name('index');

    Route::middleware('role:superadmin,admin_gudang')->group(function () {
        Route::post('technicians', 'saveTechnician')->name('technicians.store');
        Route::put('technicians/{technician}', 'saveTechnician')->whereNumber('technician')->name('technicians.update');
        Route::post('groups', 'saveGroup')->name('groups.store');
        Route::put('groups/{group}', 'saveGroup')->whereNumber('group')->name('groups.update');
    });

    Route::middleware('role:superadmin,admin_integrasi')->group(function () {
        Route::post('reconcile', 'reconcile')->middleware('throttle:admin-changes')->name('reconcile');
        Route::post('accounts', 'storeAccount')->name('accounts.store');
        Route::post('accounts/{account}/retire', 'retireAccount')->whereNumber('account')->name('accounts.retire');
    });
});
