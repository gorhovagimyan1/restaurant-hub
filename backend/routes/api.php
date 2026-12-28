<?php

use App\Http\Controllers\Api\Admin\CategoryPresetController as AdminCategoryPresetController;
use App\Http\Controllers\Api\Admin\PlatformOverviewController;
use App\Http\Controllers\Api\Dashboard\CategoryImageController;
use App\Http\Controllers\Api\Dashboard\CategoryPresetController;
use App\Http\Controllers\Api\Admin\RestaurantController as AdminRestaurantController;
use App\Http\Controllers\Api\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Api\Admin\SubscriptionAdminController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\Dashboard\BusinessHoursController;
use App\Http\Controllers\Api\Dashboard\CategoryController;
use App\Http\Controllers\Api\Dashboard\DashboardController;
use App\Http\Controllers\Api\Dashboard\EmployeeController;
use App\Http\Controllers\Api\Dashboard\MenuThemeController;
use App\Http\Controllers\Api\Dashboard\OrderController;
use App\Http\Controllers\Api\Dashboard\OrderItemController;
use App\Http\Controllers\Api\Dashboard\OnboardingController;
use App\Http\Controllers\Api\Dashboard\OverviewController;
use App\Http\Controllers\Api\Dashboard\ProductController;
use App\Http\Controllers\Api\Dashboard\SoldOutController;
use App\Http\Controllers\Api\Dashboard\ProductImageController;
use App\Http\Controllers\Api\Dashboard\RealtimeController;
use App\Http\Controllers\Api\Dashboard\RestaurantImageController;
use App\Http\Controllers\Api\Dashboard\ReviewController;
use App\Http\Controllers\Api\Dashboard\SandboxPaymentController;
use App\Http\Controllers\Api\Dashboard\SettingsController;
use App\Http\Controllers\Api\Dashboard\SpecialHoursController;
use App\Http\Controllers\Api\Dashboard\SubscriptionController;
use App\Http\Controllers\Api\Dashboard\TableController;
use App\Http\Controllers\Api\Public\MenuController;
use App\Http\Controllers\Api\Public\OrderController as PublicOrderController;
use App\Http\Controllers\Api\Public\ReviewController as PublicReviewController;
use App\Http\Controllers\Api\Public\TableController as PublicTableController;
use App\Http\Controllers\Api\Webhooks\StripeWebhookController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// For the outside uptime monitor: fails when the database does. Railway's own
// check stays on /up, so a database hiccup can't make it reject a deploy.
Route::get('health', function () {
    DB::select('select 1');

    return response()->json(['ok' => true])->header('Cache-Control', 'no-store');
});

/*
 * Public, guest-accessible customer endpoints (no authentication).
 * Restaurant is bound by its slug rather than the default uuid route key.
 */
Route::prefix('public')->group(function () {
    Route::get('restaurants/{restaurant:slug}/menu', [MenuController::class, 'show']);
    Route::get('restaurants/{restaurant:slug}/status', [MenuController::class, 'status']);

    // QR flow: resolve a scanned table token, open the visit's dining session,
    // then place a guest order for it.
    Route::get('tables/{tableQrCode}', [PublicTableController::class, 'show'])->middleware('throttle:guest');
    Route::post('tables/{tableQrCode}/session', [PublicTableController::class, 'openSession'])->middleware('throttle:guest-action');
    Route::post('tables/{tableQrCode}/orders', [PublicOrderController::class, 'store'])->middleware('throttle:guest-action');

    // Live progress of the guest's own orders (polled by the tracking screen).
    Route::get('tables/{tableQrCode}/orders', [PublicTableController::class, 'orders'])->middleware('throttle:guest');

    // The table's running bill (all orders this visit) + "request bill" signal.
    Route::get('tables/{tableQrCode}/bill', [PublicTableController::class, 'bill'])->middleware('throttle:guest');
    Route::post('tables/{tableQrCode}/bill/request', [PublicTableController::class, 'requestBill'])->middleware('throttle:guest-action');

    // Call a waiter over to the table.
    Route::post('tables/{tableQrCode}/call-waiter', [PublicTableController::class, 'callWaiter'])->middleware('throttle:guest-action');

    // Rate dishes that were served this visit (one review per ordered line).
    Route::get('tables/{tableQrCode}/reviews/pending', [PublicReviewController::class, 'pending'])->middleware('throttle:60,1');
    Route::post('tables/{tableQrCode}/reviews', [PublicReviewController::class, 'store'])->middleware('throttle:20,1');
});

/*
 * Payment provider callbacks. No auth: the caller is Stripe, not a user — the
 * request is trusted by verifying its signature instead.
 */
