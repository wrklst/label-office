<?php

use App\Enums\ApiAccess;
use App\Http\Controllers\Api\WebsiteController;
use App\Services\Api\ApiRoutes;
use Illuminate\Support\Facades\Route;

/*
 * The API, under /api/v1. Every request signs in with an access token of
 * Laravel Passport ("Authorization: Bearer <token>") and works in the
 * label that token opens; see docs/53-api-and-mcp.md.
 */

Route::middleware(['auth:api', 'label.token'])->group(function () {
    // What a website shows, with fields that stay as they are. Open to every token.
    Route::middleware(ApiAccess::Website->middleware())->prefix('website')->name('website.')->group(function () {
        Route::get('/', [WebsiteController::class, 'label'])->name('label');
        Route::get('releases', [WebsiteController::class, 'releases'])->name('releases');
        Route::get('releases/{release}', [WebsiteController::class, 'release'])->whereNumber('release')->name('release');
        Route::get('artists', [WebsiteController::class, 'artistIndex'])->name('artists');
        Route::get('artists/{artist}', [WebsiteController::class, 'artist'])->name('artist');
    });

    // Everything else is what the pages of the app use.
    ApiRoutes::mirror();
});

// An <img> sends no token: the addresses of images carry a signature instead.
Route::middleware('signed')->prefix('website')->name('website.')->group(function () {
    Route::get('releases/{release}/cover-{size}.jpg', [WebsiteController::class, 'cover'])->whereNumber('release')->name('cover');
    Route::get('artists/{artist}/image', [WebsiteController::class, 'artistImage'])->whereNumber('artist')->name('artist-image');
    Route::get('artist-files/{artist_file}', [WebsiteController::class, 'artistFile'])->whereNumber('artist_file')->name('artist-file');
    Route::get('artist-files/{artist_file}/{size}.jpg', [WebsiteController::class, 'artistFileImage'])->whereNumber('artist_file')->name('artist-file-image');
});
