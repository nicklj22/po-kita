<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LoginHistoryController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\SellerController;
use App\Http\Controllers\Admin\SellerSuspensionController;
use App\Http\Controllers\Admin\StoreVerificationController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BatchDuplicateController;
use App\Http\Controllers\BatchExportController;
use App\Http\Controllers\BatchOrderController;
use App\Http\Controllers\BatchQrCodeController;
use App\Http\Controllers\BatchRecapController;
use App\Http\Controllers\BatchStatusController;
use App\Http\Controllers\BatchUpdateController;
use App\Http\Controllers\BulkOrderStatusController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinalPaymentRequestController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManualPaymentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderLookupController;
use App\Http\Controllers\OrderRefundController;
use App\Http\Controllers\OrderReviewController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\PaymentReviewController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PublicBatchController;
use App\Http\Controllers\PublicReportController;
use App\Http\Controllers\PublicStoreController;
use App\Http\Controllers\RefundProofController;
use App\Http\Controllers\ShippingFeeController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\UnavailableItemsController;
use App\Http\Middleware\RedirectOldLinks;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware(RedirectOldLinks::class)->group(function () {
    Route::get('stores/{store:slug}', PublicStoreController::class)->name('stores.public');
    Route::get('po/{batch:slug}', PublicBatchController::class)->name('batches.public');
    Route::get('po/{batch:slug}/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
});
Route::post('po/{batch:slug}/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');

Route::get('stores/{store:slug}/report', [PublicReportController::class, 'create'])->name('stores.report');
Route::post('stores/{store:slug}/report', [PublicReportController::class, 'store'])->middleware('throttle:reports');

Route::get('track', [OrderLookupController::class, 'create'])->name('orders.lookup');
Route::post('track', [OrderLookupController::class, 'store'])->middleware('throttle:lookup');

Route::middleware('signed')->group(function () {
    Route::get('track/{order:code}', OrderTrackingController::class)->name('orders.track');
    Route::get('track/{order:code}/refunds/{refund}/proof', RefundProofController::class)->scopeBindings()->name('orders.track.refund-proof');
    Route::post('track/{order:code}/payments/manual', ManualPaymentController::class)->middleware('throttle:payments')->name('orders.payments.manual');
    Route::post('track/{order:code}/review', OrderReviewController::class)->middleware('throttle:reviews')->name('orders.review');
});

Route::middleware(['auth', 'verified', 'has.store'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

Route::middleware(['auth', 'verified', 'role:seller'])->group(function () {
    Route::get('store', [StoreController::class, 'edit'])->name('store.edit');
    Route::put('store', [StoreController::class, 'update'])->name('store.update');

    Route::middleware('has.store')->group(function () {
        Route::resource('payment-methods', PaymentMethodController::class)
            ->except('show')
            ->middlewareFor(['edit', 'update'], 'can:update,payment_method')
            ->middlewareFor('destroy', 'can:delete,payment_method');

        Route::resource('batches', BatchController::class)
            ->except('destroy')
            ->middlewareFor(['show', 'edit', 'update'], 'can:update,batch');

        Route::middleware('can:update,batch')->group(function () {
            Route::patch('batches/{batch}/status', BatchStatusController::class)->name('batches.status');
            Route::post('batches/{batch}/duplicate', BatchDuplicateController::class)->name('batches.duplicate');
            Route::post('batches/{batch}/updates', [BatchUpdateController::class, 'store'])->middleware('throttle:announcements')->name('batches.updates.store');
            Route::delete('batches/{batch}/updates/{update}', [BatchUpdateController::class, 'destroy'])->scopeBindings()->name('batches.updates.destroy');
            Route::get('batches/{batch}/qr-code', BatchQrCodeController::class)->name('batches.qr-code');
            Route::get('batches/{batch}/orders', BatchOrderController::class)->name('batches.orders.index');
            Route::patch('batches/{batch}/orders', BulkOrderStatusController::class)->name('batches.orders.status');
            Route::get('batches/{batch}/recap', BatchRecapController::class)->name('batches.recap');
            Route::get('batches/{batch}/export/{report}.{format}', BatchExportController::class)
                ->whereIn('report', ['orders', 'recap', 'labels'])
                ->whereIn('format', ['xlsx', 'pdf'])
                ->name('batches.export');
        });

        Route::get('payments', [PaymentReviewController::class, 'index'])->name('payments.index');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
        Route::get('notifications/{notification}', [NotificationController::class, 'show'])->whereUuid('notification')->name('notifications.show');

        Route::middleware('can:review,payment')->group(function () {
            Route::get('payments/{payment}/proof', PaymentProofController::class)->name('payments.proof');
            Route::patch('payments/{payment}/approve', [PaymentReviewController::class, 'approve'])->name('payments.approve');
            Route::patch('payments/{payment}/reject', [PaymentReviewController::class, 'reject'])->name('payments.reject');
        });

        Route::middleware('can:update,order')->group(function () {
            Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
            Route::patch('orders/{order}/tracking-number', [OrderController::class, 'update'])->name('orders.tracking-number');
            Route::patch('orders/{order}/shipping-fee', ShippingFeeController::class)->name('orders.shipping-fee');
            Route::patch('orders/{order}/status', OrderStatusController::class)->name('orders.status');
            Route::patch('orders/{order}/unavailable-items', UnavailableItemsController::class)->name('orders.unavailable-items');
            Route::patch('orders/{order}/refund', OrderRefundController::class)->name('orders.refund');
            Route::get('orders/{order}/refunds/{refund}/proof', RefundProofController::class)->scopeBindings()->name('orders.refund-proof');
            Route::patch('orders/{order}/final-payment', FinalPaymentRequestController::class)->name('orders.final-payment');
        });

        Route::resource('batches.products', ProductController::class)
            ->shallow()
            ->except(['index', 'show'])
            ->middlewareFor(['create', 'store'], 'can:update,batch')
            ->middlewareFor(['edit', 'update'], 'can:update,product')
            ->middlewareFor('destroy', 'can:delete,product');
    });
});

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('sellers', [SellerController::class, 'index'])->name('sellers.index');

    Route::middleware('can:manage,seller')->group(function () {
        Route::put('sellers/{seller}/suspension', [SellerSuspensionController::class, 'store'])->name('sellers.suspend');
        Route::delete('sellers/{seller}/suspension', [SellerSuspensionController::class, 'destroy'])->name('sellers.unsuspend');
        Route::put('sellers/{seller}/verification', [StoreVerificationController::class, 'store'])->name('sellers.verify');
        Route::delete('sellers/{seller}/verification', [StoreVerificationController::class, 'destroy'])->name('sellers.unverify');
    });

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::patch('reports/{report}', [ReportController::class, 'update'])->name('reports.update');

    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::get('logins', LoginHistoryController::class)->name('logins.index');
});

require __DIR__.'/settings.php';
