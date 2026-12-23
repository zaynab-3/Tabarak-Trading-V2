<?php

use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\OrderItemImageController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\PolicyController;
use App\Http\Controllers\Storefront\PublicMediaController;
use App\Http\Controllers\Storefront\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->to(rtrim(config('app.url'), '/').'/shop');
})->name('home');
Route::get('/shop', [ShopController::class, 'index'])->name('shop');
Route::get('/search', [ShopController::class, 'index'])->name('search');
Route::get('/products/{product}', ProductController::class)->name('products.show');
Route::get('/company-policy', PolicyController::class)->name('policy');
Route::get('/cart', [CartController::class, 'index'])->block(10, 10)->name('cart.index');
Route::post('/cart/items/{product}', [CartController::class, 'store'])->block(10, 10)->name('cart.items.store');
Route::patch('/cart/items/{product}', [CartController::class, 'update'])->block(10, 10)->name('cart.items.update');
Route::delete('/cart/items/{product}', [CartController::class, 'destroy'])->block(10, 10)->name('cart.items.destroy');
Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:10,1')->block(30, 15)->name('orders.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::get('/orders/{order}/invoice.pdf', [OrderController::class, 'invoice'])->middleware('throttle:30,1')->name('orders.invoice');
Route::get('/orders/{order}/receipt', [OrderController::class, 'receipt'])->middleware('throttle:30,1')->name('orders.receipt');
Route::get('/orders/{order}/items/{orderItem}/image', OrderItemImageController::class)->name('orders.items.image');
Route::get('/media/{medium}', PublicMediaController::class)->name('media.show');
