<?php

use App\Http\Controllers\Admin\AttributeController as AdminAttributeController;
use App\Http\Controllers\Admin\BaleConnectionController;
use App\Http\Controllers\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ListingController as AdminListingController;
use App\Http\Controllers\Admin\ListingImportParserController as AdminListingImportParserController;
use App\Http\Controllers\Admin\ListingImportTermController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PhoneModelController as AdminPhoneModelController;
use App\Http\Controllers\Admin\PhoneSeriesController as AdminPhoneSeriesController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StorefrontController as AdminStorefrontController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\BaleWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\User\ChatController;
use App\Http\Controllers\User\DashboardController as UserDashboardController;
use App\Http\Controllers\User\FavoriteController;
use App\Http\Controllers\User\HomeController;
use App\Http\Controllers\User\ListingController;
use App\Http\Controllers\User\ListingImportController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\ReportController as UserReportController;
use App\Http\Controllers\User\SavedListingSearchController;
use App\Http\Controllers\User\StorefrontController;
use App\Http\Controllers\User\SupportController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/bale/{secret}', BaleWebhookController::class)
    ->where('secret', '[a-f0-9]{64}')
    ->withoutMiddleware('web')
    ->name('bale.webhook');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/', [HomeController::class, 'index'])->name('home');
require __DIR__.'/support.php';

Route::get('/listings', [ListingController::class, 'index'])->name('listings.index');
Route::get('/listings/autocomplete', [ListingController::class, 'autocomplete'])->middleware('throttle:60,1')->name('listings.autocomplete');
Route::get('/listings/search/suggestions', [ListingController::class, 'searchSuggestions'])->middleware('throttle:60,1')->name('listings.search.suggestions');
Route::get('/listings/models', [ListingController::class, 'models'])->middleware('throttle:60,1')->name('listings.models');
Route::get('/listings/wizard/brands/{brand}', [ListingController::class, 'wizardConfig'])->middleware('throttle:60,1')->name('listings.wizard.config');
Route::get('/listings/models/{phoneModel}/attributes', [ListingController::class, 'modelAttributes'])->middleware('throttle:60,1')->name('listings.models.attributes');
Route::get('/locations/provinces/{province}/cities', [ListingController::class, 'cities'])->middleware('throttle:60,1')->name('locations.provinces.cities');
Route::get('/locations/reverse', [ListingController::class, 'reverseLocation'])->middleware('throttle:10,1')->name('locations.reverse');
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/listings/searches', [SavedListingSearchController::class, 'index'])->name('listings.searches.index');
    Route::post('/listings/searches', [SavedListingSearchController::class, 'store'])->name('listings.searches.store');
    Route::delete('/listings/searches/{search}', [SavedListingSearchController::class, 'destroy'])->name('listings.searches.destroy');
});
Route::get('/listings/create', [ListingController::class, 'create'])->middleware(['auth', 'active'])->name('listings.create');
Route::post('/listings', [ListingController::class, 'store'])->middleware(['auth', 'active'])->name('listings.store');
Route::get('/listings/media', [ListingController::class, 'media'])->middleware(['auth', 'active'])->name('listings.media.index');
Route::get('/stores', [StorefrontController::class, 'index'])->name('storefront.index');
Route::get('/store/{sellerStore:slug}/search/suggestions', [StorefrontController::class, 'searchSuggestions'])->middleware('throttle:60,1')->name('storefront.search.suggestions');
Route::get('/store/{sellerStore:slug}/models', [StorefrontController::class, 'models'])->middleware('throttle:60,1')->name('storefront.models');
Route::get('/store/{sellerStore:slug}/models/{phoneModel}/attributes', [StorefrontController::class, 'modelAttributes'])->middleware('throttle:60,1')->name('storefront.models.attributes');
Route::get('/store/{sellerStore:slug}', [StorefrontController::class, 'show'])->name('storefront.show');
Route::get('/listings/{listing}', [ListingController::class, 'show'])->name('listings.show');

