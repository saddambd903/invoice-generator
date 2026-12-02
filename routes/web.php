<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VerifyController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\Route;

// Public: anyone who scans the QR code on an invoice or receipt can check it is real (no login).
Route::get('/verify/{token}', [VerifyController::class, 'show'])
    ->where('token', Invoice::VERIFY_TOKEN_PATTERN)->middleware('throttle:30,1')->name('verify.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => redirect()->route('invoices.index'));
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Invoice and vendor URLs use random IDs (see App\Models\Concerns\HasPublicId), never counting numbers.
    Route::resource('invoices', InvoiceController::class)->where(['invoice' => Invoice::PUBLIC_ID_PATTERN]);
    Route::post('/invoices/{invoice}/finalize', [InvoiceController::class, 'finalize'])
        ->where('invoice', Invoice::PUBLIC_ID_PATTERN)->name('invoices.finalize');
    Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])
        ->where('invoice', Invoice::PUBLIC_ID_PATTERN)->middleware('throttle:30,1')->name('payments.store');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])
        ->where('payment', Payment::PUBLIC_ID_PATTERN)->name('payments.show');
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
        ->where('payment', Payment::PUBLIC_ID_PATTERN)->name('payments.destroy');

    Route::get('/vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::post('/vendors', [VendorController::class, 'store'])->name('vendors.store');
    Route::get('/vendors/export', [VendorController::class, 'export'])->name('vendors.export');
    Route::get('/vendors/lookup', [VendorController::class, 'lookup'])->name('vendors.lookup');
    Route::get('/vendors/{vendor}', [VendorController::class, 'show'])->where('vendor', Vendor::PUBLIC_ID_PATTERN)->name('vendors.show');
    Route::put('/vendors/{vendor}', [VendorController::class, 'update'])->where('vendor', Vendor::PUBLIC_ID_PATTERN)->name('vendors.update');
    Route::delete('/vendors/{vendor}', [VendorController::class, 'destroy'])->where('vendor', Vendor::PUBLIC_ID_PATTERN)->name('vendors.destroy');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'updateProfile'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('account.password');

    Route::get('/business', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/business', [ProfileController::class, 'update'])->name('profile.update');

    // Super admin panel: every account, read-only. Anyone else gets "Not Found".
    Route::middleware(EnsureSuperAdmin::class)->prefix('super-admin')->name('admin.')->group(function () {
        Route::get('/', [SuperAdminController::class, 'index'])->name('index');
        Route::get('/accounts/{account}', [SuperAdminController::class, 'show'])
            ->where('account', User::PUBLIC_ID_PATTERN)->name('show');
    });
});
