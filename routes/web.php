<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\MenuImportController;
use App\Http\Controllers\OrderController;
use App\Http\Middleware\ShopAdmin;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\ServingOption;
use App\Services\Telegram;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $menu = MenuItem::where('active', true)->orderBy('id')->get();
    return response()->view('shop', [
        'localCheckout' => OrderController::allowsLocalCheckout($request),
        'menu' => $menu->mapWithKeys(fn (MenuItem $item) => [$item->id => $item->shopView()]),
        'categories' => MenuCategory::orderBy('id')->get()->map(
            fn (MenuCategory $category) => [$category->slug, $category->name_en, $category->name_km]
        ),
        'servingOptions' => ServingOption::all()->map(
            fn (ServingOption $option) => [$option->slug, $option->name_en, $option->name_km]
        ),
        'featured' => $menu->first(),
        'sizes' => config('shop.sizes'),
        'sweetness' => config('shop.sweetness'),
        'pickupMinutes' => config('shop.pickup_minutes'),
    ])->header('Cache-Control', 'no-store');
});

Route::post('/orders/query', [OrderController::class, 'index'])->middleware('throttle:60,1,shop-order-history');
Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:30,1,shop-order-create')->block(12, 8);
Route::post('/customer/profile', [OrderController::class, 'profile'])->middleware('throttle:30,1,shop-customer-profile');
Route::post('/customer/language', [OrderController::class, 'language'])->middleware('throttle:30,1,shop-customer-language');
Route::post('/telegram/webhook', TelegramWebhookController::class);
Route::get('/telegram/open', function (Request $request, Telegram $telegram) {
    $link = $telegram->mainAppLink();
    abort_if($link === null, 503);

    return response()->view('telegram-open', [
        'link' => $link,
        'khmer' => $request->query('lang') === 'km',
    ])->header('Cache-Control', 'no-store');
});
Route::get('/telegram/start', fn () => response()->view('telegram-start')->header('Cache-Control', 'no-store'));
Route::post('/telegram/start', [TelegramWebhookController::class, 'refresh'])->middleware('throttle:30,1,telegram-start');

Route::get('/menu/{item}/poster', [AdminController::class, 'poster']);
Route::get('/admin/login', [AdminController::class, 'login']);
Route::post('/admin/login', [AdminController::class, 'authenticate'])->middleware('throttle:5,1,shop-admin-login');
Route::prefix('admin')->middleware(ShopAdmin::class)->group(function () {
    Route::get('/', [AdminController::class, 'dashboard']);
    Route::post('/logout', [AdminController::class, 'logout']);
    Route::patch('/orders/{order}', [AdminController::class, 'orderStatus']);
    Route::get('/menu/new', [AdminController::class, 'newItem'])->name('admin.menu.new');
    Route::get('/menu/import', [MenuImportController::class, 'show'])->name('admin.menu.import');
    Route::get('/menu/import/template', [MenuImportController::class, 'template'])->name('admin.menu.import.template');
    Route::post('/menu/import', [MenuImportController::class, 'store'])->name('admin.menu.import.store');
    Route::get('/menu/categories/new/{item?}', [AdminController::class, 'newCategory'])
        ->whereNumber('item')->name('admin.menu.categories.new');
    Route::post('/menu/categories/{item?}', [AdminController::class, 'storeCategory'])
        ->whereNumber('item')->name('admin.menu.categories.store');
    Route::get('/menu/serving-options/new/{item?}', [AdminController::class, 'newServingOption'])
        ->whereNumber('item')->name('admin.menu.serving-options.new');
    Route::post('/menu/serving-options/{item?}', [AdminController::class, 'storeServingOption'])
        ->whereNumber('item')->name('admin.menu.serving-options.store');
    Route::get('/menu/{item}/edit', [AdminController::class, 'editItem'])->name('admin.menu.edit');
    Route::post('/menu', [AdminController::class, 'storeItem']);
    Route::patch('/menu/{item}', [AdminController::class, 'updateItem']);
    Route::post('/promotions', [AdminController::class, 'createPromotion']);
    Route::get('/promotions/{promotion}', [AdminController::class, 'promotion'])->whereNumber('promotion');
    Route::post('/promotions/{promotion}/queue', [AdminController::class, 'queuePromotion'])->whereNumber('promotion');
});
