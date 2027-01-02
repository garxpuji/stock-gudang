<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DamagedGoodController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentSettingController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\GoogleSheetSettingController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\StockInController;
use App\Http\Controllers\StockMutationController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockOutController;
use App\Http\Controllers\StockRequestController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TechnicianTeamController;
use App\Http\Controllers\TelegramSettingController;
use App\Http\Controllers\ToolAuditController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Guest Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Protected Warehouse Routes
Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    require __DIR__.'/field-master.php';
    require __DIR__.'/field-audits.php';
    require __DIR__.'/field.php';

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Manajemen Pengguna (Khusus Superadmin)
    Route::middleware('role:superadmin')->group(function () {
        Route::resource('users', UserController::class)->except('show')
            ->middlewareFor(['store', 'update', 'destroy'], 'throttle:admin-changes');
        Route::get('settings/documents', [DocumentSettingController::class, 'edit'])->name('document-settings.edit');
        Route::put('settings/documents', [DocumentSettingController::class, 'update'])->middleware('throttle:admin-changes')->name('document-settings.update');
        Route::get('settings/google-sheets', [GoogleSheetSettingController::class, 'edit'])->name('google-sheets.edit');
        Route::put('settings/google-sheets', [GoogleSheetSettingController::class, 'update'])->middleware('throttle:admin-changes')->name('google-sheets.update');
        Route::post('settings/google-sheets/sync', [GoogleSheetSettingController::class, 'sync'])->middleware('throttle:5,1')->name('google-sheets.sync');
        Route::get('settings/telegram', [TelegramSettingController::class, 'edit'])->name('telegram.edit');
        Route::put('settings/telegram', [TelegramSettingController::class, 'update'])->middleware('throttle:admin-changes')->name('telegram.update');
        Route::post('settings/telegram/test', [TelegramSettingController::class, 'test'])->middleware('throttle:5,1')->name('telegram.test');
        Route::post('settings/telegram/{log}/retry', [TelegramSettingController::class, 'retry'])->middleware('throttle:10,1')->name('telegram.retry');
    });

    // Administrasi Gudang, Master Data & Rekonsiliasi (Superadmin & Admin Gudang)
    Route::middleware('role:superadmin,admin_gudang')->group(function () {
        Route::post('stock-requests/{stockRequest}/approve', [StockRequestController::class, 'approve'])->name('stock-requests.approve');
        Route::post('stock-requests/{stockRequest}/reject', [StockRequestController::class, 'reject'])->name('stock-requests.reject');
        // Daftarkan rute write/create sebelum {product} agar /products/create tidak bentrok
        Route::resource('products', ProductController::class)->except(['index', 'show']);

        Route::get('opname', [StockOpnameController::class, 'index'])->name('opname.index');
        Route::get('opname/create', [StockOpnameController::class, 'create'])->name('opname.create');
        Route::post('opname', [StockOpnameController::class, 'store'])->name('opname.store');

        Route::post('damaged-goods/{damagedGood}/resolve', [DamagedGoodController::class, 'resolve'])->name('damaged-goods.resolve');

        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::resource('units', UnitController::class)->except(['show']);
        Route::resource('locations', LocationController::class)->except(['show']);
        Route::resource('suppliers', SupplierController::class)->except(['show']);
        Route::resource('technician-teams', TechnicianTeamController::class)->except(['show']);

        // Write routes registered before tools/{tool} so /tools/create does not collide
        Route::resource('tools', ToolController::class)->except(['index', 'show']);
        Route::post('tool-audits/items/{toolAuditItem}/resolve', [ToolAuditController::class, 'resolveItem'])->name('tool-audits.items.resolve');
    });

    Route::middleware('role:superadmin,staff_gudang')->group(function () {
        Route::get('stock-requests/create', [StockRequestController::class, 'create'])->name('stock-requests.create');
        Route::post('stock-requests', [StockRequestController::class, 'save'])->name('stock-requests.store');
        Route::get('stock-requests/{stockRequest}/edit', [StockRequestController::class, 'edit'])->name('stock-requests.edit');
        Route::put('stock-requests/{stockRequest}', [StockRequestController::class, 'save'])->name('stock-requests.update');
        Route::post('stock-requests/{stockRequest}/submit', [StockRequestController::class, 'submit'])->name('stock-requests.submit');
        Route::post('stock-requests/{stockRequest}/dispatch', [StockRequestController::class, 'dispatchGoods'])->name('stock-requests.dispatch');
    });

    // Operasional Harian Gudang (Superadmin, Admin Gudang & Staff Gudang)
    Route::middleware('role:superadmin,admin_gudang,staff_gudang')->group(function () {
        Route::resource('products', ProductController::class)->only(['index', 'show']);

        Route::resource('tools', ToolController::class)->only(['index', 'show']);
        Route::post('tools/{tool}/assign', [ToolController::class, 'assign'])->name('tools.assign');
        Route::post('tools/{tool}/return', [ToolController::class, 'returnToWarehouse'])->name('tools.return');
        Route::get('tool-assignments/{assignment}/print', [ToolController::class, 'printBast'])->name('tool-assignments.print');

        Route::get('tool-audits/team-tools/{technicianTeam}', [ToolAuditController::class, 'teamTools'])->name('tool-audits.team-tools');
        Route::get('tool-audits/items/{toolAuditItem}/photo', [ToolAuditController::class, 'photo'])->name('tool-audits.items.photo');
        Route::get('tool-audits/{toolAudit}/print', [ToolAuditController::class, 'print'])->name('tool-audits.print');
        Route::resource('tool-audits', ToolAuditController::class)->only(['index', 'create', 'store', 'show']);

        Route::resource('stock-in', StockInController::class)->except(['edit', 'update', 'destroy']);

        Route::get('stock-requests', [StockRequestController::class, 'index'])->name('stock-requests.index');
        Route::get('stock-requests/{stockRequest}', [StockRequestController::class, 'show'])->name('stock-requests.show');
        Route::post('stock-requests/{stockRequest}/cancel', [StockRequestController::class, 'cancel'])->name('stock-requests.cancel');

        Route::redirect('stock-out/create', '/stock-requests');
        Route::resource('stock-out', StockOutController::class)->only(['index', 'show']);
        Route::get('stock-out/{stockOut}/print', [StockOutController::class, 'print'])->name('stock-out.print');

        Route::resource('returns', ReturnController::class)->except(['edit', 'update', 'destroy']);
        Route::get('returns/{return}/print', [ReturnController::class, 'print'])->name('returns.print');

        Route::get('damaged-goods/{damagedGood}/photo', [DamagedGoodController::class, 'photo'])->name('damaged-goods.photo');
        Route::resource('damaged-goods', DamagedGoodController::class)->except(['edit', 'update', 'destroy']);

        Route::get('mutations', [StockMutationController::class, 'index'])->name('mutations.index');

        Route::prefix('export')->name('export.')->middleware('throttle:exports')->group(function () {
            Route::get('/products', [ExportController::class, 'exportProducts'])->name('products');
            Route::get('/stock-out', [ExportController::class, 'exportStockOut'])->name('stock-out');
            Route::get('/returns', [ExportController::class, 'exportReturns'])->name('returns');
            Route::get('/damaged-goods', [ExportController::class, 'exportDamagedGoods'])->name('damaged-goods');
            Route::get('/tools', [ExportController::class, 'exportTools'])->name('tools');
            Route::get('/tool-audits', [ExportController::class, 'exportToolAudits'])->name('tool-audits');
        });
    });
});
