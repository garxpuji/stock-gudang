<?php

use App\Http\Controllers\FieldApiController;
use App\Http\Middleware\AuthenticateFieldSource;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/field/{source}')->where(['source' => 'PSB|MTC'])
    ->middleware(['throttle:120,1', AuthenticateFieldSource::class])
    ->controller(FieldApiController::class)->name('api.field.')->group(function () {
        Route::get('inventory', 'inventory')->name('inventory');
        Route::post('requests', 'submit')->name('submit');
        Route::post('reports', 'report')->name('report');
        Route::post('jobs', 'job')->name('job');
        Route::post('clarifications/{audit}', 'reply')->whereNumber('audit')->name('reply');
        Route::post('returns', 'returnNotice')->name('returns');
        Route::post('returns/cancel', 'cancelReturn')->name('returns.cancel');
    });
