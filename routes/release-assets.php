<?php

use App\Http\Controllers\DownloadLinkController;
use App\Http\Controllers\LinkPageController;
use App\Http\Controllers\ReleaseCalendarController;
use App\Http\Controllers\ReleaseDatabaseController;
use App\Http\Controllers\ReleaseExportController;
use App\Http\Controllers\ReleaseFileController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Releases\ReleaseImageSize;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::middleware(['auth', 'verified', 'label', 'label.admin'])->group(function () {
    Route::get('release-metadata', [ReleaseExportController::class, 'metadata'])->name('releases.metadata');
    Route::get('download-links', [DownloadLinkController::class, 'index'])->name('download-links.index');
    Route::post('download-links', [DownloadLinkController::class, 'store'])->middleware('throttle:6,1')->name('download-links.store');
    Route::delete('download-links/{download_link}', [DownloadLinkController::class, 'destroy'])->name('download-links.destroy');
    Route::post('releases/{release}/link-pages', [LinkPageController::class, 'store'])->middleware('throttle:20,1')->name('link-pages.store');
    Route::get('link-pages/{link_page}', [LinkPageController::class, 'edit'])->name('link-pages.edit');
    Route::put('link-pages/{link_page}', [LinkPageController::class, 'update'])->name('link-pages.update');
    Route::delete('link-pages/{link_page}', [LinkPageController::class, 'destroy'])->name('link-pages.destroy');
    Route::get('releases/{release}/package', [ReleaseExportController::class, 'package'])->middleware('throttle:12,1')->name('releases.package');
    Route::get('releases/{release}/subvert-package', [ReleaseExportController::class, 'subvertPackage'])->middleware(['service:subvert', 'throttle:12,1'])->name('releases.subvert-package');
    Route::get('releases/{release}/bandcamp-package', [ReleaseExportController::class, 'bandcampPackage'])->middleware(['service:bandcamp', 'throttle:12,1'])->name('releases.bandcamp-package');
    Route::get('releases/{release}/zebralution-package', [ReleaseExportController::class, 'zebralutionPackage'])->middleware(['service:zebralution', 'throttle:12,1'])->name('releases.zebralution-package');
    Route::get('releases/{release}/ddex', [ReleaseExportController::class, 'ddex'])->middleware('service:ddex')->name('releases.ddex');
    Route::get('releases/{release}/musicbrainz', [ReleaseDatabaseController::class, 'musicBrainz'])->name('releases.musicbrainz');
    Route::get('releases/{release}/musicbrainz/added', [ReleaseDatabaseController::class, 'musicBrainzAdded'])->name('releases.musicbrainz-added');
    Route::get('releases/{release}/discogs', [ReleaseDatabaseController::class, 'discogs'])->name('releases.discogs');
    Route::post('releases/{release}/musicbrainz/record', [ReleaseDatabaseController::class, 'musicBrainzRecord'])->middleware('throttle:60,1')->name('releases.musicbrainz-record');
    Route::post('releases/{release}/databases/refresh', [ReleaseDatabaseController::class, 'refresh'])->middleware('throttle:20,1')->name('releases.databases-refresh');

    Route::post('releases/{release}/files', [ReleaseFileController::class, 'store'])->name('release-files.store');
    Route::get('release-files/{release_file}', [ReleaseFileController::class, 'show'])->name('release-files.show');
    Route::patch('release-files/{release_file}', [ReleaseFileController::class, 'update'])->name('release-files.update');
    Route::delete('release-files/{release_file}', [ReleaseFileController::class, 'destroy'])->name('release-files.destroy');
    Route::post('release-files/{release_file}/preview', [ReleaseFileController::class, 'preview'])->name('release-files.preview');
    Route::get('releases/{release}/file-previews', [ReleaseFileController::class, 'previews'])->name('release-files.previews');
});

// A download link opens without an account: the token in it is what gives access.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('download/{token}', [DownloadLinkController::class, 'show'])->name('download-links.show');
    Route::get('download/{token}/metadata.csv', [DownloadLinkController::class, 'metadata'])->name('download-links.metadata');
    Route::get('download/{token}/{release}', [DownloadLinkController::class, 'download'])->whereNumber('release')->name('download-links.download');
});

// A link page is public: whoever has its address opens it. Many people come from one address of a
// phone network or of a service that shows previews, so far more requests are let through than above.
// Nothing here knows a session: a visitor gets no cookie, and the page says so in its privacy policy.
Route::middleware('throttle:300,1')->withoutMiddleware([
    EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class,
    PreventRequestForgery::class, HandleAppearance::class, HandleInertiaRequests::class,
])->group(function () {
    Route::get('lnk/{code}/cover-{size}.jpg', [LinkPageController::class, 'cover'])->whereAlphaNumeric('code')
        ->whereIn('size', [ReleaseImageSize::Medium->value, ReleaseImageSize::Share->value])->name('link-pages.cover');
    Route::get('lnk/{code}/audio/{track}.mp3', [LinkPageController::class, 'audio'])->whereAlphaNumeric('code')->whereNumber('track')->name('link-pages.audio');
    // The same track as the WebM copy a listening link plays where the browser can.
    Route::get('lnk/{code}/audio/{track}.webm', [LinkPageController::class, 'audio'])->whereAlphaNumeric('code')->whereNumber('track')->defaults('format', 'webm')->name('link-pages.stream');
    Route::post('lnk/{code}/click/{position}', [LinkPageController::class, 'click'])->whereAlphaNumeric('code')->whereNumber('position')->name('link-pages.click');
    Route::get('lnk/{code}/legal/privacy', [LinkPageController::class, 'privacy'])->whereAlphaNumeric('code')->name('link-pages.privacy');
    Route::get('lnk/{code}/legal/imprint', [LinkPageController::class, 'imprint'])->whereAlphaNumeric('code')->name('link-pages.imprint');
    Route::get('lnk/{code}/{slug?}', [LinkPageController::class, 'show'])->whereAlphaNumeric('code')->name('link-pages.show');
    // The feed of a label's release dates, for a calendar application, which cannot sign in.
    Route::get('cal/{token}.ics', [ReleaseCalendarController::class, 'feed'])->whereAlphaNumeric('token')->name('calendar.feed');
});

Route::get('label-office-discogs.user.js', [ReleaseDatabaseController::class, 'userscript'])->name('discogs-userscript');
