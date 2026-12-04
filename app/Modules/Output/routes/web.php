<?php

use App\Modules\Output\Presentation\Http\Controllers\Web\AnyQueryController;
use App\Modules\Output\Presentation\Http\Controllers\Web\ECommerceController;
use App\Modules\Output\Presentation\Http\Controllers\Web\FeedXMLController;
use App\Modules\Output\Presentation\Http\Controllers\Admin\FeedController;
use App\Modules\Output\Presentation\Http\Controllers\Web\SitemapXmlController;
use Illuminate\Support\Facades\Route;

Route::get('/feed/any-query.yml', [FeedXMLController::class, 'anyQuery'])->name('any-query');
Route::get('/feed/{feed}/feed-google.xml', [FeedXMLController::class, 'google'])->name('google');
Route::get('/feed/{feed}/feed-yandex.yml', [FeedXMLController::class, 'yandex'])->name('yandex');

Route::get('/sitemap.xml', [SitemapXmlController::class, 'index'])->name('sitemap');
Route::post('/e-commerce/', [ECommerceController::class, 'e_commerce'])->name('e-commerce');

Route::get('/any-query/feed.yml', [AnyQueryController::class, 'index'])->name('any-query');

Route::group([
    'middleware' => 'role:admin|staff',
    'prefix' => 'admin/output',
    'as' => 'admin.output.',
],function () {
    //FEED
    Route::group([
        'prefix' => 'feed',
        'as' => 'feed.',
    ], function () {
        Route::post('/update/{feed}', [FeedController::class, 'update'])->name('update');

        Route::get('/', [FeedController::class, 'index'])->name('index');
        Route::get('/{id}', [FeedController::class, 'show'])->name('show');
        Route::post('/', [FeedController::class, 'store'])->name('store');
        Route::delete('/{feed}', [FeedController::class, 'destroy'])->name('destroy');
    });

});
