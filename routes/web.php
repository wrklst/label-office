<?php

use App\Http\Controllers\AgreementController;
use App\Http\Controllers\AgreementTemplateController;
use App\Http\Controllers\AirplayController;
use App\Http\Controllers\AirplayResearchController;
use App\Http\Controllers\ArtistController;
use App\Http\Controllers\ArtistFileController;
use App\Http\Controllers\ArtistImageController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataImportController;
use App\Http\Controllers\HandbookController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\MyAgreementController;
use App\Http\Controllers\MyDetailsController;
use App\Http\Controllers\MyReleaseController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\OptionsController;
use App\Http\Controllers\PayeeController;
use App\Http\Controllers\PaymentDetailsController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\PeriodController;
use App\Http\Controllers\PlatformLinkController;
use App\Http\Controllers\PlayCountController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ReleaseCalendarController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\ReleaseIntakeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Settings\ApiTokensController;
use App\Http\Controllers\Settings\BackupsController;
use App\Http\Controllers\Settings\ConnectionsController;
use App\Http\Controllers\Settings\LabelBrandingController;
use App\Http\Controllers\Settings\LabelSettingsController;
use App\Http\Controllers\Settings\TeamController;
use App\Http\Controllers\Settings\TermsController;
use App\Http\Controllers\Settings\UpdatesController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UploadController;
use App\Support\Services;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Called by the updater on this server while the site is in maintenance mode; see bootstrap/app.php.
Route::get('system/code-cache/reset', [UpdatesController::class, 'resetCodeCache'])
    ->middleware(['signed:relative', 'throttle:10,1'])->name('updates.code-cache');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('labels/create', [LabelController::class, 'create'])->name('labels.create');
    Route::post('labels', [LabelController::class, 'store'])->name('labels.store');
    Route::post('labels/{label}/switch', [LabelController::class, 'switch'])->name('labels.switch');

    Route::post('notices/restore', [NoticeController::class, 'restore'])->name('notices.restore');
    Route::post('notices/{notice}/hide', [NoticeController::class, 'hide'])->whereIn('notice', NoticeController::KEYS)->name('notices.hide');
    Route::put('reports/columns', [ReportController::class, 'remember'])->name('reports.columns');

    Route::middleware('label')->group(function () {
        Route::get('my-statements', [PortalController::class, 'index'])->name('portal.index');
        Route::get('my-statements/{statement}', [PortalController::class, 'show'])->name('portal.show')->whereNumber('statement');
        Route::get('my-statements/{statement}/download', [PortalController::class, 'download'])->name('portal.download')->whereNumber('statement');

        Route::get('my-details', [MyDetailsController::class, 'index'])->name('my-details.index');
        Route::put('my-details/{label}', [MyDetailsController::class, 'update'])->name('my-details.update')->whereNumber('label');

        Route::get('my-agreements', [MyAgreementController::class, 'index'])->name('my-agreements.index');
        Route::get('my-agreements/{agreement}', [MyAgreementController::class, 'show'])->name('my-agreements.show')->whereNumber('agreement');
        Route::get('my-agreements/{agreement}/pdf', [MyAgreementController::class, 'pdf'])->name('my-agreements.pdf')->whereNumber('agreement');
        Route::get('my-agreements/{agreement}/signed-copy', [MyAgreementController::class, 'signedCopy'])->name('my-agreements.signed-copy')->whereNumber('agreement');
        // Handing files in: sixty a minute, enough for the masters of an album one after the other.
        Route::post('my-agreements/{agreement}/uploads/sign', [MyAgreementController::class, 'signUpload'])->middleware('throttle:60,1')->name('my-agreements.uploads.sign')->whereNumber('agreement');
        Route::post('my-agreements/{agreement}/deliverables/{deliverable}', [MyAgreementController::class, 'deliver'])->middleware('throttle:60,1')->name('my-agreements.deliver')->whereNumber(['agreement', 'deliverable']);
        Route::get('my-agreements/{agreement}/deliverables/{deliverable}/sheet', [MyAgreementController::class, 'sheet'])->name('my-agreements.sheet')->whereNumber(['agreement', 'deliverable']);
        Route::post('my-agreements/{agreement}/deliverables/{deliverable}/sheet', [MyAgreementController::class, 'confirmSheet'])->name('my-agreements.sheet.confirm')->whereNumber(['agreement', 'deliverable']);
        Route::post('my-agreements/{agreement}/code', [MyAgreementController::class, 'code'])->middleware('throttle:5,1')->name('my-agreements.code')->whereNumber('agreement');
        Route::post('my-agreements/{agreement}/sign', [MyAgreementController::class, 'sign'])->middleware('throttle:10,1')->name('my-agreements.sign')->whereNumber('agreement');

        Route::get('my-releases', [MyReleaseController::class, 'index'])->name('my-releases.index');
        Route::get('my-releases/{intake}', [MyReleaseController::class, 'show'])->name('my-releases.show')->whereNumber('intake');
        Route::post('my-releases/{intake}/tracklist', [MyReleaseController::class, 'tracklist'])->name('my-releases.tracklist')->whereNumber('intake');
        Route::post('my-releases/{intake}/release-fields', [MyReleaseController::class, 'releaseFields'])->name('my-releases.release-fields')->whereNumber('intake');
        Route::get('my-releases/{intake}/tracks/{track}/sheet', [MyReleaseController::class, 'sheet'])->name('my-releases.sheet')->whereNumber(['intake', 'track']);
        Route::post('my-releases/{intake}/tracks/{track}/sheet', [MyReleaseController::class, 'confirmSheet'])->name('my-releases.sheet.confirm')->whereNumber(['intake', 'track']);
        Route::post('my-releases/{intake}/uploads/sign', [MyReleaseController::class, 'signUpload'])->middleware('throttle:60,1')->name('my-releases.uploads.sign')->whereNumber('intake');
        Route::post('my-releases/{intake}/items/{item}', [MyReleaseController::class, 'deliver'])->middleware('throttle:60,1')->name('my-releases.deliver')->whereNumber(['intake', 'item']);

        Route::get('label-branding/{kind}', [LabelBrandingController::class, 'show'])->whereIn('kind', LabelBrandingController::KINDS)->name('label-branding.show');

        Route::middleware('label.admin')->group(function () {
            Route::post('label-branding/{kind}', [LabelBrandingController::class, 'store'])->whereIn('kind', LabelBrandingController::KINDS)->name('label-branding.store');
            Route::delete('label-branding/{kind}', [LabelBrandingController::class, 'destroy'])->whereIn('kind', LabelBrandingController::KINDS)->name('label-branding.destroy');

            Route::post('uploads/sign', [UploadController::class, 'sign'])->name('uploads.sign');

            Route::get('dashboard', DashboardController::class)->name('dashboard');
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
            Route::get('reports/csv', [ReportController::class, 'csv'])->name('reports.csv');
            Route::get('reports/shares', [ReportController::class, 'shares'])->name('reports.shares');

            Route::get('handbook/{slug}/panel', [HandbookController::class, 'panel'])->where('slug', '[\w-]+')->name('handbook.panel');
            Route::get('handbook/{slug?}', [HandbookController::class, 'show'])->where('slug', '[\w-]+')->name('handbook');

            Route::get('calendar', [ReleaseCalendarController::class, 'index'])->name('calendar.index');
            // Under settings, so the API does not offer them: the address of the feed lets anyone in who has it.
            Route::get('settings/calendar-feed', [ReleaseCalendarController::class, 'feedAddress'])->name('calendar.feed.address');
            Route::post('settings/calendar-feed', [ReleaseCalendarController::class, 'makeFeed'])->name('calendar.feed.make');
            Route::delete('settings/calendar-feed', [ReleaseCalendarController::class, 'closeFeed'])->name('calendar.feed.close');

            Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
            Route::patch('catalog/assign', [CatalogController::class, 'assign'])->name('catalog.assign');

            Route::get('options/{records}', OptionsController::class)->whereIn('records', OptionsController::RECORDS)->name('options');

            Route::get('artists/{artist}/image', [ArtistImageController::class, 'show'])->name('artists.image.show');
            Route::post('artists/{artist}/image', [ArtistImageController::class, 'store'])->name('artists.image.store');
            Route::delete('artists/{artist}/image', [ArtistImageController::class, 'destroy'])->name('artists.image.destroy');
            Route::put('artists/{artist}/profile', [ArtistController::class, 'profile'])->name('artists.profile');
            Route::post('artists/{artist}/files', [ArtistFileController::class, 'store'])->name('artist-files.store');
            Route::get('artist-files/{artist_file}', [ArtistFileController::class, 'show'])->name('artist-files.show');
            Route::patch('artist-files/{artist_file}', [ArtistFileController::class, 'update'])->name('artist-files.update');
            Route::delete('artist-files/{artist_file}', [ArtistFileController::class, 'destroy'])->name('artist-files.destroy');
            Route::resource('artists', ArtistController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
            Route::put('releases/{release}/contract', [ReleaseController::class, 'contract'])->name('releases.contract');
            Route::put('releases/{release}/ai', [ReleaseController::class, 'ai'])->name('releases.ai');
            Route::resource('releases', ReleaseController::class);
            Route::post('releases/{release}/intakes', [ReleaseIntakeController::class, 'store'])->name('release-intakes.store');
            Route::post('release-intakes/{intake}/items/{item}/accept', [ReleaseIntakeController::class, 'accept'])->name('release-intakes.accept');
            Route::post('release-intakes/{intake}/items/{item}/return', [ReleaseIntakeController::class, 'return'])->name('release-intakes.return');
            Route::post('release-intakes/{intake}/close', [ReleaseIntakeController::class, 'close'])->name('release-intakes.close');

            Route::post('platform-links', [PlatformLinkController::class, 'store'])->name('platform-links.store');
            Route::post('platform-links/detect', [PlatformLinkController::class, 'detect'])->middleware('throttle:20,1')->name('platform-links.detect');
            Route::put('platform-links/{platform_link}', [PlatformLinkController::class, 'update'])->name('platform-links.update');
            Route::delete('platform-links/{platform_link}', [PlatformLinkController::class, 'destroy'])->name('platform-links.destroy');
            Route::put('tracks/registered', [TrackController::class, 'registered'])->name('tracks.registered');
            Route::get('tracks/{track}/fields', [TrackController::class, 'fields'])->name('tracks.fields');
            Route::resource('tracks', TrackController::class)->only(['index', 'show', 'update', 'destroy']);
            Route::put('items/assign', [ItemController::class, 'assignMany'])->name('items.assign');
            Route::resource('items', ItemController::class)->only(['index', 'update', 'destroy']);
            Route::resource('contracts', ContractController::class);
            Route::resource('payees', PayeeController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
            Route::get('payees/{payee}/payment-details', [PaymentDetailsController::class, 'show'])->name('payees.payment-details.show');
            Route::put('payees/{payee}/payment-details', [PaymentDetailsController::class, 'update'])->name('payees.payment-details.update');
            Route::post('payees/{payee}/payment-details/keep', [PaymentDetailsController::class, 'keep'])->name('payees.payment-details.keep');
            Route::post('payees/{payee}/payment-details/restore', [PaymentDetailsController::class, 'restore'])->name('payees.payment-details.restore');
            Route::resource('ledgers', LedgerController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::get('settings/terms', [TermsController::class, 'show'])->name('terms.show');
            Route::post('settings/terms', [TermsController::class, 'store'])->name('terms.store');

            Route::middleware('terms')->group(function () {
                Route::post('agreements/filed', [AgreementController::class, 'storeFiled'])->name('agreements.filed');
                Route::get('agreements/releases/{release}', [AgreementController::class, 'release'])->name('agreements.release');
                Route::resource('agreements', AgreementController::class);
                Route::put('agreements/{agreement}/match', [AgreementController::class, 'match'])->name('agreements.match');
                Route::post('agreements/{agreement}/signed-copy', [AgreementController::class, 'signedCopy'])->name('agreements.signed-copy.store');
                Route::get('agreements/{agreement}/signed-copy', [AgreementController::class, 'downloadSignedCopy'])->name('agreements.signed-copy');
                Route::post('agreements/{agreement}/deliverables/sheet', [AgreementController::class, 'askForSheet'])->name('agreements.deliverables.sheet');
                Route::post('agreements/{agreement}/deliverables/{deliverable}/accept', [AgreementController::class, 'accept'])->name('agreements.deliverables.accept');
                Route::post('agreements/{agreement}/deliverables/{deliverable}/return', [AgreementController::class, 'return'])->name('agreements.deliverables.return');
                Route::get('agreements/{agreement}/pdf', [AgreementController::class, 'pdf'])->name('agreements.pdf');
                Route::post('agreements/{agreement}/send', [AgreementController::class, 'send'])->name('agreements.send');
                Route::post('agreements/{agreement}/resend', [AgreementController::class, 'resend'])->name('agreements.resend');
                Route::post('agreements/{agreement}/void', [AgreementController::class, 'void'])->name('agreements.void');
                Route::post('agreements/{agreement}/redraft', [AgreementController::class, 'redraft'])->name('agreements.redraft');
                Route::post('agreements/{agreement}/contract', [AgreementController::class, 'contract'])->name('agreements.contract');
                Route::resource('agreement-templates', AgreementTemplateController::class)->only(['index', 'store', 'update', 'destroy']);
            });

            Route::resource('airplays', AirplayController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::post('airplays/{airplay}/links', [AirplayController::class, 'storeLink'])->name('airplays.links.store');
            Route::delete('airplays/{airplay}/links', [AirplayController::class, 'destroyLink'])->name('airplays.links.destroy');
            Route::post('airplays/research', [AirplayResearchController::class, 'store'])->middleware('throttle:10,1')->name('airplays.research.store');
            Route::post('airplay-findings/{finding}/keep', [AirplayResearchController::class, 'keep'])->name('airplay-findings.keep');
            Route::post('airplay-findings/{finding}/dismiss', [AirplayResearchController::class, 'dismiss'])->name('airplay-findings.dismiss');
            Route::put('airplay-sites', [AirplayResearchController::class, 'site'])->name('airplay-sites.update');
            Route::post('airplay-lists/read', [AirplayResearchController::class, 'lists'])->middleware('throttle:3,10')->name('airplay-lists.read');
            Route::post('airplays/{airplay}/research', [AirplayResearchController::class, 'airplay'])->middleware('throttle:30,1')->name('airplays.research.airplay');
            Route::post('airplays/{airplay}/search', [AirplayController::class, 'search'])->middleware('throttle:30,1')->name('airplays.search');

            Route::resource('transactions', TransactionController::class)->except(['show']);

            Route::get('data-imports/template', [DataImportController::class, 'template'])->name('data-imports.template');
            Route::post('data-imports/{data_import}/resolve', [DataImportController::class, 'resolve'])->name('data-imports.resolve');
            Route::resource('data-imports', DataImportController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);

            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
            Route::post('invoices/draft', [InvoiceController::class, 'draft'])->middleware('throttle:10,1')->name('invoices.draft');
            Route::post('invoices/link', [InvoiceController::class, 'link'])->middleware('throttle:30,1')->name('invoices.link');
            Route::post('invoices/refresh', [InvoiceController::class, 'refresh'])->middleware('throttle:10,1')->name('invoices.refresh');
            Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
            Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

            Route::get('play-counts', [PlayCountController::class, 'index'])->name('play-counts.index');
            Route::delete('play-counts/{batch}', [PlayCountController::class, 'destroy'])->name('play-counts.destroy');

            Route::post('periods/due', [PeriodController::class, 'due'])->name('periods.due');
            Route::post('periods/publish', [PeriodController::class, 'publishAll'])->name('periods.publish-all');
            Route::resource('periods', PeriodController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
            Route::get('periods/{period}/payees/{payee}', [PeriodController::class, 'payee'])->name('periods.payee');
            Route::post('periods/{period}/statements', [PeriodController::class, 'statements'])->name('periods.statements');
            Route::post('periods/{period}/publish', [PeriodController::class, 'publish'])->name('periods.publish');
            Route::post('periods/{period}/unpublish', [PeriodController::class, 'unpublish'])->name('periods.unpublish');
            Route::post('periods/{period}/payouts', [PeriodController::class, 'payout'])->name('periods.payout');
            Route::post('periods/{period}/payouts/all', [PeriodController::class, 'payoutAll'])->name('periods.payout-all');

            Route::resource('statements', StatementController::class)->only(['index', 'show', 'destroy']);
            Route::post('statements/{statement}/publish', [StatementController::class, 'publish'])->name('statements.publish');
            Route::get('statements/{statement}/download', [StatementController::class, 'download'])->name('statements.download');

            Route::resource('payouts', PayoutController::class)->only(['index', 'update', 'destroy']);

            Route::get('settings/label', [LabelSettingsController::class, 'edit'])->name('label-settings.edit');
            Route::put('settings/label', [LabelSettingsController::class, 'update'])->name('label-settings.update');
            Route::put('settings/label/legal', [LabelSettingsController::class, 'updateLegal'])->name('label-settings.legal');
            Route::put('settings/label/privacy', [LabelSettingsController::class, 'updatePrivacy'])->name('label-settings.privacy');
            Route::put('settings/label/imprint', [LabelSettingsController::class, 'updateImprint'])->name('label-settings.imprint');
            Route::post('settings/territories', [LabelSettingsController::class, 'storeTerritory'])->name('territories.store');
            Route::put('settings/territories/{territory}', [LabelSettingsController::class, 'updateTerritory'])->name('territories.update');
            Route::delete('settings/territories/{territory}', [LabelSettingsController::class, 'destroyTerritory'])->name('territories.destroy');

            Route::get('settings/connections', [ConnectionsController::class, 'edit'])->name('connections.edit');
            Route::put('settings/connections/services/{service}', [ConnectionsController::class, 'service'])->whereIn('service', Services::keys())->name('connections.service');
            Route::put('settings/connections/search', [ConnectionsController::class, 'search'])->name('connections.search');
            Route::put('settings/connections/search/markets', [ConnectionsController::class, 'markets'])->name('connections.search.markets');
            Route::put('settings/connections/ai', [ConnectionsController::class, 'ai'])->middleware('throttle:10,1')->name('connections.ai');
            Route::put('settings/connections/ai/model', [ConnectionsController::class, 'aiModel'])->middleware('throttle:10,1')->name('connections.ai.model');
            Route::put('settings/connections/lexware', [ConnectionsController::class, 'lexware'])->middleware('throttle:10,1')->name('connections.lexware');
            Route::put('settings/connections/storage', [ConnectionsController::class, 'storage'])->name('connections.storage');
            Route::post('settings/connections/storage/direct-uploads', [ConnectionsController::class, 'directUploads'])->name('connections.storage.direct-uploads');
            Route::delete('settings/connections/search', [ConnectionsController::class, 'destroySearch'])->name('connections.search.destroy');
            Route::delete('settings/connections/ai', [ConnectionsController::class, 'destroyAi'])->name('connections.ai.destroy');
            Route::delete('settings/connections/lexware', [ConnectionsController::class, 'destroyLexware'])->name('connections.lexware.destroy');
            Route::delete('settings/connections/storage', [ConnectionsController::class, 'destroyStorage'])->name('connections.storage.destroy');

            Route::get('settings/updates', [UpdatesController::class, 'edit'])->name('updates.edit');
            Route::put('settings/updates', [UpdatesController::class, 'update'])->name('updates.update');
            Route::post('settings/updates/check', [UpdatesController::class, 'check'])->name('updates.check');
            Route::post('settings/updates/install', [UpdatesController::class, 'install'])->name('updates.install');

            Route::get('settings/backups', [BackupsController::class, 'edit'])->name('backups.edit');
            Route::put('settings/backups', [BackupsController::class, 'update'])->name('backups.update');
            Route::put('settings/backups/bucket', [BackupsController::class, 'bucket'])->middleware('throttle:10,1')->name('backups.bucket');
            Route::delete('settings/backups/bucket', [BackupsController::class, 'destroyBucket'])->name('backups.bucket.destroy');
            Route::post('settings/backups/run', [BackupsController::class, 'run'])->middleware('throttle:10,1')->name('backups.run');
            Route::post('settings/backups/restore', [BackupsController::class, 'restore'])->middleware('throttle:10,1')->name('backups.restore');

            Route::get('settings/team', [TeamController::class, 'index'])->name('team.index');
            Route::post('settings/team', [TeamController::class, 'store'])->middleware('throttle:30,60')->name('team.store');
            Route::put('settings/team/{user}', [TeamController::class, 'update'])->name('team.update');
            Route::delete('settings/team/{user}', [TeamController::class, 'destroy'])->name('team.destroy');

            // A token outlasts the session it was made in, so making one asks for the password again.
            Route::get('settings/api-tokens', [ApiTokensController::class, 'index'])->middleware(RequirePassword::class)->name('api-tokens.index');
            Route::post('settings/api-tokens', [ApiTokensController::class, 'store'])->middleware([RequirePassword::class, 'throttle:20,1'])->name('api-tokens.store');
            Route::delete('settings/api-tokens/apps/{client}', [ApiTokensController::class, 'disconnect'])->name('api-tokens.disconnect');
            Route::delete('settings/api-tokens/{token}', [ApiTokensController::class, 'destroy'])->name('api-tokens.destroy');
        });
    });
});

require __DIR__.'/portal.php';
require __DIR__.'/profitability.php';
require __DIR__.'/royalty-tools.php';
require __DIR__.'/bandcamp.php';
require __DIR__.'/release-assets.php';
require __DIR__.'/settings.php';
