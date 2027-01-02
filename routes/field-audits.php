<?php

use App\Http\Controllers\FieldAuditController;
use Illuminate\Support\Facades\Route;

Route::prefix('field-audits')->name('field-audits.')->controller(FieldAuditController::class)
    ->middleware('role:auditor,supervisor,manajemen,admin_gudang,superadmin')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{audit}', 'show')->whereNumber('audit')->name('show');

        Route::middleware('role:auditor,superadmin')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/{audit}/question', 'question')->whereNumber('audit')->name('question');
            Route::post('/{audit}/propose', 'propose')->whereNumber('audit')->name('propose');
        });

        Route::middleware('role:supervisor,superadmin')->group(function () {
            Route::post('/{audit}/decide', 'decide')->whereNumber('audit')->name('decide');
            Route::post('/periods', 'close')->name('close');
        });
    });
