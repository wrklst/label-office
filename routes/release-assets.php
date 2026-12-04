<?php

use App\Http\Controllers\DownloadLinkController;
use App\Http\Controllers\ReleaseDatabaseController;
use App\Http\Controllers\ReleaseExportController;
use App\Http\Controllers\ReleaseFileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'label', 'label.admin'])->group(function () {
    Route::get('release-metadata', [ReleaseExportController::class, 'metadata'])->name('releases.metadata');
    Route::get('download-links', [DownloadLinkController::class, 'index'])->name('download-links.index');
    Route::post('download-links', [DownloadLinkController::class, 'store'])->middleware('throttle:6,1')->name('download-links.store');
    Route::delete('download-links/{download_link}', [DownloadLinkController::class, 'destroy'])->name('download-links.destroy');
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

Route::get('label-office-discogs.user.js', [ReleaseDatabaseController::class, 'userscript'])->name('discogs-userscript');
