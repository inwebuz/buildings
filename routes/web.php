<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

Route::prefix(LaravelLocalization::setLocale())->middleware(LaravelLocalizationRedirectFilter::class)->group(function (): void {
    Route::get('/', [ProjectController::class, 'index'])->name('home');
    Route::post('leads', [LeadController::class, 'store'])->middleware('throttle:10,1')->name('leads.store');
    Route::get('catalog', [UnitController::class, 'index'])->name('units.index');
    Route::get('catalog/{id}', [UnitController::class, 'show'])->whereNumber('id')->name('units.show');
    Route::get('contacts', [ProjectController::class, 'contacts'])->name('contacts');

    Route::prefix('projects/{slug}')->controller(ProjectController::class)->group(function (): void {
        Route::get('/', 'show')->name('projects.show');
        Route::get('scene', 'scene')->middleware('cache.headers:private;no_cache;etag')->name('projects.scene');
        Route::get('units', 'units')->middleware('cache.headers:private;no_cache;etag')->name('projects.units');
        Route::get('blocks/{block}/{floor?}/{unit?}', 'show')
            ->whereNumber(['block', 'unit'])->where('floor', '-?[0-9]+')->name('projects.select');
    });
});
