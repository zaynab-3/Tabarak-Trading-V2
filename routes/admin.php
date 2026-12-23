<?php

use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\BulkProductDetailsController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportBatchController;
use App\Http\Controllers\Admin\ImportBatchAnalysisController;
use App\Http\Controllers\Admin\ImportBatchImageController;
use App\Http\Controllers\Admin\ImportBatchPublicationController;
use App\Http\Controllers\Admin\ImportItemController;
use App\Http\Controllers\Admin\ImportItemPublicationController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MediaOrderController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderDeletionNoticeController;
use App\Http\Controllers\Admin\OrderDeletionNoticeItemImageController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductDuplicateController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\ProductOrderController;
use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

$adminPrefix = trim((string) config('admin.path', 'tabarak-manage'), '/');
if ($adminPrefix === '') {
    $adminPrefix = 'tabarak-manage';
}

Route::prefix($adminPrefix)->name('admin.')->group(function () {
    Route::middleware(['guest', 'admin.gate'])->group(function () {
        Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
        Route::post('/login', [AdminSessionController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('/logout', [AdminSessionController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('/products/order', [ProductOrderController::class, 'index'])->name('products.order.index');
        Route::put('/products/order', [ProductOrderController::class, 'update'])->name('products.order.update');
        Route::get('/products/bulk-details', [BulkProductDetailsController::class, 'index'])->name('products.bulk.index');
        Route::put('/products/bulk-details', [BulkProductDetailsController::class, 'update'])->name('products.bulk.update');
        Route::get('/products/duplicates', [ProductDuplicateController::class, 'index'])->name('products.duplicates.index');
        Route::resource('products', ProductController::class)->except(['show']);
        Route::resource('orders', OrderController::class)->only(['index', 'show', 'destroy']);
        Route::resource('order-notices', OrderDeletionNoticeController::class)->only(['index', 'show']);
        Route::get('/order-notices/{orderNotice}/items/{item}/image', OrderDeletionNoticeItemImageController::class)->name('order-notices.items.image');
        Route::patch('/orders/{order}/invoice-details', [OrderController::class, 'updateInvoiceDetails'])->name('orders.invoice-details.update');
        Route::patch('/orders/{order}/complete', [OrderController::class, 'complete'])->name('orders.complete');
        Route::patch('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
        Route::patch('/products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
        Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
        Route::delete('/products/{product}/images/{productImage}', [ProductImageController::class, 'destroy'])->name('products.images.destroy');
        Route::patch('/products/{product}/images/{productImage}/primary', [ProductImageController::class, 'primary'])->name('products.images.primary');

        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update']);
        Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('brands', BrandController::class)->only(['index', 'store', 'update']);
        Route::patch('/brands/{brand}/toggle', [BrandController::class, 'toggle'])->name('brands.toggle');

        Route::put('/media/order', [MediaOrderController::class, 'update'])->name('media.order.update');
        Route::resource('media', MediaController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('/imports/delete', [ImportBatchController::class, 'destroyMany'])->name('imports.destroy-many');
        Route::get('/imports/missing-prices', [ImportBatchPublicationController::class, 'missingPrices'])->name('imports.missing-prices.index');
        Route::patch('/imports/missing-prices', [ImportBatchPublicationController::class, 'saveMissingPrices'])->name('imports.missing-prices.update');
        Route::resource('imports', ImportBatchController::class)->parameters(['imports' => 'importBatch'])->only(['index', 'store', 'show', 'destroy']);
        Route::post('/imports/{importBatch}/images', [ImportBatchImageController::class, 'store'])->name('imports.images.store');
        Route::post('/imports/{importBatch}/analysis', [ImportBatchAnalysisController::class, 'store'])->name('imports.analysis.store');
        Route::patch('/imports/{importBatch}/prices', [ImportBatchPublicationController::class, 'prices'])->name('imports.prices.update');
        Route::post('/imports/{importBatch}/publish', [ImportBatchPublicationController::class, 'store'])->name('imports.publish.store');
        Route::post('/imports/{importBatch}/items/delete', [ImportItemController::class, 'destroyMany'])->name('imports.items.destroy-many');
        Route::delete('/imports/{importBatch}/items/{importItem}', [ImportItemController::class, 'destroy'])->name('imports.items.destroy');
        Route::post('/imports/{importBatch}/items/{importItem}/publish', [ImportItemPublicationController::class, 'store'])->name('imports.items.publish.store');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
