<?php

use App\Http\Controllers\Auth\CashierAuthController;
use App\Http\Controllers\Auth\SupervisorAuthController;
use App\Http\Controllers\Auth\SupremeAuthController;
use App\Http\Controllers\Cashier\AnalyticsController;
use App\Http\Controllers\Cashier\CustomersController;
use App\Http\Controllers\Cashier\DashboardController;
use App\Http\Controllers\Cashier\PosController;
use App\Http\Controllers\Cashier\ProductsController;
use App\Http\Controllers\Supervisor\SupervisorBillingController;
use App\Http\Controllers\Supervisor\SupervisorCashierController;
use App\Http\Controllers\Supervisor\SupervisorDashboardController;
use App\Http\Controllers\Supreme\SupremeDashboardController;
use App\Http\Controllers\Supreme\SupremeSubscriptionController;
use App\Http\Controllers\Supreme\SupremeTenantController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Prefix 'login' dipakai untuk 3 peran autentikasi: supreme, supervisor, dan cashier.
| Prefix 'supreme', 'supervisor' & 'cashier' dilindungi middleware berbasis HttpOnly JWT cookie.
|
*/

// ======================= LOGIN ROUTES =======================
Route::prefix('login')->group(function () {
    Route::post('/supreme', [SupremeAuthController::class, 'login']);
    Route::post('/supervisor', [SupervisorAuthController::class, 'login']);
    Route::post('/cashier', [CashierAuthController::class, 'login']);
});

// ======================= REGISTER ROUTES =======================
Route::prefix('register')->group(function () {
    Route::post('/supervisor', [SupervisorAuthController::class, 'register']);
});

// ======================= SUPERVISOR ROUTES =======================
Route::prefix('supervisor')->group(function () {
    // Session & Profile (tanpa middleware, karena /me itu sendiri yg jadi checker)
    Route::get('/me', [SupervisorAuthController::class, 'me']);
    Route::post('/logout', [SupervisorAuthController::class, 'logout']);

    // Protected Routes — wajib login supervisor dulu
    Route::middleware('supervisor.auth')->group(function () {
        // Dashboard konsolidasi seluruh outlet: omset, transaksi, AOV, tren jam.
        Route::get('/dashboard', [SupervisorDashboardController::class, 'index']);

        // Pengaturan bisnis: supervisor_users + brands + tenants
        Route::patch('/settings', [SupervisorAuthController::class, 'updateSettings']);

        // Subscription & Billing (selalu di-scope oleh tenant dari JWT)
        Route::get('/billing', [SupervisorBillingController::class, 'index']);
        Route::post('/billing/upgrade', [SupervisorBillingController::class, 'upgrade']);

        // Akun Kasir & Cabang (1 akun kasir = 1 outlet, dibuat dalam 1 transaksi)
        Route::get('/cashiers', [SupervisorCashierController::class, 'index']);
        Route::post('/cashiers', [SupervisorCashierController::class, 'store']);
        Route::patch('/cashiers/{cashier}', [SupervisorCashierController::class, 'update']);
        Route::delete('/cashiers/{cashier}', [SupervisorCashierController::class, 'destroy']);
        Route::get('/outlets', [SupervisorCashierController::class, 'outlets']);
    });
});

// ======================= CASHIER ROUTES =======================
Route::prefix('cashier')->group(function () {
    // Session & Profile (tanpa middleware, karena /me itu sendiri yg jadi checker)
    Route::get('/me', [CashierAuthController::class, 'me']);
    Route::post('/logout', [CashierAuthController::class, 'logout']);

    // Protected Routes — wajib login kasir dulu
    Route::middleware('cashier.auth')->group(function () {
        // Dashboard kasir: statistik, tren penjualan, kategori, produk terlaris & order terbaru.
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Business Intelligence: tren pendapatan, pola keramaian, peak hours & slow moving.
        Route::get('/analytics', [AnalyticsController::class, 'index']);

        // Endpoint operasional kasir lain bisa ditambahkan di sini.
        Route::get('/products', [ProductsController::class, 'index']);
        Route::post('/products', [ProductsController::class, 'store']);

        // Database pelanggan & CRM outlet (dipakai halaman Customers dan autocomplete POS).
        Route::get('/customers', [CustomersController::class, 'index']);
        Route::post('/customers', [CustomersController::class, 'store']);
        Route::patch('/customers/{customer}', [CustomersController::class, 'update']);
        Route::delete('/customers/{customer}', [CustomersController::class, 'destroy']);

        // Transaksi POS & riwayat pesanan.
        Route::get('/orders', [PosController::class, 'index']);
        Route::post('/orders', [PosController::class, 'store']);
    });
});

// ======================= SUPREME ADMIN ROUTES =======================
Route::prefix('supreme')->group(function () {
    // Session & Profile (tanpa middleware, karena /me itu sendiri yg jadi checker)
    Route::get('/me', [SupremeAuthController::class, 'me']);
    Route::post('/logout', [SupremeAuthController::class, 'logout']);

    // Protected Routes — wajib login dulu
    Route::middleware('supreme.auth')->group(function () {
        // 1. Dashboard Overview
        Route::get('/dashboard/stats', [SupremeDashboardController::class, 'stats']);

        // 2. Tenant Management
        Route::get('/tenants', [SupremeTenantController::class, 'index']);
        Route::get('/tenants/{id}', [SupremeTenantController::class, 'show']);
        Route::patch('/tenants/{id}/status', [SupremeTenantController::class, 'updateStatus']);

        // 3. Subscription & Billing
        Route::get('/subscriptions', [SupremeSubscriptionController::class, 'index']);
        Route::get('/invoices', [SupremeSubscriptionController::class, 'invoices']);
        Route::post('/subscriptions/{id}/renew', [SupremeSubscriptionController::class, 'renew']);
    });
});