Route::post('webhooks/stripe', [StripeWebhookController::class, 'handle'])->middleware('billing');

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Guest password recovery.
    Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password');

    // The link in the "confirm your email" message. Signed, so it needs no
    // session: it works on whichever device the email is opened.
    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:6,1')
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // Authenticated profile management.
        Route::put('profile', [ProfileController::class, 'update']);
        Route::put('password', [ProfileController::class, 'changePassword']);

        Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:3,1');
    });
});

/*
 *
 * Authenticated restaurant-owner dashboard: menu management scoped to the
 * user's own restaurant.
 */
Route::prefix('dashboard')->middleware(['auth:sanctum', 'verified.email', 'restaurant.active'])->group(function () {
    /*
     * Billing sits OUTSIDE the `subscribed` gate below — an owner whose trial
     * has run out must still be able to see the plans and pay for one.
     *
     * It is gated on billing.manage instead: money is the owner's business,
     * not something a waiter on shift should be able to cancel or commit to.
     */
    Route::middleware(['billing', 'can:billing.manage'])->group(function () {
        Route::get('subscription', [SubscriptionController::class, 'show']);
        Route::post('subscription/checkout', [SubscriptionController::class, 'checkout']);
        Route::post('subscription/cancel', [SubscriptionController::class, 'cancel']);

        // Stands in for a provider's webhook while developing. 404s unless the
        // sandbox gateway is active in a local environment.
        Route::get('sandbox-payments/{payment}', [SandboxPaymentController::class, 'show']);
        Route::post('sandbox-payments/{payment}/pay', [SandboxPaymentController::class, 'pay']);
    });

    // Identifies the tenant; the dashboard chrome needs it even while locked,
    // and it exposes nothing an unpaid owner shouldn't see.
    Route::get('restaurant', [DashboardController::class, 'restaurant']);
});

/*
 * Everything a restaurant actually does day to day. Gated on an active trial
 * or subscription: lapse, and these answer 402 while the public customer
 * endpoints above keep serving diners.
 */
Route::prefix('dashboard')->middleware(['auth:sanctum', 'verified.email', 'restaurant.active', 'subscribed'])->group(function () {
    // At-a-glance overview (owners/managers with reporting access).
    Route::middleware('can:reports.view')->group(function () {
        Route::get('overview', [OverviewController::class, 'index']);
        // Getting-started checklist shown on the overview.
        Route::get('onboarding', [OnboardingController::class, 'show']);
        Route::post('onboarding/dismissed', [OnboardingController::class, 'mark'])->defaults('step', 'dismissed');
    });

    // Downloading or printing a table's QR code ticks off that checklist step
    // (whoever manages tables does this, so it isn't tied to reports access).
    Route::post('onboarding/qr_printed', [OnboardingController::class, 'mark'])->defaults('step', 'qr_printed');

    // Restaurant profile & opening hours (owners/managers).
    Route::middleware('can:restaurant.manage')->group(function () {
        Route::put('restaurant', [DashboardController::class, 'updateRestaurant']);

        Route::get('business-hours', [BusinessHoursController::class, 'index']);
        Route::put('business-hours', [BusinessHoursController::class, 'update']);

        Route::get('special-hours', [SpecialHoursController::class, 'index']);
        Route::put('special-hours', [SpecialHoursController::class, 'update']);

        // Logo + cover photo shown on the customer menu.
        Route::post('restaurant/image', [RestaurantImageController::class, 'store']);
        Route::delete('restaurant/image/{type}', [RestaurantImageController::class, 'destroy']);

        // The restaurant's own design for its customer-facing menu.
        Route::get('menu-theme', [MenuThemeController::class, 'show']);
        Route::put('menu-theme', [MenuThemeController::class, 'update']);
        Route::delete('menu-theme', [MenuThemeController::class, 'destroy']);
    });

    // Operational settings.
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);
    });

    // Staff management (owners/managers).
    Route::middleware('can:employees.manage')->group(function () {
        Route::get('employees', [EmployeeController::class, 'index']);
        Route::post('employees', [EmployeeController::class, 'store']);
        Route::put('employees/{employee}', [EmployeeController::class, 'update']);
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy']);
    });

    Route::middleware('can:categories.manage')->group(function () {
        // "Start with an example menu" (and take it out again).
        Route::post('onboarding/sample-menu', [OnboardingController::class, 'addSampleMenu']);
        Route::delete('onboarding/sample-menu', [OnboardingController::class, 'removeSampleMenu']);
        Route::get('categories', [CategoryController::class, 'index']);
        // The platform catalog owners pick categories from.
        Route::get('category-presets', [CategoryPresetController::class, 'index']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);
        // Category photo, uploaded from the owner's device.
        Route::post('categories/{category}/image', [CategoryImageController::class, 'store']);
        Route::delete('categories/{category}/image', [CategoryImageController::class, 'destroy']);
    });

    Route::middleware('can:products.manage')->group(function () {
        Route::get('products', [ProductController::class, 'index']);
        Route::post('products', [ProductController::class, 'store']);
        // Declared before products/{product} so "stock" isn't read as an id.
        Route::put('products/stock', [ProductController::class, 'updateStock']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        Route::delete('products/{product}', [ProductController::class, 'destroy']);

        Route::get('reviews', [ReviewController::class, 'index']);
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy']);

        Route::post('products/{product}/images', [ProductImageController::class, 'store']);
        Route::delete('product-images/{productImage}', [ProductImageController::class, 'destroy']);
    });

    // Live orders board — visible to owners, managers, waiters and kitchen.
    Route::middleware('can:orders.view')->group(function () {
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/history', [OrderController::class, 'history']);
        // Tables asking for a waiter / bill.
        Route::get('service-calls', [TableController::class, 'serviceCalls']);
        // Desserts etc. that are running low or out (in-app stock banner).
        Route::get('stock-alerts', [ProductController::class, 'stockAlerts']);
        // Dishes the kitchen or bar can mark "sold out today".
        Route::get('sold-out', [SoldOutController::class, 'index']);
        // How the boards connect to the WebSocket server for instant updates.
        Route::get('realtime', [RealtimeController::class, 'show']);
    });

    Route::middleware('can:orders.update-status')->group(function () {
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus']);
        // Advance a single item (cook / ready / deliver) independently.
        Route::patch('order-items/{orderItem}/status', [OrderItemController::class, 'updateStatus']);
        // Ran out of a dish: off the menu until tomorrow (or back on).
        Route::patch('products/{product}/sold-out', [SoldOutController::class, 'update']);
        // Settle a table's whole bill and free it (payment on leaving).
        Route::post('tables/{table}/settle', [TableController::class, 'settle']);
        // Acknowledge (clear) a table's waiter call.
        Route::post('tables/{table}/ack-call', [TableController::class, 'acknowledgeCall']);
    });

    // Table + QR management (owners/managers).
    Route::middleware('can:tables.manage')->group(function () {
        Route::get('tables', [TableController::class, 'index']);
        Route::post('tables', [TableController::class, 'store']);
        Route::post('tables/bulk', [TableController::class, 'bulkStore']);
        Route::delete('tables/{table}', [TableController::class, 'destroy']);
    });
});