Route::get('/dashboard', [UserDashboardController::class, 'index'])->middleware(['auth', 'active', 'verified'])->name('dashboard');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard/listings/import', [ListingImportController::class, 'create'])->name('listings.import.create');
    Route::post('/dashboard/listings/import/preview', [ListingImportController::class, 'preview'])->name('listings.import.preview');
    Route::post('/dashboard/listings/import/store', [ListingImportController::class, 'store'])->name('listings.import.store');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::delete('/favorites', [FavoriteController::class, 'destroyAll'])->name('favorites.destroy-all');
    Route::post('/listings/{listing}/favorite', [FavoriteController::class, 'toggle'])->middleware('throttle:30,1')->name('listings.favorite.toggle');
    Route::post('/listings/{listing}/report', [UserReportController::class, 'store'])->name('listings.report');
    Route::post('/listings/{listing}/contact-otp', [ListingController::class, 'requestContactOtp'])->middleware('throttle:5,1')->name('listings.contact-otp');
    Route::post('/listings/{listing}/contact-otp/verify', [ListingController::class, 'verifyContactOtp'])->middleware('throttle:5,1')->name('listings.contact-otp.verify');
    Route::get('/chats', [ChatController::class, 'index'])->name('chats.index');
    Route::post('/chats/listings/{listing}', [ChatController::class, 'fromListing'])->name('chats.from-listing');
    Route::get('/chats/{conversation}', [ChatController::class, 'show'])->name('chats.show');
    Route::get('/chats/{conversation}/messages', [ChatController::class, 'messages'])->name('chats.messages.index');
    Route::post('/chats/{conversation}/messages', [ChatController::class, 'send'])->name('chats.messages.store');
    Route::get('/listings/{listing}/edit', [ListingController::class, 'edit'])->name('listings.edit');
    Route::put('/listings/{listing}', [ListingController::class, 'update'])->name('listings.update');
    Route::patch('/listings/{listing}/quick-update', [ListingController::class, 'quickUpdate'])->name('listings.quick-update');
    Route::patch('/listings/{listing}/toggle-disabled', [ListingController::class, 'toggleDisabled'])->name('listings.toggle-disabled');
    Route::post('/dashboard/listings/bulk', [ListingController::class, 'bulkAction'])->name('dashboard.listings.bulk');
    Route::delete('/listings/{listing}', [ListingController::class, 'destroy'])->name('listings.destroy');
    Route::patch('/listings/{listing}/sold', [ListingController::class, 'markSold'])->name('listings.sold');
    Route::patch('/listings/{listing}/restore-sold', [ListingController::class, 'restoreSold'])->name('listings.restore-sold');
    Route::patch('/listings/{listing}/renew', [ListingController::class, 'renew'])->name('listings.renew');
    Route::delete('/listings/{listing}/images/{image}', [ListingController::class, 'destroyImage'])->name('listings.images.destroy');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/my-store', [StorefrontController::class, 'edit'])->name('storefront.edit');
    Route::put('/my-store', [StorefrontController::class, 'update'])->name('storefront.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');
    Route::get('/reports', [UserReportController::class, 'index'])->name('reports.index');
    Route::delete('/reports/{report}', [UserReportController::class, 'destroy'])->name('reports.destroy');
});

