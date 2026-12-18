<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\TankReadingController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\ActiveStationUser;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'home'])->name('home');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', ActiveStationUser::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('can:report.daily')->name('dashboard');
    Route::get('/sales', [SalesController::class, 'index'])->middleware('can:view-sales')->name('sales.index');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('can:report.daily')->name('reports.index');
    Route::get('/audit-logs', [ReportController::class, 'audit'])->middleware('can:audit.view')->name('audit.index');
    Route::get('/variances', [ReportController::class, 'variances'])->middleware('can:view-variances')->name('variance.index');
    Route::post('/variances/{variance}', [ReconciliationController::class, 'review'])->middleware('can:review-variance')->name('variance.review');
    Route::post('/variances/{variance}/reverse', [ReconciliationController::class, 'reverse'])->middleware('can:reverse-variance')->name('variance.reverse');

    Route::middleware('can:pos.use')->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::post('/pos/cart', [PosController::class, 'addToCart'])->block()->name('pos.cart');
        Route::post('/pos/cart/remove', [PosController::class, 'removeFromCart'])->block()->name('pos.remove');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->block()->name('pos.checkout');
    });
    Route::get('/receipt/{sale}', [PosController::class, 'printReceipt'])->middleware('can:sales.view')->name('pos.receipt');
    Route::post('/sales/{sale}/void', [PosController::class, 'void'])->middleware('can:pos.void')->name('pos.void');

    Route::get('/shifts', [ShiftController::class, 'index'])->middleware('can:shift.view')->name('shift.index');
    Route::post('/shifts', [ShiftController::class, 'open'])->middleware('can:shift.open')->name('shift.open');
    Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])->middleware('can:close-shift,shift')->name('shift.close');
    Route::post('/shifts/{shift}/movements', [ShiftController::class, 'movement'])->middleware('can:variance.approve')->name('shift.movement');
    Route::post('/shifts/{shift}/deposits', [ShiftController::class, 'deposit'])->middleware('can:cash.deposit')->name('shift.deposit');

    Route::get('/tank-readings', [TankReadingController::class, 'index'])->middleware('can:dip.view')->name('tank.readings');
    Route::post('/tank-readings/calculate', [TankReadingController::class, 'calculate'])->middleware('can:dip.record')->name('tank.calculate');
    Route::post('/tank-readings', [TankReadingController::class, 'store'])->middleware('can:dip.record')->name('tank.readings.store');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->middleware('can:inventory.view')->name('delivery.index');
    Route::post('/deliveries', [DeliveryController::class, 'store'])->middleware('can:delivery.record')->name('delivery.store');
    Route::post('/deliveries/{delivery}', [DeliveryController::class, 'post'])->middleware('can:delivery.approve')->name('delivery.post');

    Route::get('/inventory', [InventoryController::class, 'index'])->middleware('can:inventory.view')->name('inventory.index');
    Route::get('/settings', [InventoryController::class, 'settings'])->middleware('can:price.adjust')->name('station.settings');
    Route::post('/inventory/grades/{grade}', [InventoryController::class, 'grade'])->middleware('can:price.adjust')->name('inventory.grade');
    Route::post('/inventory/tanks/{tank?}', [InventoryController::class, 'tank'])->middleware('can:price.adjust')->name('inventory.tank');
    Route::post('/inventory/lubricants/{product?}', [InventoryController::class, 'lubricant'])->middleware('can:price.adjust')->name('inventory.lubricant');
    Route::post('/inventory/charts/{tank}', [InventoryController::class, 'chart'])->middleware('can:price.adjust')->name('inventory.chart');
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->middleware('can:inventory.adjust')->name('inventory.adjust');
    Route::post('/inventory/promotion', [InventoryController::class, 'promotion'])->middleware('can:price.adjust')->name('inventory.promotion');

    Route::get('/lubricants', [ReconciliationController::class, 'index'])->middleware('can:inventory.view')->name('lubricants.index');
    Route::post('/lubricants/counts', [ReconciliationController::class, 'count'])->middleware('can:dip.record')->name('lubricants.count');

    Route::middleware('can:user.manage')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}/details', [UserController::class, 'updateDetails'])->name('users.details.update');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});