/*
 * Platform administration — cross-tenant management for super-admins only.
 * Owners hold every permission for their own restaurant, so these routes are
 * gated by role (super-admin) rather than by permission.
 */
Route::prefix('admin')->middleware(['auth:sanctum', 'verified.email', 'super-admin'])->group(function () {
    // Platform-wide snapshot.
    Route::get('overview', [PlatformOverviewController::class, 'index']);

    // Manage every restaurant on the platform.
    Route::get('restaurants', [AdminRestaurantController::class, 'index']);
    Route::get('restaurants/{restaurant}', [AdminRestaurantController::class, 'show']);
    Route::patch('restaurants/{restaurant}/status', [AdminRestaurantController::class, 'updateStatus']);
    Route::delete('restaurants/{restaurant}', [AdminRestaurantController::class, 'destroy']);

    // Manage every user account on the platform.
    Route::get('users', [AdminUserController::class, 'index']);
    Route::patch('users/{user}/status', [AdminUserController::class, 'updateStatus']);
    Route::patch('users/{user}/roles', [AdminUserController::class, 'updateRoles']);

    // Role & permission matrix.
    Route::get('roles', [AdminRoleController::class, 'index']);
    Route::patch('roles/{role}/permissions', [AdminRoleController::class, 'updatePermissions']);

    // The category catalog restaurants pick their menu sections from.
    Route::get('category-presets', [AdminCategoryPresetController::class, 'index']);
    Route::post('category-presets', [AdminCategoryPresetController::class, 'store']);
    Route::put('category-presets/{categoryPreset}', [AdminCategoryPresetController::class, 'update']);
    Route::delete('category-presets/{categoryPreset}', [AdminCategoryPresetController::class, 'destroy']);

    // Billing: confirm payments that arrived out of band.
    Route::middleware('billing')->group(function () {
        Route::get('subscription-payments', [SubscriptionAdminController::class, 'pending']);
        Route::post('subscription-payments/{payment}/confirm', [SubscriptionAdminController::class, 'confirm']);
    });
});