Route::middleware(['auth', 'active', 'admin', 'admin-route-area'])->prefix('admin')->group(function () {
    Route::get('/', DashboardController::class)->name('admin.dashboard');
    Route::middleware('admin-area:locations')->group(function () {
        Route::get('/locations', [\App\Http\Controllers\Admin\LocationController::class, 'index'])->name('admin.locations.index');
        Route::post('/locations/provinces', [\App\Http\Controllers\Admin\LocationController::class, 'storeProvince'])->name('admin.locations.provinces.store');
        Route::patch('/locations/provinces/{province}', [\App\Http\Controllers\Admin\LocationController::class, 'updateProvince'])->name('admin.locations.provinces.update');
    });
    Route::post('/locations/provinces/{province}/deletion-requests', [\App\Http\Controllers\Admin\ProvinceDeletionRequestController::class, 'store'])->middleware('admin-area:locations')->name('admin.locations.deletion-requests.store');
    Route::get('/locations/deletion-requests', [\App\Http\Controllers\Admin\ProvinceDeletionRequestController::class, 'index'])->middleware('admin-area:locations')->name('admin.locations.deletion-requests.index');
    Route::patch('/locations/deletion-requests/{deletionRequest}', [\App\Http\Controllers\Admin\ProvinceDeletionRequestController::class, 'review'])->middleware('admin-area:locations')->name('admin.locations.deletion-requests.review');
    Route::post('/locations/provinces/{province}/cities', [\App\Http\Controllers\Admin\LocationController::class, 'storeCity'])->middleware('admin-area:locations')->name('admin.locations.cities.store');
    Route::patch('/locations/cities/{city}', [\App\Http\Controllers\Admin\LocationController::class, 'updateCity'])->middleware('admin-area:locations')->name('admin.locations.cities.update');
    Route::get('/users/roles', [\App\Http\Controllers\Admin\AdminRoleController::class, 'index'])->name('admin.roles.index');
    Route::put('/users/roles/{department}', [\App\Http\Controllers\Admin\AdminRoleController::class, 'update'])->name('admin.roles.update');
    Route::get('/priority-modules', [\App\Http\Controllers\Admin\PriorityModuleController::class, 'edit'])->name('admin.priority-modules.edit');
    Route::put('/priority-modules', [\App\Http\Controllers\Admin\PriorityModuleController::class, 'update'])->name('admin.priority-modules.update');
    Route::view('/finance', 'admin.finance.index')->name('admin.finance.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':finance');
    Route::get('/finance/orders', [\App\Http\Controllers\Admin\ListingPackageOrderController::class, 'index'])->name('admin.finance.orders.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':finance');
    Route::post('/finance/orders', [\App\Http\Controllers\Admin\ListingPackageOrderController::class, 'store'])->name('admin.finance.orders.store')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':finance');
    Route::get('/finance/wallets', [\App\Http\Controllers\Admin\WalletController::class, 'index'])->name('admin.finance.wallets.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':finance');
    Route::get('/finance/wallets/{wallet}/transactions', [\App\Http\Controllers\Admin\WalletController::class, 'transactions'])->name('admin.finance.wallets.transactions')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':finance');
    Route::view('/marketing', 'admin.marketing.index')->name('admin.marketing.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':marketing');
    Route::get('/marketing/campaigns', [\App\Http\Controllers\Admin\DiscountCampaignController::class, 'index'])->name('admin.marketing.campaigns.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':marketing');
    Route::post('/marketing/campaigns', [\App\Http\Controllers\Admin\DiscountCampaignController::class, 'store'])->name('admin.marketing.campaigns.store')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':marketing');
    Route::patch('/marketing/campaigns/{campaign}/toggle', [\App\Http\Controllers\Admin\DiscountCampaignController::class, 'toggle'])->name('admin.marketing.campaigns.toggle')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':marketing');
    Route::view('/reputation', 'admin.reputation.index')->name('admin.reputation.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':reputation');
    Route::view('/access-records', 'admin.access-records.index')->name('admin.access-records.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':access-records');
    Route::view('/notification-center', 'admin.notification-center.index')->name('admin.notification-center.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':notification-center');
    Route::get('/bale', [BaleConnectionController::class, 'show'])->name('admin.bale.show');
    Route::post('/bale', [BaleConnectionController::class, 'store'])->middleware('throttle:10,1')->name('admin.bale.store');
    Route::delete('/bale', [BaleConnectionController::class, 'destroy'])->name('admin.bale.destroy');
    Route::get('/bale/mini', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'dashboard'])->name('admin.bale.mini');
    Route::get('/bale/mini/queue', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'index'])->name('admin.bale.mini.queue');
    Route::get('/bale/mini/panel/{section}', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'panel'])
        ->whereIn('section', ['listings', 'reports', 'stores'])->name('admin.bale.mini.panel');
    Route::get('/bale/mini/reports', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'reports'])->name('admin.bale.mini.reports');
    Route::patch('/bale/mini/reports/{report}', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'updateReport'])
        ->whereNumber('report')->name('admin.bale.mini.reports.update');
    Route::get('/bale/mini/stores', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'stores'])->name('admin.bale.mini.stores');
    Route::patch('/bale/mini/listings/{listing}/{action}', [\App\Http\Controllers\Admin\BaleMiniAppController::class, 'review'])
        ->whereNumber('listing')->whereIn('action', ['approve', 'reject'])->name('admin.bale.mini.review');
    Route::get('/listings', [AdminListingController::class, 'index'])->name('admin.listings.index');
    Route::get('/listing-packages', [\App\Http\Controllers\Admin\ListingPackageController::class, 'index'])->name('admin.listing-packages.index')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':listing-packages');
    Route::post('/listing-packages', [\App\Http\Controllers\Admin\ListingPackageController::class, 'store'])->name('admin.listing-packages.store')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':listing-packages');
    Route::post('/listing-packages/assignments', [\App\Http\Controllers\Admin\ListingPackageController::class, 'assign'])->name('admin.listing-packages.assign')->middleware(\App\Http\Middleware\EnsureAdminPriorityModule::class.':listing-packages');
    Route::get('/listings/create', [AdminListingController::class, 'create'])->name('admin.listings.create');
    Route::post('/listings', [AdminListingController::class, 'store'])->name('admin.listings.store');
    Route::get('/listings/media', [AdminListingController::class, 'media'])->name('admin.listings.media.index');
    Route::get('/media', [MediaController::class, 'index'])->name('admin.media.index');
    Route::get('/listing-imports', [AdminListingImportParserController::class, 'index'])->name('admin.listing-imports.index');
    Route::post('/listing-imports/terms/bulk', [ListingImportTermController::class, 'storeBulk'])
        ->name('admin.listing-imports.terms.bulk.store');
    Route::resource('listing-imports/terms', ListingImportTermController::class)
        ->only(['index', 'store', 'edit', 'update', 'destroy'])
        ->names('admin.listing-imports.terms');
    Route::post('/media', [MediaController::class, 'store'])->name('admin.media.store');
    Route::delete('/media/{media}', [MediaController::class, 'destroy'])->name('admin.media.destroy');
    Route::get('/listings/{listing}/edit', [AdminListingController::class, 'edit'])->name('admin.listings.edit');
    Route::put('/listings/{listing}', [AdminListingController::class, 'update'])->name('admin.listings.update');
    Route::delete('/listings/{listing}/images/{image}', [AdminListingController::class, 'deleteImage'])->name('admin.listings.images.destroy');
    Route::get('/users/search', [AdminListingController::class, 'userSearch'])->middleware('throttle:60,1')->name('admin.users.search');
    Route::patch('/listings/{listing}/approve', [AdminListingController::class, 'approve'])->name('admin.listings.approve');
    Route::patch('/listings/{listing}/reject', [AdminListingController::class, 'reject'])->name('admin.listings.reject');
    Route::controller(\App\Http\Controllers\Admin\ListingRejectionReasonController::class)
        ->prefix('listings/rejection-reasons')->name('admin.listings.rejection-reasons.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::patch('/{reason}', 'update')->name('update');
            Route::delete('/{reason}', 'destroy')->name('destroy');
        });
    Route::get('/users', [AdminUserController::class, 'index'])->name('admin.users.index');
    Route::get('/storefronts', [AdminStorefrontController::class, 'index'])->name('admin.storefronts.index');
    Route::get('/storefronts/create', [AdminStorefrontController::class, 'create'])->name('admin.storefronts.create');
    Route::get('/storefronts/{sellerStore}', [AdminStorefrontController::class, 'show'])->name('admin.storefronts.show');
    Route::delete('/storefronts/{sellerStore}', [AdminStorefrontController::class, 'destroy'])->name('admin.storefronts.destroy');
    Route::patch('/storefronts/{sellerStore}/toggle', [AdminStorefrontController::class, 'toggle'])->name('admin.storefronts.toggle');
    Route::patch('/storefronts/{sellerStore}/approve', [AdminStorefrontController::class, 'approve'])->name('admin.storefronts.approve');
    Route::patch('/storefronts/{sellerStore}/reject', [AdminStorefrontController::class, 'reject'])->name('admin.storefronts.reject');
    Route::get('/users/{user}/storefront', [AdminStorefrontController::class, 'edit'])->name('admin.storefronts.edit');
    Route::put('/users/{user}/storefront', [AdminStorefrontController::class, 'update'])->name('admin.storefronts.update');
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('admin.users.create');
    Route::post('/users', [AdminUserController::class, 'store'])->name('admin.users.store');
    Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('admin.users.edit');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
    Route::patch('/users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->name('admin.users.toggle-active');
    Route::patch('/users/{user}/toggle-role', [AdminUserController::class, 'toggleRole'])->name('admin.users.toggle-role');
    Route::patch('/users/{user}/role', [AdminUserController::class, 'toggleRole'])->name('admin.users.role.update');
    Route::patch('/users/{user}/priority-management', [AdminUserController::class, 'updatePriorityManagementPermission'])->name('admin.users.priority-management.update');
    Route::patch('/users/{user}/toggle-listing-permission', [AdminUserController::class, 'toggleListingPermission'])->name('admin.users.toggle-listing-permission');
    Route::patch('/users/{user}/toggle-attribute-delete-permission', [AdminUserController::class, 'toggleAttributeDeletePermission'])->name('admin.users.toggle-attribute-delete-permission');
    Route::get('/reports', [AdminReportController::class, 'index'])->name('admin.reports.index');
    Route::patch('/reports/{report}/status', [AdminReportController::class, 'updateStatus'])->name('admin.reports.status');
    Route::get('/brands', [AdminBrandController::class, 'index'])->name('admin.brands.index');
    Route::post('/brands', [AdminBrandController::class, 'store'])->name('admin.brands.store');
    Route::patch('/brands/{brand}', [AdminBrandController::class, 'update'])->name('admin.brands.update');
    Route::delete('/brands/{brand}', [AdminBrandController::class, 'destroy'])->name('admin.brands.destroy');
    Route::patch('/brands/{brand}/toggle', [AdminBrandController::class, 'toggle'])->name('admin.brands.toggle');
    Route::patch('/brands/{brand}/posting-toggle', [AdminBrandController::class, 'togglePosting'])->name('admin.brands.posting-toggle');
    Route::get('/brands/{brand}/wizard-steps', [AdminBrandController::class, 'wizardSteps'])->name('admin.brands.wizard-steps.index');
    Route::post('/brands/{brand}/wizard-steps/materialize', [AdminBrandController::class, 'materializeWizardSteps'])->name('admin.brands.wizard-steps.materialize');
    Route::post('/brands/{brand}/wizard-steps', [AdminBrandController::class, 'storeWizardStep'])->name('admin.brands.wizard-steps.store');
    Route::patch('/brands/{brand}/wizard-steps/reorder', [AdminBrandController::class, 'reorderWizardSteps'])->name('admin.brands.wizard-steps.reorder');
    Route::patch('/brands/{brand}/wizard-steps/{wizardStep}', [AdminBrandController::class, 'updateWizardStep'])->name('admin.brands.wizard-steps.update');
    Route::delete('/brands/{brand}/wizard-steps/{wizardStep}', [AdminBrandController::class, 'destroyWizardStep'])->name('admin.brands.wizard-steps.destroy');
    Route::get('/phone-series', [AdminPhoneSeriesController::class, 'index'])->name('admin.phone-series.index');
    Route::post('/phone-series', [AdminPhoneSeriesController::class, 'store'])->name('admin.phone-series.store');
    Route::patch('/phone-series/{phoneSeries}', [AdminPhoneSeriesController::class, 'update'])->name('admin.phone-series.update');
    Route::patch('/phone-series/{phoneSeries}/toggle', [AdminPhoneSeriesController::class, 'toggle'])->name('admin.phone-series.toggle');
    Route::get('/phone-models', [AdminPhoneModelController::class, 'index'])->name('admin.phone-models.index');
    Route::put('/phone-models/{phoneModel}/images', [\App\Http\Controllers\Admin\PhoneModelImageController::class, 'update'])->name('admin.phone-models.images.update');
    Route::delete('/phone-models/{phoneModel}/images', [\App\Http\Controllers\Admin\PhoneModelImageController::class, 'destroy'])->name('admin.phone-models.images.destroy');
    Route::post('/phone-models', [AdminPhoneModelController::class, 'store'])->name('admin.phone-models.store');
    Route::patch('/phone-models/{phoneModel}', [AdminPhoneModelController::class, 'update'])->name('admin.phone-models.update');
    Route::patch('/phone-models/{phoneModel}/toggle', [AdminPhoneModelController::class, 'toggle'])->name('admin.phone-models.toggle');
    Route::get('/attributes', [AdminAttributeController::class, 'index'])->name('admin.attributes.index');
    Route::get('/attributes/models', [AdminAttributeController::class, 'models'])->name('admin.attributes.models');
    Route::post('/attributes', [AdminAttributeController::class, 'store'])->name('admin.attributes.store');
    Route::get('/attributes/{attribute}/option-restrictions', [AdminAttributeController::class, 'optionRestrictions'])->name('admin.attributes.option-restrictions.index');
    Route::post('/attributes/{attribute}/option-restrictions', [AdminAttributeController::class, 'storeOptionRestriction'])->name('admin.attributes.option-restrictions.store');
    Route::delete('/attributes/{attribute}/option-restrictions/{optionRestriction}', [AdminAttributeController::class, 'destroyOptionRestriction'])->name('admin.attributes.option-restrictions.destroy');
    Route::patch('/attributes/{attribute}', [AdminAttributeController::class, 'update'])->name('admin.attributes.update');
    Route::patch('/attributes/{attribute}/toggle', [AdminAttributeController::class, 'toggle'])->name('admin.attributes.toggle');
    Route::delete('/attributes/{attribute}', [AdminAttributeController::class, 'destroy'])->name('admin.attributes.destroy');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('admin.settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->name('admin.settings.update');
    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('admin.notifications.index');
    Route::patch('/notifications/{notification}/read', [AdminNotificationController::class, 'markAsRead'])->name('admin.notifications.read');
    Route::patch('/notifications/read-all', [AdminNotificationController::class, 'markAllAsRead'])->name('admin.notifications.read-all');
    Route::delete('/notifications', [AdminNotificationController::class, 'destroyAll'])->name('admin.notifications.destroy-all');
});

require __DIR__.'/auth.php';

require __DIR__.'/admin-preview.php';
