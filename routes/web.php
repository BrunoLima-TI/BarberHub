<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BarberController;
use App\Http\Controllers\BarberInvitationController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\CommissionRuleController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanySwitchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServiceOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('register.store');
});

Route::get('/convite/{token}', [InvitationAcceptanceController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('invitations.show');

Route::post('/convite/{token}/login', [InvitationAcceptanceController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('invitations.login');

Route::post('/convite/{token}', [InvitationAcceptanceController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('companies.store');
    Route::post('/companies/{company}/switch', CompanySwitchController::class)->name('companies.switch');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::patch('/barbers/{barber}/status', [BarberController::class, 'updateStatus'])->name('barbers.status');
    Route::post('/barbers/{barber}/invitations', [BarberInvitationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('barbers.invitations.store');
    Route::post('/barbers/{barber}/invitations/{invitation}/resend', [BarberInvitationController::class, 'resend'])
        ->middleware('throttle:10,1')
        ->name('barbers.invitations.resend');
    Route::post('/barbers/{barber}/invitations/{invitation}/revoke', [BarberInvitationController::class, 'revoke'])
        ->middleware('throttle:10,1')
        ->name('barbers.invitations.revoke');
    Route::resource('barbers', BarberController::class)->except(['destroy']);

    Route::patch('/customers/{customer}/status', [CustomerController::class, 'updateStatus'])->name('customers.status');
    Route::resource('customers', CustomerController::class)->except(['destroy']);

    Route::patch('/services/{service}/status', [ServiceController::class, 'updateStatus'])->name('services.status');
    Route::resource('services', ServiceController::class)->except(['destroy']);

    Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
    Route::patch('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->name('appointments.reschedule');
    Route::resource('appointments', AppointmentController::class)->except(['destroy']);

    Route::get('/cash', [CashController::class, 'index'])->name('cash.index');
    Route::get('/cash/orders', [ServiceOrderController::class, 'index'])->name('cash.orders.index');
    Route::get('/cash/orders/create', [ServiceOrderController::class, 'create'])->name('cash.orders.create');
    Route::post('/cash/orders', [ServiceOrderController::class, 'store'])->name('cash.orders.store');
    Route::get('/cash/orders/{serviceOrder}', [ServiceOrderController::class, 'show'])->name('cash.orders.show');
    Route::patch('/cash/orders/{serviceOrder}/cancel', [ServiceOrderController::class, 'cancel'])->name('cash.orders.cancel');
    Route::post('/cash/appointments/{appointment}/conclude', [ServiceOrderController::class, 'conclude'])->name('cash.appointments.conclude');

    Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');
    Route::get('/commissions/rules', [CommissionRuleController::class, 'index'])->name('commissions.rules');
    Route::put('/commissions/rules/default', [CommissionRuleController::class, 'updateDefault'])
        ->middleware('throttle:30,1')
        ->name('commissions.rules.default');
    Route::put('/commissions/rules/barbers/{barber}', [CommissionRuleController::class, 'updateBarber'])
        ->middleware('throttle:30,1')
        ->name('commissions.rules.barber');
    Route::get('/commissions/{commission}', [CommissionController::class, 'show'])->name('commissions.show');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('throttle:30,1')
        ->name('reports.index');
    Route::get('/reports/export/{type}', [ReportController::class, 'export'])
        ->middleware('throttle:30,1')
        ->whereIn('type', ['overview', 'revenue', 'services', 'payments', 'barbers'])
        ->name('reports.export');
});
