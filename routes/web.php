<?php

use App\Http\Controllers\GalleryController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PhotoFileController;
use App\Http\Controllers\PhotoThumbnailController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class);

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store']);
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::delete('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::resource('galleries', GalleryController::class)->except(['create', 'edit']);
    Route::resource('galleries.photos', PhotoController::class)->only(['store', 'update', 'destroy'])->scoped();

    // Thumbnail URLs carry the photo's updated_at and originals never change, so browsers may keep both...
    Route::middleware('cache.headers:private;max_age=31536000;immutable')
        ->scopeBindings()
        ->prefix('/galleries/{gallery}/photos/{photo}')
        ->name('galleries.photos.')
        ->group(function () {
            Route::get('/file', PhotoFileController::class)->name('file');
            Route::get('/thumbnail', PhotoThumbnailController::class)->name('thumbnail');
        });
});

// Unknown URLs need the web middleware too, so they render the Inertia error page...
Route::fallback(fn () => abort(404));
