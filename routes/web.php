<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\AdminAlertController;
use App\Http\Controllers\Admin\Crm\CrmContactController;
use App\Http\Controllers\Admin\Crm\CrmDashboardController;
use App\Http\Controllers\Admin\Crm\CrmLeadController;
use App\Http\Controllers\Admin\Crm\CrmSegmentController;
use App\Http\Controllers\Admin\Crm\CrmTaskController;
use App\Http\Controllers\Admin\FacebookConversionLogController as AdminFacebookConversionLogController;
use App\Http\Controllers\Admin\AttributeController as AdminAttributeController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\BannerController as AdminBannerController;
use App\Http\Controllers\Admin\BarcodeController as AdminBarcodeController;
use App\Http\Controllers\Admin\BatchController as AdminBatchController;
use App\Http\Controllers\Admin\BlogCategoryController as AdminBlogCategoryController;
use App\Http\Controllers\Admin\BlogPostController as AdminBlogPostController;
use App\Http\Controllers\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Admin\BulkProductController as AdminBulkProductController;
use App\Http\Controllers\Admin\BundleController as AdminBundleController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CrossSellController as AdminCrossSellController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailCampaignController as AdminEmailCampaignController;
use App\Http\Controllers\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Admin\FlashSaleController as AdminFlashSaleController;
use App\Http\Controllers\Admin\FraudCheckController as AdminFraudCheckController;
use App\Http\Controllers\Admin\HomeSectionController as AdminHomeSectionController;
use App\Http\Controllers\Admin\LandingPageController as AdminLandingPageController;
use App\Http\Controllers\Admin\LanguageController as AdminLanguageController;
use App\Http\Controllers\Admin\LowStockController as AdminLowStockController;
use App\Http\Controllers\Admin\NewsletterController as AdminNewsletterController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\NotificationSeederController as AdminNotificationSeederController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentMethodController as AdminPaymentMethodController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\PromoCodeController as AdminPromoCodeController;
use App\Http\Controllers\Admin\PurchaseController as AdminPurchaseController;
use App\Http\Controllers\Admin\ReferralProgramController as AdminReferralProgramController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ReturnController as AdminReturnController;
use App\Http\Controllers\Admin\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\TranslationController as AdminTranslationController;
use App\Http\Controllers\Admin\TwoFactorController as AdminTwoFactorController;
use App\Http\Controllers\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Admin\SaleProductController as AdminSaleProductController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SkuManagementController as AdminSkuManagementController;
use App\Http\Controllers\Admin\StockAdjustmentController as AdminStockAdjustmentController;
use App\Http\Controllers\Admin\StockManagementController as AdminStockManagementController;
use App\Http\Controllers\Admin\StockReasonController as AdminStockReasonController;
use App\Http\Controllers\Admin\StockTransferController as AdminStockTransferController;
use App\Http\Controllers\Admin\SubcategoryController as AdminSubcategoryController;
use App\Http\Controllers\Admin\SupplierController as AdminSupplierController;
use App\Http\Controllers\Admin\TagController as AdminTagController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VendorController as AdminVendorController;
use App\Http\Controllers\Admin\VendorPaymentController as AdminVendorPaymentController;
use App\Http\Controllers\Admin\WarehouseController as AdminWarehouseController;
use App\Http\Controllers\Admin\WarehouseStockController as AdminWarehouseStockController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerNotificationController;
use App\Http\Controllers\CustomerReferralController;
use App\Http\Controllers\CustomerReviewController;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\NewsletterSubscriptionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RichEditorController;
use App\Http\Controllers\AccountReturnController;
use App\Http\Controllers\ReturnRequestController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\Seller\TwoFactorController as SellerTwoFactorController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TwoFactorController as AccountTwoFactorController;
use App\Http\Controllers\Seller\CategoryController as SellerCategoryController;
use App\Http\Controllers\Seller\DashboardController as SellerDashboardController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ProductController as SellerProductController;
use App\Http\Controllers\Seller\ProfileController as SellerProfileController;
use App\Http\Controllers\Seller\ReportController as SellerReportController;
use App\Http\Controllers\VendorRegistrationController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// Search suggest (public)
// Fires on every autosuggest keystroke (see SearchController::suggest()'s own docblock) —
// throttled like its sibling /search/trending below, instead of being the one AJAX endpoint
// in this file with no rate limit at all against being hammered directly.
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:30,1')->name('search.suggest');
Route::get('/search/trending', [SearchController::class, 'trending'])->middleware('throttle:60,1')->name('search.trending');
// Sample order emails to any inbox, for Postman/curl — needs EMAIL_TEST_TOKEN (off when unset)
Route::post('/email-test', [\App\Http\Controllers\EmailPreviewController::class, 'send'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:5,1,post-email-test')
    ->name('email-test');
// Live-visitor heartbeat from storefront pages (Admin → Live Visitors)
Route::post('/live/ping', [\App\Http\Controllers\LiveVisitorController::class, 'ping'])->middleware('throttle:live-ping')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('live.ping');

// SEO: sitemap + robots.txt (public/robots.txt removed so this route is actually reached)
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/indexnow.txt', [SitemapController::class, 'indexNowKey'])->name('indexnow.key');
// Google Merchant Center product feed (scheduled daily fetch) — see GoogleFeedController.
Route::get('/google-feed.xml', [\App\Http\Controllers\GoogleFeedController::class, 'index'])->name('google-feed');
// Only reached when the thumb file doesn't exist yet (otherwise the web server serves it
// statically) — see ImageThumbController. No session: with one, every first view of a size got
// Set-Cookie, so Cloudflare wouldn't cache it and each image started a session of its own.
Route::get('/storage/thumbs/{width}/{path}', [\App\Http\Controllers\ImageThumbController::class, 'show'])
    ->where(['width' => '[0-9]+', 'path' => '.*'])->withoutMiddleware('web')->name('image.thumb');
// Product photos with the store's watermark, and what guards the originals: App\Support\Watermark.
// No session middleware: an image must never start a session or send a cookie.
Route::get('/storage/wm/{version}/{width}/{path}', [\App\Http\Controllers\WatermarkImageController::class, 'show'])
    ->where(['version' => '[0-9]+', 'width' => '[0-9]+', 'path' => '.*'])->withoutMiddleware('web')->name('image.wm');
Route::get('/storage/products/{path}', [\App\Http\Controllers\WatermarkImageController::class, 'original'])
    ->where('path', '.*')->withoutMiddleware('web')->name('image.original');
Route::get('/media/{sig}/{path}', [\App\Http\Controllers\WatermarkImageController::class, 'clean'])
    ->where(['sig' => '[a-f0-9]{24}', 'path' => '.*'])->withoutMiddleware('web')->name('image.clean');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
// AdSense wants this at the domain root listing which ad networks may sell its inventory —
// 404s until a Publisher ID is saved, same as robots.txt needing public/robots.txt removed.
Route::get('/ads.txt', [SitemapController::class, 'adsTxt'])->name('ads-txt');

// Blog (public)
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{blogCategory}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/{blogPost}', [BlogController::class, 'show'])->name('blog.show');
// the same post in its second language (Bangla ⇄ English), its own URL so each can rank
Route::get('/blog/{blogPost}/{lang}', [BlogController::class, 'show'])->where('lang', 'bn|en')->name('blog.show.lang');

// Pages (public)
Route::get('/faq', [PageController::class, 'faq'])->name('faq');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [PageController::class, 'sendContact'])->middleware('throttle:5,1,post-contact')->name('contact.send');
Route::get('/terms', [PageController::class, 'terms'])->name('terms');
Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/about', [PageController::class, 'about'])->name('about');
// the addresses people (and old links) type for the info pages: one permanent hop to the real page
// (live: /about-us was a 404)
Route::permanentRedirect('/about-us', '/about');
Route::permanentRedirect('/terms-conditions', '/terms');
Route::permanentRedirect('/privacy-policy', '/privacy');
Route::permanentRedirect('/return-policy', '/pages/return-policy');
// the old WordPress theme's contact pages (/our-contacts/ is still in Google's index with template text)
Route::permanentRedirect('/our-contacts', '/contact');
Route::permanentRedirect('/contact-us', '/contact');
Route::get('/pages/{page}', [PageController::class, 'show'])->name('pages.show');

// Keyword pages (Admin → Keyword Pages) — see App\Models\SeoCollection
Route::get('/collections', [\App\Http\Controllers\CollectionController::class, 'index'])->name('collections.index');
Route::get('/collections/{collection:slug}', [\App\Http\Controllers\CollectionController::class, 'show'])->name('collections.show');

// Newsletter (public)
Route::post('/newsletter/subscribe', [NewsletterSubscriptionController::class, 'subscribe'])->middleware('throttle:5,1,post-newsletter-subscribe')->name('newsletter.subscribe');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterSubscriptionController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
Route::get('/email/unsubscribe/{token}', [EmailUnsubscribeController::class, 'unsubscribe'])->name('email.unsubscribe');
// Campaign emails: open pixel, click forwarder, unsubscribe (the POST is also mail apps' one-click
// unsubscribe, so it is CSRF-exempt — see bootstrap/app.php)
Route::get('/email/o/{token}.gif', [\App\Http\Controllers\EmailTrackingController::class, 'open'])->name('email.open');
Route::get('/email/c/{token}/{sig}', [\App\Http\Controllers\EmailTrackingController::class, 'click'])->name('email.click');
Route::get('/email/u/{token}', [\App\Http\Controllers\EmailTrackingController::class, 'unsubscribeForm'])->name('email.campaign.unsubscribe');
Route::post('/email/u/{token}', [\App\Http\Controllers\EmailTrackingController::class, 'unsubscribe'])->middleware('throttle:30,1')->name('email.campaign.unsubscribe.confirm');

// PWA manifests — deliberately public/unauthenticated (a browser fetches these itself when
// deciding whether to offer "Add to Home Screen"; if the admin one required login, that
// fetch would get redirected to an HTML login page instead of JSON and silently break).
Route::get('/manifest.webmanifest', [ManifestController::class, 'customer'])->name('manifest');
Route::get('/admin/manifest.webmanifest', [ManifestController::class, 'admin'])->name('admin.manifest');
// /favicon.ico (asked for directly by browsers, bookmarks and some crawlers) → the icon set in Settings.
// public/favicon.ico was an empty file, so they all got a blank icon.
Route::get('/favicon.ico', fn () => ($u = setting_file_url('favicon') ?: setting_file_url('site_logo')) ? redirect($u, 301)->header('Cache-Control', 'public, max-age=86400') : abort(404))->name('favicon');
// Admin alerts service worker (phone push) — public for the same reason as the manifests
// above; served from /admin/ so its scope is the admin panel only, never the storefront.
Route::get('/admin/sw.js', [AdminAlertController::class, 'serviceWorker'])->name('admin.sw');
// The same for customers' order notifications; scope /push/ (no pages live there)
Route::get('/push/sw.js', [\App\Http\Controllers\CustomerPushController::class, 'serviceWorker'])->name('push.sw');
Route::middleware(['auth', 'throttle:20,1,post-push'])->group(function () {
    Route::post('/push/subscribe', [\App\Http\Controllers\CustomerPushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [\App\Http\Controllers\CustomerPushController::class, 'unsubscribe'])->name('push.unsubscribe');
});

// Deliberately outside every auth/admin middleware group — this exists precisely for the
// moment admin login itself is misbehaving right after a deploy (stale OPcache/route/config
// cache), so it can't depend on being able to log in first. A hard-to-guess token from
// config('app.sync_secret') (SYNC_SECRET in .env) is the only thing gating it — no session,
// no rate limiting to bypass, since a plain 404 on a wrong/missing token reveals nothing.
// Never touches sessions/carts/orders, so visiting it can't log anyone else out or lose data.
Route::get('/sync', function (\Illuminate\Http\Request $request) {
    $secret = (string) config('app.sync_secret');
    if ($secret === '' || !hash_equals($secret, (string) $request->query('token', ''))) {
        abort(404);
    }

    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    \Illuminate\Support\Facades\Artisan::call('optimize:clear');

    return response("Site cache cleared successfully.", 200)
        ->header('Content-Type', 'text/plain');
})->name('sync.cache');

// Frontend Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/home-sections/{section}/products', [HomeController::class, 'sectionProducts'])->name('home.section-products');
Route::get('/home/just-for-you', [HomeController::class, 'justForYou'])->name('home.just-for-you');
Route::get('/nav/panel/{slug}', [\App\Http\Controllers\NavPanelController::class, 'show'])->name('nav.panel');
Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('/categories', [ShopController::class, 'categories'])->name('categories.index');
Route::get('/brands', [ShopController::class, 'brands'])->name('brands.index');
Route::get('/flash-sale/{slug?}', [\App\Http\Controllers\FlashSalePageController::class, 'show'])->name('flash-sale.show');
Route::get('/shop/category/{category}', [ShopController::class, 'category'])->name('shop.category');
Route::get('/brand/{brand:slug}', [ShopController::class, 'brand'])->name('shop.brand');
Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
// Post-delivery review link sent by reviews:send-requests (short, so it fits in one SMS)
Route::get('/r/{token}', [\App\Http\Controllers\ReviewRequestController::class, 'show'])->where('token', '[A-Za-z0-9]{12}')->name('reviews.request');
Route::post('/r/{token}', [\App\Http\Controllers\ReviewRequestController::class, 'store'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:20,1,post-r-token')->name('reviews.request.store');
Route::post('/products/{product}/review', [ProductController::class, 'storeReview'])->middleware(['auth', 'throttle:5,1,post-products-product-review'])->name('products.review');

// Cart Routes
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
// Browsers resurface a previously-POSTed URL via address-bar autocomplete, and some
// bots/crawlers GET-probe every discovered URL regardless of method — both land here
// as a plain navigation, which without this route 405'd with the host's raw error
// page instead of the app's own branding. A friendly redirect costs nothing and a
// visitor just lands on their cart instead of a broken-looking error screen.
Route::get('/cart/add', fn () => redirect()->route('cart.index'));
// Throttled like cart.add-many just below — unlike that route, these had no limit at
// all: cart.add also fires a paid Facebook Conversions API call on every hit, and
// cart.coupon runs an unthrottled DB lookup against any attacker-supplied code (coupon/
// promo-code guessing).
Route::post('/cart/add', [CartController::class, 'add'])->middleware('throttle:30,1,post-cart-add')->name('cart.add');
Route::post('/cart/add-many', [CartController::class, 'addMany'])->middleware('throttle:20,1,post-cart-add-many')->name('cart.add-many');
Route::post('/products/{product}/notify', [\App\Http\Controllers\StockAlertController::class, 'store'])->middleware('throttle:6,1,post-products-product-notify')->name('stock-alerts.store');
Route::patch('/cart/{cart}', [CartController::class, 'update'])->middleware('throttle:30,1,patch-cart')->name('cart.update');
Route::delete('/cart/{cart}', [CartController::class, 'remove'])->middleware('throttle:30,1,delete-cart')->name('cart.remove');
Route::delete('/cart/product/{product}', [CartController::class, 'removeByProduct'])->middleware('throttle:30,1,delete-cart-product')->name('cart.remove-by-product');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:10,1,post-cart-coupon')->name('cart.coupon');
Route::delete('/cart/coupon/remove', [CartController::class, 'removeCoupon'])->middleware('throttle:10,1,delete-cart-coupon')->name('cart.coupon.remove');
Route::post('/cart/points', [CartController::class, 'applyPoints'])->name('cart.points')->middleware('auth');
Route::delete('/cart/points/remove', [CartController::class, 'removePoints'])->name('cart.points.remove')->middleware('auth');

// Wishlist — guest-favoritable via session_id (same pattern as cart above),
// not gated behind auth::middleware; only checkout still requires an account.
Route::post('/wishlist/toggle/{product}', [WishlistController::class, 'toggle'])->middleware('throttle:30,1,post-wishlist-toggle')->name('wishlist.toggle');
Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');

// Checkout Routes
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:place-order')->name('checkout.store');
// A page Turbo prefetched on hover reports here once it's actually shown (App\Support\PageView).
// No CSRF token: the body is an encrypted, expiring, single-use token, and landing pages have no meta tag.
Route::post('/pv', fn (\Illuminate\Http\Request $request) => response()->noContent(
    \App\Support\PageView::consume((string) $request->input('t')) ? 204 : 202
))->middleware('throttle:60,1,post-pv')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('page-view');
// In-article reading tracker (time on page, scroll depth, product clicks) — App\Http\Controllers\BlogTrackController.
// Posted with sendBeacon, which can't carry a CSRF header; it only ever writes analytics rows. A high per-IP limit:
// mobile operators put many phones behind one address (CGNAT), and each reader pings ~4x a minute.
Route::post('/blog-track', \App\Http\Controllers\BlogTrackController::class)->middleware('throttle:600,1,post-blog-track')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('blog.track');
// Real visitors' tap/typing responsiveness (INP) — same sendBeacon pattern, see partials/tracking/vitals.
Route::post('/vitals', \App\Http\Controllers\WebVitalsController::class)->middleware('throttle:30,1,post-vitals')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('vitals.store');
// Landing-page behavior tracker (scroll depth, active time, CTA clicks, order-form engagement)
// — same beacon pattern as blog-track above: sendBeacon can't carry a CSRF header, and it only
// ever writes analytics rows. See App\Http\Controllers\LandingPageTrackController.
Route::post('/lp-track', \App\Http\Controllers\LandingPageTrackController::class)->middleware('throttle:600,1,post-lp-track')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('landing-pages.track');
Route::post('/lp-track/reached-form', [\App\Http\Controllers\LandingPageTrackController::class, 'reachedForm'])->middleware('throttle:60,1,post-lp-track-form')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('landing-pages.track.reached-form');
Route::post('/promo-popups/{promoPopup}/track', \App\Http\Controllers\PromoPopupTrackController::class)->middleware('throttle:60,1,post-promo-track')->name('promo-popups.track');
Route::post('/checkout/lead', [CheckoutController::class, 'lead'])->middleware('throttle:30,1,post-checkout-lead')->name('checkout.lead');
Route::post('/checkout/phone/send', [\App\Http\Controllers\CheckoutPhoneController::class, 'send'])->middleware('throttle:12,10,post-checkout-phone-send')->name('checkout.phone.send');
Route::post('/checkout/phone/verify', [\App\Http\Controllers\CheckoutPhoneController::class, 'verify'])->middleware('throttle:20,10,post-checkout-phone-verify')->name('checkout.phone.verify');
Route::get('/checkout/success/{order}', [CheckoutController::class, 'success'])->name('checkout.success');
Route::post('/buy-now', [CheckoutController::class, 'buyNow'])->name('checkout.buy-now');
Route::post('/preorder', [CheckoutController::class, 'preorder'])->middleware('throttle:20,1,post-preorder')->name('checkout.preorder');
Route::post('/preorder/place', [CheckoutController::class, 'placePreorder'])->middleware('throttle:10,1,post-preorder-place')->name('checkout.preorder.place');

// Guest Order Tracking
Route::get('/track-order', [CheckoutController::class, 'guestTrackForm'])->name('guest.order.track.form');
Route::post('/track-order', [CheckoutController::class, 'guestTrackLookup'])->middleware('throttle:10,1,post-track-order')->name('guest.order.track.lookup');
Route::get('/track-order/{order_number}/{token}', [CheckoutController::class, 'guestTrack'])->name('guest.order.track');

Route::middleware('auth')->group(function () {

    // First password for an account just created at checkout (phone only) — see SetPasswordController
    Route::post('/account/set-password', [\App\Http\Controllers\SetPasswordController::class, 'store'])->middleware('throttle:10,1,post-account-set-password')->name('account.set-password');

    // Orders
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/reorder', [OrderController::class, 'reorder'])->middleware('throttle:10,1,post-orders-order-reorder')->name('orders.reorder');
    Route::get('/orders/{order}/download/{item}', [OrderController::class, 'download'])->name('orders.download');

    // Return requests
    Route::get('/orders/{order}/return', [ReturnRequestController::class, 'create'])->name('orders.return.create');
    Route::post('/orders/{order}/return', [ReturnRequestController::class, 'store'])->name('orders.return.store');
    Route::get('/account/returns', [AccountReturnController::class, 'index'])->name('account.returns.index');
    Route::get('/account/returns/{return}', [AccountReturnController::class, 'show'])->name('account.returns.show');

    // Rich-text editor image uploads (admin product/blog/page descriptions, seller product descriptions)
    Route::post('/rich-editor/upload-image', [RichEditorController::class, 'uploadImage'])->name('rich-editor.upload-image');

    // Profile (legacy — keep for compatibility)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ── Customer Account Panel ─────────────────────────────────────────────────
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
        Route::get('/profile', [AccountController::class, 'profileEdit'])->name('profile');
        Route::patch('/profile', [AccountController::class, 'profileUpdate'])->name('profile.update');
        Route::post('/photo', [\App\Http\Controllers\ProfilePhotoController::class, 'store'])->middleware('throttle:10,1,post-photo')->name('photo');
        Route::delete('/photo', [\App\Http\Controllers\ProfilePhotoController::class, 'destroy'])->middleware('throttle:10,1,delete-photo');
        Route::patch('/password', [AccountController::class, 'passwordUpdate'])->name('password.update');

        // Addresses
        Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
        Route::get('/addresses/create', [AddressController::class, 'create'])->name('addresses.create');
        Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::get('/addresses/{address}/edit', [AddressController::class, 'edit'])->name('addresses.edit');
        Route::put('/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
        Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
        Route::patch('/addresses/{address}/default', [AddressController::class, 'setDefault'])->name('addresses.default');

        // Reviews
        Route::get('/reviews', [CustomerReviewController::class, 'index'])->name('reviews.index');
        Route::get('/reviews/{review}/edit', [CustomerReviewController::class, 'edit'])->name('reviews.edit');
        Route::put('/reviews/{review}', [CustomerReviewController::class, 'update'])->name('reviews.update');
        Route::delete('/reviews/{review}', [CustomerReviewController::class, 'destroy'])->name('reviews.destroy');

        // Support Tickets
        Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
        Route::get('/support/create', [SupportTicketController::class, 'create'])->name('support.create');
        Route::post('/support', [SupportTicketController::class, 'store'])->name('support.store');
        Route::get('/support/{ticket}', [SupportTicketController::class, 'show'])->name('support.show');
        Route::post('/support/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
        Route::patch('/support/{ticket}/close', [SupportTicketController::class, 'close'])->name('support.close');

        // Notifications
        Route::get('/notifications', [CustomerNotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [CustomerNotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [CustomerNotificationController::class, 'markRead'])->name('notifications.read');
        Route::get('/notifications/preferences', [CustomerNotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::patch('/notifications/preferences', [CustomerNotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');

        // Referral
        Route::get('/referral', [CustomerReferralController::class, 'index'])->name('referral');

        // Security / Login Activity
        Route::get('/security', [SecurityController::class, 'index'])->name('security');
        Route::post('/security/sign-out-others', [SecurityController::class, 'signOutOthers'])->middleware('throttle:5,1')->name('security.sign-out-others');

        // Two-factor authentication — opt-in, unlike the admin version (see
        // App\Http\Controllers\TwoFactorController's docblock).
        Route::prefix('two-factor')->name('two-factor.')->group(function () {
            Route::get('/', [AccountTwoFactorController::class, 'show'])->name('show');
            Route::post('/confirm', [AccountTwoFactorController::class, 'confirm'])->middleware('throttle:10,1,post-confirm')->name('confirm');
            Route::post('/disable', [AccountTwoFactorController::class, 'disable'])->name('disable');
            Route::post('/recovery-codes', [AccountTwoFactorController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
        });
    });

    // Become a Seller
    Route::get('/sell', [VendorRegistrationController::class, 'create'])->name('vendor.apply');
    Route::post('/sell', [VendorRegistrationController::class, 'store'])->name('vendor.apply.store');
    Route::get('/sell/document/{field}', [VendorRegistrationController::class, 'document'])->name('vendor.apply.document');

    // Seller Dashboard — approved vendors only (VendorMiddleware checks canAccessVendorPanel())
    Route::middleware('vendor')->prefix('seller')->name('seller.')->group(function () {
        Route::get('/', [SellerDashboardController::class, 'index'])->name('dashboard');
        Route::resource('products', SellerProductController::class)->except(['show']);
        Route::get('categories/create', [SellerCategoryController::class, 'create'])->name('categories.create');
        Route::post('categories', [SellerCategoryController::class, 'store'])->name('categories.store');
        Route::get('orders', [SellerOrderController::class, 'index'])->name('orders.index');
        Route::get('reports', [SellerReportController::class, 'index'])->name('reports.index');
        Route::get('reports/download', [SellerReportController::class, 'download'])->name('reports.download');
        Route::get('profile', [SellerProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [SellerProfileController::class, 'update'])->name('profile.update');

        // Two-factor authentication — opt-in, same reasoning as the customer account version.
        Route::prefix('two-factor')->name('two-factor.')->group(function () {
            Route::get('/', [SellerTwoFactorController::class, 'show'])->name('show');
            Route::post('/confirm', [SellerTwoFactorController::class, 'confirm'])->middleware('throttle:10,1,post-confirm-2')->name('confirm');
            Route::post('/disable', [SellerTwoFactorController::class, 'disable'])->name('disable');
            Route::post('/recovery-codes', [SellerTwoFactorController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
        });
    });

    // Admin two-factor enrollment — deliberately outside the admin+2FA-enforcing
    // middleware group below, so setting up 2FA is never itself blocked by
    // the "must have 2FA" check that AdminMiddleware enforces once enabled.
    Route::prefix('admin/two-factor')->name('admin.two-factor.')->group(function () {
        Route::get('/', [AdminTwoFactorController::class, 'show'])->name('show');
        Route::post('/confirm', [AdminTwoFactorController::class, 'confirm'])->middleware('throttle:10,1,post-confirm-3')->name('confirm');
        Route::post('/disable', [AdminTwoFactorController::class, 'disable'])->name('disable');
        Route::post('/recovery-codes', [AdminTwoFactorController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
    });
});

// Admin Routes
Route::prefix('admin')->name('admin.')->middleware(['auth', \App\Http\Middleware\AdminIdleLogout::class, 'admin', \App\Http\Middleware\AdminAccess::class])->group(function () {
    // dashboard.view existed as a permission since this project's RBAC was first built
    // but was never actually checked anywhere — every account with plain admin-panel
    // access saw full site revenue/order stats regardless of what was granted to its role.
    Route::get('/', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('profile', fn () => view('admin.profile', ['user' => auth()->user()]))->name('profile');
    Route::get('dashboard/orders', [DashboardController::class, 'orders'])->middleware('permission:dashboard.view')->name('dashboard.orders');

    // Admin alerts — header bell, sound, and phone push for new orders / subscribers
    Route::prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/', [AdminAlertController::class, 'index'])->name('index');
        // Separate named limiters (AppServiceProvider) — an unnamed throttle:N,M shares one
        // per-user counter across every route that uses it, so the bell's frequent polling
        // would eat the quota of the on/off buttons below.
        Route::get('feed', [AdminAlertController::class, 'feed'])->middleware('throttle:admin-alerts-feed')->name('feed');
        Route::post('read-all', [AdminAlertController::class, 'readAll'])->middleware('throttle:admin-alerts-action')->name('read-all');
        Route::post('test', [AdminAlertController::class, 'test'])->middleware('throttle:admin-alerts-test')->name('test');
        Route::post('push/subscribe', [AdminAlertController::class, 'subscribe'])->middleware('throttle:admin-alerts-action')->name('push.subscribe');
        Route::post('push/unsubscribe', [AdminAlertController::class, 'unsubscribe'])->middleware('throttle:admin-alerts-action')->name('push.unsubscribe');
        Route::get('{alert}/open', [AdminAlertController::class, 'open'])->name('open');
        Route::post('{alert}/read', [AdminAlertController::class, 'read'])->name('read');
    });

    // Admin search suggest — returns customer name/email/phone + order totals with no
    // permission check at all; any account with plain admin-panel access could type a
    // customer's name into the header search box and get back PII/order data regardless
    // of whether its role was ever granted users.view/orders.view.
    Route::get('search/suggest', [SearchController::class, 'adminSuggest'])->middleware('permission:dashboard.view')->name('search.suggest');
    // header quick-search page list (layouts/admin.blade.php) — fetched once per session
    Route::get('nav-index', [SearchController::class, 'adminNavIndex'])->middleware('permission:dashboard.view')->name('nav-index');

    // Homepage Sections, Languages/Translations, Brands, Attributes, Tags — none of
    // these carried any permission check at all beyond the base admin-panel-access
    // gate, found in a full sweep of every admin route after noticing Orders/Dashboard
    // had the same gap. Grouped under one content.manage permission as the site's
    // general catalog/content/marketing surface, mirroring how categories.*/products.*
    // already split out their own dedicated permissions.
    Route::middleware('permission:content.manage')->group(function () {
        // Homepage Sections (homepage builder)
        Route::resource('home-sections', AdminHomeSectionController::class)->except(['show']);
        Route::patch('home-sections/{home_section}/toggle', [AdminHomeSectionController::class, 'toggle'])->name('home-sections.toggle');
        Route::patch('home-sections/{home_section}/move-up', [AdminHomeSectionController::class, 'moveUp'])->name('home-sections.move-up');
        Route::patch('home-sections/{home_section}/move-down', [AdminHomeSectionController::class, 'moveDown'])->name('home-sections.move-down');
        Route::post('home-sections/just-for-you', [AdminHomeSectionController::class, 'updateJustForYou'])->name('home-sections.just-for-you');

        // Languages & Translations (multi-language system)
        Route::resource('languages', AdminLanguageController::class)->except(['show', 'create', 'edit']);
        Route::patch('languages/{language}/toggle', [AdminLanguageController::class, 'toggle'])->name('languages.toggle');
        Route::patch('languages/{language}/set-default', [AdminLanguageController::class, 'setDefault'])->name('languages.set-default');
        Route::get('translations', [AdminTranslationController::class, 'index'])->name('translations.index');
        Route::post('translations', [AdminTranslationController::class, 'store'])->name('translations.store');
        Route::patch('translations', [AdminTranslationController::class, 'update'])->name('translations.update');
        Route::delete('translations', [AdminTranslationController::class, 'destroy'])->name('translations.destroy');
    });

    // Split by action so the "staff" role's documented view-only access (PermissionSeeder)
    // actually holds — the single-call Route::resource() this used to be had no permission
    // check at all beyond generic admin-panel access, letting any staff/custom low-trust
    // admin account create/edit/delete categories and prices regardless of role.
    // create/store MUST be registered before index/show: GET categories/create and GET
    // categories/{category} (show) are the same URI shape, so whichever is registered
    // first wins the match — Route::resource() normally orders these correctly within one
    // call, but splitting into several calls loses that unless this order is kept explicit.
    Route::resource('categories', AdminCategoryController::class)->only(['create', 'store'])->middleware('permission:categories.create');
    Route::resource('categories', AdminCategoryController::class)->only(['index', 'show'])->middleware('permission:categories.view');
    Route::resource('categories', AdminCategoryController::class)->only(['edit', 'update'])->middleware('permission:categories.edit');
    Route::resource('categories', AdminCategoryController::class)->only(['destroy'])->middleware('permission:categories.delete');
    Route::patch('categories/{category}/move-up', [AdminCategoryController::class, 'moveUp'])->middleware('permission:categories.edit')->name('categories.move-up');
    Route::patch('categories/{category}/move-down', [AdminCategoryController::class, 'moveDown'])->middleware('permission:categories.edit')->name('categories.move-down');
    Route::patch('categories/{category}/approve', [AdminCategoryController::class, 'approve'])->middleware('permission:categories.edit')->name('categories.approve');
    Route::patch('categories/{category}/reject', [AdminCategoryController::class, 'reject'])->middleware('permission:categories.edit')->name('categories.reject');
    // Subcategories — manual routes (bypass slug-based route model binding). A subcategory IS
    // a Category row (see AdminSubcategoryController), so it shares categories.* permissions
    // rather than needing a separate permission set that doesn't otherwise exist.
    Route::get('subcategories', [AdminSubcategoryController::class, 'index'])->middleware('permission:categories.view')->name('subcategories.index');
    Route::get('subcategories/create', [AdminSubcategoryController::class, 'create'])->middleware('permission:categories.create')->name('subcategories.create');
    Route::post('subcategories', [AdminSubcategoryController::class, 'store'])->middleware('permission:categories.create')->name('subcategories.store');
    Route::get('subcategories/{id}/edit', [AdminSubcategoryController::class, 'edit'])->middleware('permission:categories.edit')->name('subcategories.edit');
    Route::put('subcategories/{id}', [AdminSubcategoryController::class, 'update'])->middleware('permission:categories.edit')->name('subcategories.update');
    Route::delete('subcategories/{id}', [AdminSubcategoryController::class, 'destroy'])->middleware('permission:categories.delete')->name('subcategories.destroy');
    // Bulk upload must be before resource to prevent slug binding conflict
    Route::get('products/ids', [AdminProductController::class, 'ids'])->middleware('permission:products.view')->name('products.ids');
    Route::get('products/bulk-upload', [AdminBulkProductController::class, 'index'])->middleware('permission:products.create')->name('products.bulk-upload');
    Route::get('products/bundle-options', [AdminProductController::class, 'bundleOptions'])->middleware('permission:products.view')->name('products.bundle-options');
    Route::get('products/bulk-upload/template', [AdminBulkProductController::class, 'template'])->middleware('permission:products.create')->name('products.bulk-upload.template');
    Route::post('products/bulk-upload', [AdminBulkProductController::class, 'import'])->middleware('permission:products.create')->name('products.bulk-upload.import');
    Route::get('products/bulk-upload/{bulkImport}/status', [AdminBulkProductController::class, 'status'])->middleware('permission:products.create')->name('products.bulk-upload.status');
    Route::get('products/bulk-upload/{bulkImport}/status-data', [AdminBulkProductController::class, 'statusData'])->middleware('permission:products.create')->name('products.bulk-upload.status-data');
    // Split by action — same reasoning as the identical categories fix above; a single
    // Route::resource() call here had no permission check beyond generic admin access.
    // create/store before index/show — same GET products/create vs GET products/{product}
    // (show) ambiguity as the categories split above; whichever is registered first wins.
    Route::resource('products', AdminProductController::class)->only(['create', 'store'])->middleware('permission:products.create');
    Route::resource('products', AdminProductController::class)->only(['index', 'show'])->middleware('permission:products.view');
    Route::resource('products', AdminProductController::class)->only(['edit', 'update'])->middleware('permission:products.edit');
    Route::resource('products', AdminProductController::class)->only(['destroy'])->middleware('permission:products.delete');
    Route::post('products/{product}/duplicate', [AdminProductController::class, 'duplicate'])->middleware('permission:products.create')->name('products.duplicate');
    Route::post('products/bulk-action', [AdminProductController::class, 'bulkAction'])->middleware('permission:products.edit')->name('products.bulk-action');
    Route::patch('products/{product}/stock-switch', [AdminProductController::class, 'toggleStockSwitch'])->middleware('permission:products.edit')->name('products.stock-switch');
    Route::patch('products/{product}/quick', [AdminProductController::class, 'quickUpdate'])->middleware('permission:products.edit')->name('products.quick-update');
    Route::patch('products/{product}/move-up', [AdminProductController::class, 'moveUp'])->middleware('permission:products.edit')->name('products.move-up');
    Route::patch('products/{product}/move-down', [AdminProductController::class, 'moveDown'])->middleware('permission:products.edit')->name('products.move-down');
    Route::post('products/reorder', [AdminProductController::class, 'reorder'])->middleware('permission:products.edit')->name('products.reorder');
    Route::patch('products/{product}/approve', [AdminProductController::class, 'approve'])->middleware('permission:products.edit')->name('products.approve');
    Route::patch('products/{product}/reject', [AdminProductController::class, 'reject'])->middleware('permission:products.edit')->name('products.reject');

    Route::middleware('permission:content.manage')->group(function () {
        // Brands
        Route::resource('brands', AdminBrandController::class)->except(['show']); // no admin brand detail screen
        Route::patch('brands/{brand}/move-up', [AdminBrandController::class, 'moveUp'])->name('brands.move-up');
        Route::patch('brands/{brand}/move-down', [AdminBrandController::class, 'moveDown'])->name('brands.move-down');

        // Attributes
        Route::get('attributes', [AdminAttributeController::class, 'index'])->name('attributes.index');
        Route::post('attributes', [AdminAttributeController::class, 'store'])->name('attributes.store');
        Route::patch('attributes/{attribute}', [AdminAttributeController::class, 'update'])->name('attributes.update');
        Route::delete('attributes/{attribute}', [AdminAttributeController::class, 'destroy'])->name('attributes.destroy');
        Route::patch('attributes/{attribute}/toggle', [AdminAttributeController::class, 'toggle'])->name('attributes.toggle');

        // Tags
        // Tags are added/edited inline on the index page — there are no create/edit screens.
        Route::resource('tags', AdminTagController::class)->except(['show', 'create', 'edit']);
        Route::post('tags/quick-create', [AdminTagController::class, 'quickCreate'])->name('tags.quick-create');
    });
    // Manual/phone order entry — MUST be registered before the orders resource below:
    // that resource's 'show' route is GET orders/{order}, a wildcard that would otherwise
    // swallow "orders/create" first (matching {order} = "create") and this route would
    // never be reached. Named to match resource conventions (orders.create/orders.store)
    // so the "Create Order" link/form work exactly like every other admin resource's
    // create+store pair, even though the resource itself only registers index/show/update.
    // Index/show/update (and every mutating order action below) previously carried no
    // permission check at all beyond the base ['auth','admin'] group — only destroy had
    // one. Any account with plain admin-panel access, regardless of granted permissions,
    // could view and edit every order on the site.
    // Trash — before the orders/{order} wildcard below, like orders/create.
    Route::get('orders/trash', [\App\Http\Controllers\Admin\OrderTrashController::class, 'index'])->middleware('permission:orders.delete')->name('orders.trash');
    Route::post('orders/trash/restore', [\App\Http\Controllers\Admin\OrderTrashController::class, 'restore'])->middleware('permission:orders.restore')->name('orders.trash.restore');
    Route::delete('orders/trash/purge', [\App\Http\Controllers\Admin\OrderTrashController::class, 'purge'])->middleware('permission:orders.purge')->name('orders.trash.purge');
    Route::post('orders/bulk-delete', [\App\Http\Controllers\Admin\OrderTrashController::class, 'destroy'])->middleware('permission:orders.delete')->name('orders.bulk-delete');
    Route::get('orders/create', [AdminOrderController::class, 'create'])->middleware('permission:orders.update')->name('orders.create');
    Route::post('orders', [AdminOrderController::class, 'store'])->middleware('permission:orders.update')->name('orders.store');
    Route::resource('orders', AdminOrderController::class)->only(['index', 'show'])->middleware('permission:orders.view');
    Route::resource('orders', AdminOrderController::class)->only(['update'])->middleware('permission:orders.update');
    Route::delete('orders/{order}', [\App\Http\Controllers\Admin\OrderTrashController::class, 'destroy'])->middleware('permission:orders.delete')->name('orders.destroy');
    Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->middleware('permission:orders.update')->name('orders.status');
    Route::get('orders/{order}/quick', [AdminOrderController::class, 'quick'])->middleware('permission:orders.view')->name('orders.quick');
    Route::patch('orders/{order}/note', [AdminOrderController::class, 'note'])->middleware('permission:orders.update')->name('orders.note');
    Route::post('orders/{order}/remarks', [\App\Http\Controllers\Admin\OrderRemarkController::class, 'store'])->middleware('permission:orders.update')->name('orders.remarks.store');
    Route::patch('order-remarks/{remark}/pin', [\App\Http\Controllers\Admin\OrderRemarkController::class, 'pin'])->middleware('permission:orders.update')->name('orders.remarks.pin');
    Route::delete('order-remarks/{remark}', [\App\Http\Controllers\Admin\OrderRemarkController::class, 'destroy'])->middleware('permission:orders.update')->name('orders.remarks.destroy');
    Route::post('orders/bulk-status', [AdminOrderController::class, 'bulkStatus'])->middleware('permission:orders.update')->name('orders.bulk-status');
    // Split by action, same reasoning/ordering requirement as categories/products above
    // — the single Route::resource() call this used to be had no permission check at
    // all beyond generic admin-panel access and only destroy (below) was ever gated.
    Route::resource('users', AdminUserController::class)->only(['create', 'store'])->middleware('permission:users.create');
    Route::resource('users', AdminUserController::class)->only(['index', 'show'])->middleware('permission:users.view');
    Route::resource('users', AdminUserController::class)->only(['edit', 'update'])->middleware('permission:users.edit');
    Route::post('users/{user}/photo', [AdminUserController::class, 'photo'])->middleware(['permission:users.edit', 'throttle:20,1,post-user-photo'])->name('users.photo');
    Route::delete('users/{user}/photo', [AdminUserController::class, 'removePhoto'])->middleware('permission:users.edit')->name('users.photo.remove');
    Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->middleware('permission:users.delete')->name('users.destroy');
    // Roles & Permissions management is itself the privilege-escalation surface —
    // each action has its own permission (roles.view/create/edit/delete/audit, users.access),
    // checked by AdminAccess from PermissionCatalog; a non-admin can never give more than they have.
    Route::post('roles/{role}/clone', [AdminRoleController::class, 'clone'])->name('roles.clone');
    Route::post('roles/{role}/toggle', [AdminRoleController::class, 'toggle'])->name('roles.toggle');
    Route::resource('roles', AdminRoleController::class)->except(['show']);
    Route::get('access/matrix', [AdminRoleController::class, 'matrix'])->name('access.matrix');
    Route::get('access/history', [AdminRoleController::class, 'history'])->name('access.audit');
    Route::get('users/{user}/access', [\App\Http\Controllers\Admin\UserAccessController::class, 'edit'])->name('users.access');
    Route::put('users/{user}/access', [\App\Http\Controllers\Admin\UserAccessController::class, 'update'])->name('users.access.update');
    // Same create-before-show ordering requirement as the categories/products splits above.
    Route::resource('coupons', AdminCouponController::class)->only(['create', 'store'])->middleware('permission:coupons.create');
    Route::resource('coupons', AdminCouponController::class)->only(['index', 'show'])->middleware('permission:coupons.view');
    Route::resource('coupons', AdminCouponController::class)->only(['edit', 'update'])->middleware('permission:coupons.edit');
    Route::resource('coupons', AdminCouponController::class)->only(['destroy'])->middleware('permission:coupons.delete');
    Route::middleware('permission:reviews.view')->group(function () {
        Route::get('reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
    });
    Route::middleware('permission:reviews.edit')->group(function () {
        Route::get('reviews/{review}/edit', [AdminReviewController::class, 'edit'])->name('reviews.edit');
        Route::put('reviews/{review}', [AdminReviewController::class, 'update'])->name('reviews.update');
    });
    Route::patch('reviews/{review}/approve', [AdminReviewController::class, 'approve'])->middleware('permission:reviews.approve')->name('reviews.approve');
    Route::delete('reviews/{review}', [AdminReviewController::class, 'destroy'])->middleware('permission:reviews.delete')->name('reviews.destroy');

    // Vendors — approve/reject/suspend were previously ungated beyond generic admin access,
    // despite vendors.approve/vendors.suspend already existing as permissions (seeded, just
    // never wired to a route); payout moves real money to a vendor's own account, so it's
    // gated with the same payments.manage permission refunds already require.
    Route::resource('vendors', AdminVendorController::class)->only(['index', 'show'])->middleware('permission:vendors.view');
    Route::resource('vendors', AdminVendorController::class)->only(['edit', 'update'])->middleware('permission:vendors.edit');
    Route::post('vendors/{vendor}/approve', [AdminVendorController::class, 'approve'])->middleware('permission:vendors.approve')->name('vendors.approve');
    Route::post('vendors/{vendor}/reject', [AdminVendorController::class, 'reject'])->middleware('permission:vendors.approve')->name('vendors.reject');
    Route::post('vendors/{vendor}/suspend', [AdminVendorController::class, 'suspend'])->middleware('permission:vendors.suspend')->name('vendors.suspend');
    Route::post('vendors/{vendor}/request-correction', [AdminVendorController::class, 'requestCorrection'])->middleware('permission:vendors.edit')->name('vendors.request-correction');
    Route::post('vendors/{vendor}/payout', [AdminVendorController::class, 'payout'])->middleware('permission:payments.manage')->name('vendors.payout');
    Route::post('vendors/{vendor}/approve-profile', [AdminVendorController::class, 'approveProfile'])->middleware('permission:vendors.approve')->name('vendors.approve-profile');
    Route::post('vendors/{vendor}/reject-profile', [AdminVendorController::class, 'rejectProfile'])->middleware('permission:vendors.approve')->name('vendors.reject-profile');
    Route::get('vendors/{vendor}/document/{field}', [AdminVendorController::class, 'document'])->middleware('permission:vendors.view')->name('vendors.document');
    Route::get('vendor-payments', [AdminVendorPaymentController::class, 'index'])->middleware('permission:payments.view')->name('vendor-payments.index');

    Route::middleware('permission:inventory.manage')->group(function () {
        // Suppliers
        Route::resource('suppliers', AdminSupplierController::class)->except(['show']);

        // Purchases
        Route::resource('purchases', AdminPurchaseController::class);
        Route::post('purchases/{purchase}/receive', [AdminPurchaseController::class, 'receive'])->name('purchases.receive');
    });

    // Payment methods — the receiving bank/mobile-banking account numbers shown to customers
    // at checkout. Gated with settings.manage (admin-only by default, same tier as payment
    // gateway keys/SMTP credentials — see Settings below), not payments.manage: a manager who
    // can verify/refund a payment should not also be able to redirect where future payments
    // get sent. Previously had no permission check at all.
    Route::resource('payment-methods', AdminPaymentMethodController::class)->except(['show'])->middleware('permission:settings.manage');
    Route::post('payment-methods/{paymentMethod}/toggle', [AdminPaymentMethodController::class, 'toggle'])->middleware('permission:settings.manage')->name('payment-methods.toggle');

    // Payments / Transactions — viewing vs verifying/refunding are separate permissions
    // since verify/refund move real money.
    Route::middleware('permission:payments.view')->group(function () {
        Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/{payment}', [AdminPaymentController::class, 'show'])->name('payments.show');
    });
    Route::middleware('permission:payments.manage')->group(function () {
        Route::post('payments/{payment}/verify', [AdminPaymentController::class, 'verify'])->name('payments.verify');
        Route::post('payments/{payment}/reject', [AdminPaymentController::class, 'reject'])->name('payments.reject');
        Route::post('payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->name('payments.refund');
    });

    Route::middleware('permission:inventory.manage')->group(function () {
        // Stock Adjustments (history + manual)
        Route::get('stock-adjustments', [AdminStockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
        Route::get('stock-adjustments/create', [AdminStockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
        Route::post('stock-adjustments', [AdminStockAdjustmentController::class, 'store'])->name('stock-adjustments.store');

        // Stock Management (bulk quick update)
        Route::get('stock-management', [AdminStockManagementController::class, 'index'])->name('stock-management.index');
        Route::post('stock-management', [AdminStockManagementController::class, 'update'])->name('stock-management.update');
        Route::get('stock-management/ids', [AdminStockManagementController::class, 'ids'])->name('stock-management.ids');
        Route::post('stock-management/bulk-apply', [AdminStockManagementController::class, 'bulkApply'])->name('stock-management.bulk-apply');
        Route::patch('products/{product}/quick-stock', [AdminStockManagementController::class, 'quickUpdate'])->name('products.quick-stock');

        // Stock Reasons (manageable list used by Stock Adjustments/Management)
        Route::get('stock-reasons', [AdminStockReasonController::class, 'index'])->name('stock-reasons.index');
        Route::post('stock-reasons', [AdminStockReasonController::class, 'store'])->name('stock-reasons.store');
        Route::put('stock-reasons/{stockReason}', [AdminStockReasonController::class, 'update'])->name('stock-reasons.update');
        Route::delete('stock-reasons/{stockReason}', [AdminStockReasonController::class, 'destroy'])->name('stock-reasons.destroy');
        Route::patch('stock-reasons/{stockReason}/toggle', [AdminStockReasonController::class, 'toggle'])->name('stock-reasons.toggle');
    });

    // Sale Products
    Route::middleware('permission:content.manage')->group(function () {
        Route::get('sale-products', [AdminSaleProductController::class, 'index'])->name('sale-products.index');
        Route::patch('sale-products/{product}', [AdminSaleProductController::class, 'update'])->name('sale-products.update');
        Route::post('sale-products/clear-all', [AdminSaleProductController::class, 'clearAll'])->name('sale-products.clear-all');
    });

    // Returns — approve/reject restores or withholds real stock, so (like
    // products/categories/coupons/vendors/payment-methods fixed earlier) this needs its own
    // permission rather than relying on generic admin-panel access alone.
    Route::middleware('permission:returns.view')->group(function () {
        Route::get('returns', [AdminReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/{id}', [AdminReturnController::class, 'show'])->name('returns.show');
    });
    Route::middleware('permission:returns.manage')->group(function () {
        Route::post('returns/{id}/approve', [AdminReturnController::class, 'approve'])->name('returns.approve');
        Route::post('returns/{id}/reject', [AdminReturnController::class, 'reject'])->name('returns.reject');
        Route::post('returns/{id}/in-progress', [AdminReturnController::class, 'markInProgress'])->name('returns.inProgress');
        Route::post('returns/{id}/complete', [AdminReturnController::class, 'complete'])->name('returns.complete');
        Route::patch('returns/{id}/status', [AdminReturnController::class, 'updateStatus'])->name('returns.status');
    });

    // Support Tickets — customer PII (name/issue history), same view-vs-manage split as Returns.
    Route::middleware('permission:crm.view')->group(function () {
        Route::get('support-tickets', [AdminSupportTicketController::class, 'index'])->name('support-tickets.index');
        Route::get('support-tickets/{ticket}', [AdminSupportTicketController::class, 'show'])->name('support-tickets.show');
    });
    Route::middleware('permission:crm.manage')->group(function () {
        Route::post('support-tickets/{ticket}/reply', [AdminSupportTicketController::class, 'reply'])->name('support-tickets.reply');
        Route::patch('support-tickets/{ticket}/status', [AdminSupportTicketController::class, 'updateStatus'])->name('support-tickets.status');
    });

    Route::middleware('permission:inventory.manage')->group(function () {
        // Warehouses
        Route::resource('warehouses', AdminWarehouseController::class)->except(['show']);

        // Multi-Warehouse Stock
        Route::get('warehouse-stock', [AdminWarehouseStockController::class, 'index'])->name('warehouse-stock.index');
        Route::post('warehouse-stock', [AdminWarehouseStockController::class, 'update'])->name('warehouse-stock.update');

        // Stock Transfers
        Route::get('stock-transfers', [AdminStockTransferController::class, 'index'])->name('stock-transfers.index');
        Route::get('stock-transfers/create', [AdminStockTransferController::class, 'create'])->name('stock-transfers.create');
        Route::post('stock-transfers', [AdminStockTransferController::class, 'store'])->name('stock-transfers.store');
        Route::get('stock-transfers/{stockTransfer}', [AdminStockTransferController::class, 'show'])->name('stock-transfers.show');
        Route::patch('stock-transfers/{stockTransfer}/dispatch', [AdminStockTransferController::class, 'dispatch'])->name('stock-transfers.dispatch');
        Route::patch('stock-transfers/{stockTransfer}/complete', [AdminStockTransferController::class, 'complete'])->name('stock-transfers.complete');
        Route::patch('stock-transfers/{stockTransfer}/cancel', [AdminStockTransferController::class, 'cancel'])->name('stock-transfers.cancel');

        // Low Stock Alerts
        Route::get('low-stock', [AdminLowStockController::class, 'index'])->name('low-stock.index');
        Route::patch('low-stock/{product}/threshold', [AdminLowStockController::class, 'updateThreshold'])->name('low-stock.threshold');

        // Batch / Lot Management
        Route::resource('batches', AdminBatchController::class)->except(['show']);

        // Barcode Management
        Route::get('barcodes', [AdminBarcodeController::class, 'index'])->name('barcodes.index');
        Route::post('barcodes/bulk-update', [AdminBarcodeController::class, 'bulkUpdate'])->name('barcodes.bulk-update');
        Route::patch('barcodes/{product}', [AdminBarcodeController::class, 'update'])->name('barcodes.update');

        // SKU Management
        Route::get('sku-management', [AdminSkuManagementController::class, 'index'])->name('sku-management.index');
        Route::post('sku-management', [AdminSkuManagementController::class, 'update'])->name('sku-management.update');
        Route::post('sku-management/generate', [AdminSkuManagementController::class, 'generate'])->name('sku-management.generate');
    });

    // CRM — customers (phone-based, guests included), lifecycle/RFM intelligence, segments, lead pipeline, follow-ups
    Route::prefix('crm')->name('crm.')->group(function () {
        Route::middleware('permission:crm.view')->group(function () {
            Route::get('/', [CrmDashboardController::class, 'index'])->name('dashboard');
            Route::get('analytics', [CrmDashboardController::class, 'analytics'])->name('analytics');
            Route::get('contacts', [CrmContactController::class, 'index'])->name('contacts.index');
            Route::get('contacts/export', [CrmContactController::class, 'export'])->middleware('throttle:10,1,get-contacts-export')->name('contacts.export');
            Route::get('contacts/{contact}', [CrmContactController::class, 'show'])->whereNumber('contact')->name('contacts.show');
            Route::get('leads', [CrmLeadController::class, 'index'])->name('leads.index');
            Route::get('leads/{lead}', [CrmLeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
            Route::get('tasks', [CrmTaskController::class, 'index'])->name('tasks.index');
            Route::get('segments', [CrmSegmentController::class, 'index'])->name('segments.index');
            Route::get('segments/{segment}', [CrmSegmentController::class, 'show'])->whereNumber('segment')->name('segments.show');
            Route::get('segments/{segment}/export', [CrmSegmentController::class, 'export'])->middleware('throttle:10,1,get-segments-segment-export')->whereNumber('segment')->name('segments.export');
        });

        Route::middleware('permission:crm.manage')->group(function () {
            Route::post('contacts', [CrmContactController::class, 'store'])->name('contacts.store');
            Route::post('contacts/bulk', [CrmContactController::class, 'bulk'])->name('contacts.bulk');
            Route::put('contacts/{contact}', [CrmContactController::class, 'update'])->name('contacts.update');
            Route::delete('contacts/{contact}', [CrmContactController::class, 'destroy'])->name('contacts.destroy');
            Route::post('contacts/{contact}/refresh', [CrmContactController::class, 'refresh'])->name('contacts.refresh');
            Route::post('contacts/{contact}/tags', [CrmContactController::class, 'tags'])->name('contacts.tags');
            Route::post('contacts/{contact}/activities', [CrmContactController::class, 'logActivity'])->name('contacts.activities.store');
            Route::post('activities/{activity}/pin', [CrmContactController::class, 'pinActivity'])->name('activities.pin');
            Route::delete('activities/{activity}', [CrmContactController::class, 'destroyActivity'])->name('activities.destroy');

            Route::post('leads', [CrmLeadController::class, 'store'])->name('leads.store');
            Route::put('leads/{lead}', [CrmLeadController::class, 'update'])->name('leads.update');
            Route::post('leads/{lead}/move', [CrmLeadController::class, 'move'])->name('leads.move');
            Route::post('leads/{lead}/convert', [CrmLeadController::class, 'convert'])->name('leads.convert');
            Route::post('leads/{lead}/activities', [CrmLeadController::class, 'logActivity'])->name('leads.activities.store');
            Route::delete('leads/{lead}', [CrmLeadController::class, 'destroy'])->name('leads.destroy');

            Route::post('tasks', [CrmTaskController::class, 'store'])->name('tasks.store');
            Route::put('tasks/{task}', [CrmTaskController::class, 'update'])->name('tasks.update');
            Route::post('tasks/{task}/complete', [CrmTaskController::class, 'complete'])->name('tasks.complete');
            Route::post('tasks/{task}/reopen', [CrmTaskController::class, 'reopen'])->name('tasks.reopen');
            Route::delete('tasks/{task}', [CrmTaskController::class, 'destroy'])->name('tasks.destroy');

            Route::get('segments/create', [CrmSegmentController::class, 'create'])->name('segments.create');
            Route::post('segments/preview', [CrmSegmentController::class, 'preview'])->middleware('throttle:60,1,post-segments-preview')->name('segments.preview');
            Route::post('segments/presets', [CrmSegmentController::class, 'installPresets'])->name('segments.presets');
            Route::post('segments', [CrmSegmentController::class, 'store'])->name('segments.store');
            Route::get('segments/{segment}/edit', [CrmSegmentController::class, 'edit'])->whereNumber('segment')->name('segments.edit');
            Route::put('segments/{segment}', [CrmSegmentController::class, 'update'])->name('segments.update');
            Route::delete('segments/{segment}', [CrmSegmentController::class, 'destroy'])->name('segments.destroy');

            Route::get('settings', [CrmDashboardController::class, 'settings'])->name('settings');
            Route::post('settings', [CrmDashboardController::class, 'saveSettings'])->name('settings.save');
            Route::post('settings/sync', [CrmDashboardController::class, 'sync'])->middleware('throttle:3,1,post-settings-sync')->name('settings.sync');
            Route::post('tags', [CrmDashboardController::class, 'saveTag'])->name('tags.store');
            Route::put('tags/{tag}', [CrmDashboardController::class, 'saveTag'])->name('tags.update');
            Route::delete('tags/{tag}', [CrmDashboardController::class, 'deleteTag'])->name('tags.destroy');
        });
    });
    // Page Speed — real visitors' INP (partials/tracking/vitals → WebVitalsController)
    Route::get('page-speed', [\App\Http\Controllers\Admin\PageSpeedController::class, 'index'])->middleware('permission:reports.view')->name('page-speed.index');
    // SEO Insights — Google Search Console keywords/positions per product, with a to-do list
    Route::prefix('seo-insights')->name('seo-insights.')->middleware('permission:reports.view')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'index'])->name('index');
        Route::post('connect', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'connect'])->middleware('permission:settings.manage')->name('connect');
        Route::post('test', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'test'])->name('test');
        Route::post('sync', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'sync'])->name('sync');
        Route::post('disconnect', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'disconnect'])->middleware('permission:settings.manage')->name('disconnect');
        // "Sign in with Google" connection (when adding the service account's email isn't possible)
        Route::post('oauth', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'oauthStart'])->middleware('permission:settings.manage')->name('oauth.start');
        Route::get('oauth/callback', [\App\Http\Controllers\Admin\SeoInsightsController::class, 'oauthCallback'])->middleware('permission:settings.manage')->name('oauth.callback');
    });
    // Reports & Analytics
    Route::prefix('reports')->name('reports.')->middleware('permission:reports.view')->group(function () {
        // Report Center (app/Reports): overview, one page per report, export (csv / xlsx / print)
        Route::get('/', [\App\Http\Controllers\Admin\ReportCenterController::class, 'index'])->name('index');
        Route::post('/rebuild', [\App\Http\Controllers\Admin\ReportCenterController::class, 'rebuild'])->middleware('throttle:6,1')->name('rebuild');
        // Legacy multi-sheet Excel downloads (kept; linked from older bookmarks)
        Route::get('/sales/download', [AdminReportController::class, 'downloadSales'])->name('sales.download');
        Route::get('/revenue/download', [AdminReportController::class, 'downloadRevenue'])->name('revenue.download');
        Route::get('/products/download', [AdminReportController::class, 'downloadProducts'])->name('products.download');
        Route::get('/customers/download', [AdminReportController::class, 'downloadCustomers'])->name('customers.download');
        Route::get('/inventory/download', [AdminReportController::class, 'downloadInventory'])->name('inventory.download');
        // Old report page names → their new home (links elsewhere still use these names)
        Route::redirect('/revenue', '/admin/reports/sales/profit-loss')->name('revenue');
        Route::redirect('/payments', '/admin/reports/finance/online-payment')->name('payments');
        Route::redirect('/shipping', '/admin/reports/delivery/courier-performance')->name('shipping');
        foreach (['sales', 'orders', 'products', 'inventory', 'customers', 'marketing', 'returns'] as $legacy) {
            Route::get("/{$legacy}", [\App\Http\Controllers\Admin\ReportCenterController::class, 'category'])->defaults('category', $legacy)->name($legacy);
        }
        Route::get('/{category}/{report}/export', [\App\Http\Controllers\Admin\ReportCenterController::class, 'export'])->middleware('throttle:30,1')->name('export');
        Route::get('/{category}/{report}', [\App\Http\Controllers\Admin\ReportCenterController::class, 'show'])->name('show');
        Route::get('/{category}', [\App\Http\Controllers\Admin\ReportCenterController::class, 'category'])->name('category');
    });

    // Business expenses (Expense + Profit & Loss reports) and their types
    Route::middleware('permission:expenses.manage')->group(function () {
        Route::resource('expenses', \App\Http\Controllers\Admin\ExpenseController::class)->except(['show', 'create']);
        Route::post('expense-categories', [\App\Http\Controllers\Admin\ExpenseController::class, 'storeCategory'])->name('expense-categories.store');
        Route::delete('expense-categories/{expenseCategory}', [\App\Http\Controllers\Admin\ExpenseController::class, 'destroyCategory'])->name('expense-categories.destroy');
    });

    // Order invoice PDF + fraud re-check
    Route::get('orders/{order}/invoice', [AdminOrderController::class, 'invoice'])->middleware('permission:orders.view')->name('orders.invoice');

    // Incomplete checkouts (phone entered, no order) — call / WhatsApp / SMS follow-up.
    // None of these (nor stock-alerts/custom-invoices/fraud-checker/audit-logs/
    // activity-logs/live-visitors below) carried any permission check at all — just the
    // base admin-panel-access gate — despite exposing customer phone numbers, PII, site
    // security logs, or (custom invoices) being a full money-document CRUD feature.
    Route::get('checkout-leads', [\App\Http\Controllers\Admin\CheckoutLeadController::class, 'index'])->middleware('permission:orders.view')->name('checkout-leads.index');
    Route::patch('checkout-leads/{lead}', [\App\Http\Controllers\Admin\CheckoutLeadController::class, 'update'])->middleware('permission:orders.update')->name('checkout-leads.update');
    Route::post('checkout-leads/{lead}/sms', [\App\Http\Controllers\Admin\CheckoutLeadController::class, 'sms'])->middleware(['throttle:20,1,post-checkout-leads-lead-sms', 'permission:orders.update'])->name('checkout-leads.sms');
    Route::post('checkout-leads/settings', [\App\Http\Controllers\Admin\CheckoutLeadController::class, 'settings'])->middleware('permission:orders.update')->name('checkout-leads.settings');

    // "Notify me when it's back" requests
    Route::get('stock-alerts', [\App\Http\Controllers\Admin\StockAlertController::class, 'index'])->middleware('permission:products.view')->name('stock-alerts.index');
    Route::post('stock-alerts/{product}/notified', [\App\Http\Controllers\Admin\StockAlertController::class, 'notified'])->middleware('permission:products.edit')->name('stock-alerts.notified');
    Route::delete('stock-alerts/{alert}', [\App\Http\Controllers\Admin\StockAlertController::class, 'destroy'])->middleware('permission:products.edit')->name('stock-alerts.destroy');

    // Custom invoices / quotations / receipts written by hand (no order, no stock change)
    Route::middleware('permission:invoices.manage')->group(function () {
        Route::get('custom-invoices/lookup', [\App\Http\Controllers\Admin\CustomInvoiceController::class, 'lookup'])->name('custom-invoices.lookup');
        Route::post('custom-invoices/{custom_invoice}/duplicate', [\App\Http\Controllers\Admin\CustomInvoiceController::class, 'duplicate'])->name('custom-invoices.duplicate');
        Route::post('custom-invoices/{custom_invoice}/payment', [\App\Http\Controllers\Admin\CustomInvoiceController::class, 'payment'])->name('custom-invoices.payment');
        Route::patch('custom-invoices/{custom_invoice}/status', [\App\Http\Controllers\Admin\CustomInvoiceController::class, 'status'])->name('custom-invoices.status');
        Route::get('custom-invoices/{custom_invoice}/pdf', [\App\Http\Controllers\Admin\CustomInvoiceController::class, 'pdf'])->name('custom-invoices.pdf');
        Route::resource('custom-invoices', \App\Http\Controllers\Admin\CustomInvoiceController::class);
    });
    Route::patch('orders/{order}/fraud-recheck', [AdminOrderController::class, 'recheckFraud'])->middleware('permission:orders.update')->name('orders.fraud-recheck');

    // Courier Fraud Checker — checks a phone number's delivery history across Bangladeshi
    // courier services (Pathao, Steadfast, RedX, Paperfly, etc. via bdcourier.com's
    // aggregator API). Separate from the fraud-recheck above, which scores an order's own
    // behavior rather than the customer's real-world delivery track record.
    Route::get('fraud-checker', [AdminFraudCheckController::class, 'index'])->middleware('permission:orders.view')->name('fraud-checker.index');
    // Block Center — devices, phone numbers and IPs the admin has stopped (App\Services\AccessGuard)
    Route::prefix('blocks')->name('blocks.')->controller(\App\Http\Controllers\Admin\AccessBlockController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:orders.view')->name('index');
        Route::middleware('permission:orders.update')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('bulk', 'bulk')->name('bulk');
            Route::post('merge', 'merge')->name('merge');
            Route::patch('message', 'message')->name('message');
            Route::patch('{block}', 'update')->whereNumber('block')->name('update');
            Route::delete('{block}', 'destroy')->whereNumber('block')->name('destroy');
        });
    });
    Route::post('fraud-checker/check', [AdminFraudCheckController::class, 'check'])->middleware('permission:orders.view')->name('fraud-checker.check');
    Route::post('orders/{order}/fraud-checker', [AdminFraudCheckController::class, 'checkOrder'])->middleware('permission:orders.view')->name('orders.fraud-checker');

    // Audit Logs — a record of every admin action across the site, so kept at the same
    // tier as settings.manage rather than something every manager/staff account sees.
    Route::get('error-log', [\App\Http\Controllers\Admin\ErrorLogController::class, 'index'])->middleware('permission:settings.manage')->name('error-log.index');
    Route::post('cache/clear/{scope}', [\App\Http\Controllers\Admin\CacheController::class, 'clear'])->middleware(['permission:cache.clear', 'throttle:12,1,post-cache-clear'])->name('cache.clear');
    Route::post('error-log/solved', [\App\Http\Controllers\Admin\ErrorLogController::class, 'solved'])->middleware('permission:settings.manage')->name('error-log.solved');
    // Backups → Google Drive (weekly + "Back up now")
    Route::middleware('permission:settings.manage')->prefix('backups')->name('backups.')->controller(\App\Http\Controllers\Admin\BackupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('drive', 'connect')->name('drive.connect');
        Route::get('drive/callback', 'callback')->name('drive.callback');
        Route::delete('drive', 'disconnect')->name('drive.disconnect');
        Route::patch('settings', 'settings')->name('settings');
        Route::post('run', 'run')->name('run');
    });
    Route::get('audit-logs', [AdminAuditLogController::class, 'index'])->middleware('permission:settings.manage')->name('audit-logs.index');
    Route::get('activity-logs', [AdminActivityLogController::class, 'index'])->middleware('permission:dashboard.view')->name('activity-logs.index');
    Route::get('live-visitors', [\App\Http\Controllers\Admin\LiveVisitorController::class, 'index'])->middleware('permission:dashboard.view')->name('live-visitors.index');
    Route::get('live-visitors/feed', [\App\Http\Controllers\Admin\LiveVisitorController::class, 'feed'])->middleware('permission:dashboard.view')->name('live-visitors.feed');
    Route::get('live-visitors/fb-events', [\App\Http\Controllers\Admin\LiveFacebookEventsController::class, 'stream'])->middleware('permission:dashboard.view')->name('live-visitors.fb-events');
    Route::get('live-visitors/summary', [\App\Http\Controllers\Admin\LiveVisitorController::class, 'summary'])->middleware('permission:dashboard.view')->name('live-visitors.summary');
    Route::get('facebook-conversion-logs', [AdminFacebookConversionLogController::class, 'index'])->middleware('permission:dashboard.view')->name('facebook-conversion-logs.index');

    // CMS — Blog, AI Blog, Banners, Pages, Landing Pages, FAQs, Marketing overview,
    // Promo Popups — none of this block carried any permission check at all, found in
    // the same full admin-route sweep as the catalog/content fixes above.
    Route::middleware('permission:content.manage')->group(function () {
    // CMS — Blog
    Route::get('blog/analytics', [\App\Http\Controllers\Admin\BlogAnalyticsController::class, 'index'])->name('blog.analytics');
    Route::get('blog/analytics/visits', [\App\Http\Controllers\Admin\BlogAnalyticsController::class, 'visits'])->name('blog.analytics.visits');
    Route::get('blog/analytics/{post}',[\App\Http\Controllers\Admin\BlogAnalyticsController::class, 'show'])->name('blog.analytics.show');
    Route::get('blog/product-search', [AdminBlogPostController::class, 'searchProducts'])->name('blog.product-search');
    Route::resource('blog/categories', AdminBlogCategoryController::class)->except(['show'])->names([
        'index' => 'blog.categories.index',
        'create' => 'blog.categories.create',
        'store' => 'blog.categories.store',
        'edit' => 'blog.categories.edit',
        'update' => 'blog.categories.update',
        'destroy' => 'blog.categories.destroy',
    ]);
    Route::resource('blog/posts', AdminBlogPostController::class)->except(['show'])->names([
        'index' => 'blog.posts.index',
        'create' => 'blog.posts.create',
        'store' => 'blog.posts.store',
        'edit' => 'blog.posts.edit',
        'update' => 'blog.posts.update',
        'destroy' => 'blog.posts.destroy',
    ]);

    // AI Blog — autopilot that writes product-based posts (Admin → AI Blog)
    Route::prefix('ai-blog')->name('ai-blog.')->controller(\App\Http\Controllers\Admin\AiBlogController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('topics', 'topics')->name('topics');
        Route::post('topics', 'storeTopic')->name('topics.store');
        Route::get('topics/{topic}/edit', 'editTopic')->name('topics.edit');
        Route::put('topics/{topic}', 'updateTopic')->name('topics.update');
        Route::delete('topics/{topic}', 'destroyTopic')->name('topics.destroy');
        Route::post('topics/{topic}/run', 'runTopic')->middleware('throttle:20,1')->name('topics.run');
        Route::post('suggest', 'suggest')->middleware('throttle:6,1')->name('suggest');
        Route::post('suggestions', 'addSuggestions')->name('suggestions.add');
        Route::get('weak-posts', 'weak')->name('weak');
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('settings', 'settings')->name('settings');
            Route::post('settings', 'saveSettings')->name('settings.save');
            Route::post('settings/test', 'test')->middleware('throttle:10,1')->name('settings.test');
        });
    });

    // CMS — Banners
    // Must come before the banners/{banner} resource routes below — PATCH banners/reorder
    // would otherwise match the resource's update route with {banner} literally "reorder",
    // which fails route-model-binding instead of reaching this method.
    Route::patch('banners/reorder', [AdminBannerController::class, 'reorder'])->name('banners.reorder');
    Route::resource('banners', AdminBannerController::class)->except(['show']);
    Route::patch('banners/{banner}/toggle', [AdminBannerController::class, 'toggle'])->name('banners.toggle');

    // CMS — Pages
    Route::resource('pages', AdminPageController::class)->except(['show']);

    // SEO — Keyword pages (public /collections/{slug})
    Route::post('seo-collections/preview', [\App\Http\Controllers\Admin\SeoCollectionController::class, 'preview'])->name('seo-collections.preview');
    Route::resource('seo-collections', \App\Http\Controllers\Admin\SeoCollectionController::class)->except(['show'])->parameters(['seo-collections' => 'seoCollection']);

    // CMS — Landing Pages (bare top-level public URL: mitavin.com/{slug} — see the
    // catch-all route at the very end of this file)
    Route::get('landing-pages-report', [AdminLandingPageController::class, 'report'])->name('landing-pages.report');
    Route::get('landing-pages-orders', [AdminLandingPageController::class, 'orders'])->name('landing-pages.orders');
    // Full conversion funnel (scroll depth, CTA clicks, order-form engagement, pixel/CAPI
    // health) for one page — the view→order totals above show THAT a page isn't converting,
    // this shows WHERE visitors actually drop off.
    Route::get('landing-pages/{landingPage}/analytics', [\App\Http\Controllers\Admin\LandingPageAnalyticsController::class, 'show'])->name('landing-pages.analytics');
    // Live preview of the create/edit form's unsaved state (see LandingPageController::preview)
    Route::post('landing-pages-preview', [AdminLandingPageController::class, 'preview'])->name('landing-pages.preview');
    Route::post('landing-pages-preview/upload', [AdminLandingPageController::class, 'previewUpload'])->name('landing-pages.preview-upload');
    Route::resource('landing-pages', AdminLandingPageController::class)->except(['show']);
    Route::patch('landing-pages/{landingPage}/toggle', [AdminLandingPageController::class, 'toggle'])->name('landing-pages.toggle');

    // CMS — FAQs
    Route::get('faqs', [AdminFaqController::class, 'index'])->name('faqs.index');
    Route::post('faqs', [AdminFaqController::class, 'store'])->name('faqs.store');
    Route::put('faqs/{faq}', [AdminFaqController::class, 'update'])->name('faqs.update');
    Route::delete('faqs/{faq}', [AdminFaqController::class, 'destroy'])->name('faqs.destroy');
    Route::patch('faqs/{faq}/toggle', [AdminFaqController::class, 'toggle'])->name('faqs.toggle');

    // Marketing — Overview
    // Route::view (not a closure) so this survives `php artisan route:cache`.
    Route::view('marketing', 'admin.marketing.index')->name('marketing.index');

    // Marketing — Promo Popups
    Route::get('promo-popups/products', [\App\Http\Controllers\Admin\PromoPopupController::class, 'products'])->name('promo-popups.products');
    Route::resource('promo-popups', \App\Http\Controllers\Admin\PromoPopupController::class)->except(['show']);
    Route::patch('promo-popups/{promoPopup}/toggle', [\App\Http\Controllers\Admin\PromoPopupController::class, 'toggle'])->name('promo-popups.toggle');
    Route::post('promo-popups/{promoPopup}/duplicate', [\App\Http\Controllers\Admin\PromoPopupController::class, 'duplicate'])->name('promo-popups.duplicate');
    Route::post('promo-popups/{promoPopup}/reset', [\App\Http\Controllers\Admin\PromoPopupController::class, 'resetStats'])->name('promo-popups.reset');

    // Marketing — Flash Sales
    Route::resource('flash-sales', AdminFlashSaleController::class)->except(['show']);
    Route::get('flash-sales/{flashSale}/product-search', [AdminFlashSaleController::class, 'searchProducts'])->name('flash-sales.products.search');
    Route::post('flash-sales/{flashSale}/products', [AdminFlashSaleController::class, 'addProduct'])->name('flash-sales.products.add');
    Route::put('flash-sales/{flashSale}/products', [AdminFlashSaleController::class, 'updateProducts'])->name('flash-sales.products.update');
    Route::patch('flash-sales/{flashSale}/toggle', [AdminFlashSaleController::class, 'toggle'])->name('flash-sales.toggle');
    Route::post('flash-sales/{flashSale}/duplicate', [AdminFlashSaleController::class, 'duplicate'])->name('flash-sales.duplicate');
    Route::delete('flash-sales/{flashSale}/products/{product}', [AdminFlashSaleController::class, 'removeProduct'])->name('flash-sales.products.remove');

    // Marketing — Bundle Products
    Route::get('bundles', [AdminBundleController::class, 'index'])->name('bundles.index');
    Route::get('bundles/{product}/manage', [AdminBundleController::class, 'manage'])->name('bundles.manage');
    Route::post('bundles/{product}/items', [AdminBundleController::class, 'addItem'])->name('bundles.items.add');
    Route::delete('bundles/{product}/items/{item}', [AdminBundleController::class, 'removeItem'])->name('bundles.items.remove');
    Route::patch('bundles/{product}/items/{item}', [AdminBundleController::class, 'updateItem'])->name('bundles.items.update');

    // Marketing — Cross-Sell / Upsell
    Route::get('cross-sell', [AdminCrossSellController::class, 'index'])->name('cross-sell.index');
    Route::get('cross-sell/{product}/manage', [AdminCrossSellController::class, 'manage'])->name('cross-sell.manage');
    Route::post('cross-sell/{product}', [AdminCrossSellController::class, 'store'])->name('cross-sell.store');
    Route::delete('cross-sell/{product}/{recommendation}', [AdminCrossSellController::class, 'destroy'])->name('cross-sell.destroy');
    }); // end permission:content.manage

    // Marketing — Promo Code Batches — same tier/permissions as Coupons (both are
    // discount-code systems already fixed for race conditions in a prior round).
    // GET promo-codes/create must stay registered before GET promo-codes/{promoCode}
    // (show) — same wildcard-shadowing risk as every other split-by-action resource
    // fixed earlier in this file.
    Route::get('promo-codes', [AdminPromoCodeController::class, 'index'])->middleware('permission:coupons.view')->name('promo-codes.index');
    Route::middleware('permission:coupons.create')->group(function () {
        Route::get('promo-codes/create', [AdminPromoCodeController::class, 'create'])->name('promo-codes.create');
        Route::post('promo-codes', [AdminPromoCodeController::class, 'store'])->name('promo-codes.store');
    });
    Route::middleware('permission:coupons.view')->group(function () {
        Route::get('promo-codes/{promoCode}', [AdminPromoCodeController::class, 'show'])->name('promo-codes.show');
        Route::get('promo-codes/{promoCode}/download', [AdminPromoCodeController::class, 'download'])->name('promo-codes.download');
    });
    Route::middleware('permission:coupons.edit')->group(function () {
        Route::patch('promo-codes/{promoCode}/toggle', [AdminPromoCodeController::class, 'toggle'])->name('promo-codes.toggle');
    });
    Route::delete('promo-codes/{promoCode}', [AdminPromoCodeController::class, 'destroy'])->middleware('permission:coupons.delete')->name('promo-codes.destroy');

    // Marketing — Referral Program, Email Campaigns, Newsletter Subscribers,
    // Notifications — all customer-engagement/communication features (same domain as
    // Support Tickets above), gated the same view-vs-manage way as CRM/Returns.
    // GET email-campaigns/create is registered before GET email-campaigns/{emailCampaign}
    // (show) — same wildcard-shadowing risk as every other split-by-action resource
    // fixed earlier in this file.
    Route::middleware('permission:crm.view')->group(function () {
        Route::get('referrals', [AdminReferralProgramController::class, 'index'])->name('referrals.index');
        Route::get('referrals/settings', [AdminReferralProgramController::class, 'settings'])->name('referrals.settings');
        Route::get('email-campaigns', [AdminEmailCampaignController::class, 'index'])->name('email-campaigns.index');
        Route::get('newsletter', [AdminNewsletterController::class, 'index'])->name('newsletter.index');
        Route::get('notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/settings', [AdminNotificationController::class, 'settings'])->name('notifications.settings');
        Route::get('notifications/logs', [AdminNotificationController::class, 'logs'])->name('notifications.logs');
        Route::get('notifications/templates', [AdminNotificationController::class, 'templates'])->name('notifications.templates');
        Route::get('notifications/templates/create', [AdminNotificationController::class, 'createTemplate'])->name('notifications.templates.create');
        Route::get('notifications/templates/{template}/edit', [AdminNotificationController::class, 'editTemplate'])->name('notifications.templates.edit');
    });
    Route::middleware('permission:crm.manage')->group(function () {
        Route::get('email-campaigns/create', [AdminEmailCampaignController::class, 'create'])->name('email-campaigns.create');
        Route::post('email-campaigns', [AdminEmailCampaignController::class, 'store'])->name('email-campaigns.store');
        Route::post('email-campaigns/preview', [AdminEmailCampaignController::class, 'preview'])->name('email-campaigns.preview');
        Route::post('email-campaigns/test', [AdminEmailCampaignController::class, 'sendTest'])->middleware('throttle:10,1')->name('email-campaigns.test');
        Route::post('email-campaigns/upload-image', [AdminEmailCampaignController::class, 'uploadImage'])->name('email-campaigns.upload-image');
        Route::post('email-campaigns/suppressions', [AdminEmailCampaignController::class, 'addSuppressions'])->name('email-campaigns.suppressions.store');
        Route::delete('email-campaigns/suppressions/{suppression}', [AdminEmailCampaignController::class, 'removeSuppression'])->name('email-campaigns.suppressions.destroy');
    });
    // The campaign sending account holds an SMTP password: settings managers only.
    // Registered before GET email-campaigns/{emailCampaign} so "account" isn't read as a campaign.
    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('email-campaigns/account', [AdminEmailCampaignController::class, 'account'])->name('email-campaigns.account');
        Route::post('email-campaigns/account', [AdminEmailCampaignController::class, 'saveAccount'])->name('email-campaigns.account.save');
        Route::post('email-campaigns/account/test', [AdminEmailCampaignController::class, 'testAccount'])->middleware('throttle:6,1')->name('email-campaigns.account.test');
    });
    Route::middleware('permission:crm.view')->group(function () {
        Route::get('email-campaigns/suppressions', [AdminEmailCampaignController::class, 'suppressions'])->name('email-campaigns.suppressions');
        Route::get('email-campaigns/deliverability', [AdminEmailCampaignController::class, 'deliverability'])->name('email-campaigns.deliverability');
        Route::get('email-campaigns/{emailCampaign}', [AdminEmailCampaignController::class, 'show'])->name('email-campaigns.show');
        Route::get('email-campaigns/{emailCampaign}/stats', [AdminEmailCampaignController::class, 'stats'])->name('email-campaigns.stats');
        Route::get('email-campaigns/{emailCampaign}/view', [AdminEmailCampaignController::class, 'view'])->name('email-campaigns.view');
    });
    Route::middleware('permission:crm.manage')->group(function () {
        Route::patch('referrals/rewards/{reward}', [AdminReferralProgramController::class, 'updateReward'])->name('referrals.reward');
        Route::post('referrals/settings', [AdminReferralProgramController::class, 'updateSettings'])->name('referrals.settings.update');
        Route::get('email-campaigns/{email_campaign}/edit', [AdminEmailCampaignController::class, 'edit'])->name('email-campaigns.edit');
        Route::put('email-campaigns/{email_campaign}', [AdminEmailCampaignController::class, 'update'])->name('email-campaigns.update');
        Route::delete('email-campaigns/{email_campaign}', [AdminEmailCampaignController::class, 'destroy'])->name('email-campaigns.destroy');
        Route::post('email-campaigns/{emailCampaign}/send', [AdminEmailCampaignController::class, 'send'])->name('email-campaigns.send');
        Route::post('email-campaigns/{emailCampaign}/pause', [AdminEmailCampaignController::class, 'pause'])->name('email-campaigns.pause');
        Route::post('email-campaigns/{emailCampaign}/resume', [AdminEmailCampaignController::class, 'resume'])->name('email-campaigns.resume');
        Route::post('email-campaigns/{emailCampaign}/retry', [AdminEmailCampaignController::class, 'retry'])->name('email-campaigns.retry');
        Route::post('email-campaigns/{emailCampaign}/duplicate', [AdminEmailCampaignController::class, 'duplicate'])->name('email-campaigns.duplicate');
        Route::delete('newsletter/{subscriber}', [AdminNewsletterController::class, 'destroy'])->name('newsletter.destroy');
        Route::post('notifications/templates', [AdminNotificationController::class, 'storeTemplate'])->name('notifications.templates.store');
        Route::put('notifications/templates/{template}', [AdminNotificationController::class, 'updateTemplate'])->name('notifications.templates.update');
        Route::delete('notifications/templates/{template}', [AdminNotificationController::class, 'destroyTemplate'])->name('notifications.templates.destroy');
        Route::get('notifications/seed', [AdminNotificationSeederController::class, 'seed'])->name('notifications.seed');
    });

    // Settings
    // Settings pages pre-fill live secrets (payment gateway keys, SMTP password),
    // so viewing is gated the same as changing — not just the update/save action.
    Route::middleware('permission:settings.manage')->group(function () {
        // Route::redirect (not a closure) so this survives `php artisan route:cache` —
        // destination is the literal path admin.settings.show('general') resolves to.
        Route::redirect('settings', 'admin/settings/general')->name('settings');
        // Settings → Redirects (old indexed addresses → new ones, + 404 log). Registered before
        // settings/{group} so "redirects" isn't taken for a settings group name.
        Route::get('settings/redirects', [\App\Http\Controllers\Admin\RedirectController::class, 'index'])->name('redirects.index');
        Route::post('settings/redirects', [\App\Http\Controllers\Admin\RedirectController::class, 'store'])->name('redirects.store');
        Route::post('settings/redirects/import', [\App\Http\Controllers\Admin\RedirectController::class, 'import'])->name('redirects.import');
        Route::post('settings/redirects/home-to-gone', [\App\Http\Controllers\Admin\RedirectController::class, 'homeToGone'])->name('redirects.home-to-gone');
        Route::post('settings/redirects/404/clear', [\App\Http\Controllers\Admin\RedirectController::class, 'clearNotFound'])->name('redirects.404.clear');
        Route::delete('settings/redirects/404/{notFoundLog}', [\App\Http\Controllers\Admin\RedirectController::class, 'dismissNotFound'])->name('redirects.404.dismiss');
        Route::put('settings/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectController::class, 'update'])->name('redirects.update');
        Route::delete('settings/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectController::class, 'destroy'])->name('redirects.destroy');
        // Settings → Business Profile. Registered before settings/{group}, as is Watermark below.
        Route::get('settings/business', [\App\Http\Controllers\Admin\BusinessProfileController::class, 'index'])->name('business.index');
        Route::post('settings/business', [\App\Http\Controllers\Admin\BusinessProfileController::class, 'update'])->name('business.update');
        // Settings → Watermark. Registered before settings/{group} so "watermark" isn't taken for a group name.
    Route::get('settings/watermark', [\App\Http\Controllers\Admin\WatermarkController::class, 'index'])->name('watermark.index');
    Route::post('settings/watermark', [\App\Http\Controllers\Admin\WatermarkController::class, 'update'])->name('watermark.update');
    Route::post('settings/watermark/logo', [\App\Http\Controllers\Admin\WatermarkController::class, 'logo'])->name('watermark.logo');
    Route::get('settings/watermark/preview', [\App\Http\Controllers\Admin\WatermarkController::class, 'preview'])->name('watermark.preview');
    Route::post('settings/watermark/publish', [\App\Http\Controllers\Admin\WatermarkController::class, 'publishNow'])->name('watermark.publish');
    Route::get('settings/{group}', [AdminSettingController::class, 'show'])->name('settings.show');
        Route::patch('settings/{group}', [AdminSettingController::class, 'update'])->name('settings.update');
        Route::post('settings/test-email', [AdminSettingController::class, 'testEmail'])->name('settings.test-email');
        Route::post('settings/test-telegram', [AdminSettingController::class, 'testTelegram'])->name('settings.test-telegram');
        Route::post('settings/test-telegram/order', [AdminSettingController::class, 'testTelegramOrder'])->name('settings.test-telegram-order');
    });

});

// auth.php's routes (login, register, forgot-password, two-factor-challenge, verify-email,
// confirm-password) are ALL single top-level segments too — this require MUST come before
// the landing-page catch-all below, not after. Laravel matches routes in registration
// order and commits to the first URI match it finds; once /{landingPage:slug} is
// registered, a request for GET /login matches that wildcard pattern first and 404s on
// the (nonexistent) "login" landing page, never even reaching auth.php's real /login route
// below. (This exact bug shipped once already — caught by testing /login directly after
// building the landing page feature, not by reading the code.)
require __DIR__.'/auth.php';

// Landing pages — bare top-level URL (mitavin.com/{slug}), no /pages/ or other prefix,
// which is the whole point of the feature. MUST be the last route registered: Laravel
// matches routes in registration order, and every other route above this point is either
// a literal multi-segment path or a specific single-segment literal (/shop, /cart, /faq,
// /blog, /sitemap.xml, /login, /register, ...) that will always out-match this
// single-segment wildcard first when there's a real collision — but a careless future edit
// adding another bare single-segment route (or another require) below this one WOULD get
// shadowed by it, so nothing else belongs after this in the file.
Route::get('/{landingPage:slug}', [LandingPageController::class, 'show'])->name('landing.show');
// Rate limiting for this route is session-keyed, handled inside LandingPageController@order
// itself (not this route-level IP-keyed middleware) — see the comment there for why.
Route::post('/{landingPage:slug}', [LandingPageController::class, 'order'])->middleware('throttle:place-order')->name('landing.order');
