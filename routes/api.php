<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\Api\StylistController;
use Illuminate\Support\Facades\Route;

// Public Authentication
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);


Route::post('/auth/social/complete', [SocialAuthController::class, 'complete']);

// Login with Google and Facebook
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
    ->whereIn('provider', ['google', 'facebook']);
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'facebook']);

// Public read-only browsing (no login needed)
Route::get('/services', [ServiceController::class, 'index']);
Route::get('/services/{id}', [ServiceController::class, 'show']);
Route::get('/stylists', [StylistController::class, 'index']);
Route::get('/stylists/{id}', [StylistController::class, 'show']);
Route::get('/stylists/{id}/working-hours', [StylistController::class, 'workingHours']);
Route::get('/availability', [AvailabilityController::class, 'index']);

// Protected Routes (Sanctum + Active User)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Services (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::post('/services', [ServiceController::class, 'store']);
        Route::put('/services/{id}', [ServiceController::class, 'update']);
        Route::delete('/services/{id}', [ServiceController::class, 'destroy']);
    });

    // Stylists & Working Hours (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::post('/stylists', [StylistController::class, 'store']);
        Route::put('/stylists/{id}', [StylistController::class, 'update']);
        Route::delete('/stylists/{id}', [StylistController::class, 'destroy']);
        Route::put('/stylists/{id}/services', [StylistController::class, 'updateServices']);
        Route::put('/stylists/{id}/working-hours', [StylistController::class, 'updateWorkingHours']);
    });

    // Customers
    Route::middleware('role:admin,receptionist')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index']);
        Route::post('/customers', [CustomerController::class, 'store']);
    });
    Route::middleware('role:admin,receptionist,customer')->group(function () {
        Route::get('/customers/{id}', [CustomerController::class, 'show']);
        Route::put('/customers/{id}', [CustomerController::class, 'update']);
    });
    Route::middleware('role:admin')->delete('/customers/{id}', [CustomerController::class, 'destroy']);

    // Appointments
    Route::get('/appointments', [AppointmentController::class, 'index']);
    Route::get('/appointments/{id}', [AppointmentController::class, 'show']);
    Route::middleware('role:customer,receptionist,admin')->post('/appointments', [AppointmentController::class, 'store']);
    Route::middleware('role:receptionist,admin')->patch('/appointments/{id}/confirm', [AppointmentController::class, 'confirm']);
    Route::middleware('role:customer,receptionist,admin')->patch('/appointments/{id}/reschedule', [AppointmentController::class, 'reschedule']);
    Route::middleware('role:customer,receptionist,admin')->patch('/appointments/{id}/cancel', [AppointmentController::class, 'cancel']);
    Route::middleware('role:stylist,receptionist,admin')->patch('/appointments/{id}/status', [AppointmentController::class, 'updateStatus']);
    Route::middleware('role:admin,receptionist')->get('/appointments/{id}/history', [AppointmentController::class, 'history']);

    // Payments
    Route::middleware('role:receptionist,admin')->group(function () {
        Route::post('/appointments/{id}/payment', [PaymentController::class, 'store']);
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/{id}', [PaymentController::class, 'show']);
    });

    // Reports
    Route::middleware('role:admin,receptionist')->get('/reports/daily', [ReportController::class, 'daily']);
    Route::middleware('role:admin')->get('/reports/revenue', [ReportController::class, 'revenue']);
});