<?php

use App\Http\Controllers\Api\V1\AccountController as Account;
use App\Http\Controllers\Api\V1\AdminController as Admin;
use App\Http\Controllers\Api\V1\AdminManageController as Manage;
use App\Http\Controllers\Api\V1\AuthController as AuthC;
use App\Http\Controllers\Api\V1\CheckoutController as Checkout;
use App\Http\Controllers\Api\V1\DevController;
use App\Http\Controllers\Api\V1\FileController as Files;
use App\Http\Controllers\Api\V1\GateController as GateC;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\OrganizerController as Org;
use App\Http\Controllers\Api\V1\OrganizerEventController as OrgEvent;
use App\Http\Controllers\Api\V1\OrganizerTicketController as OrgTicket;
use App\Http\Controllers\Api\V1\PublicController as Pub;
use App\Http\Controllers\Api\V1\SellerController as Seller;
use App\Http\Controllers\Api\V1\TicketBoardController as Board;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // Install check for shared hosting (yes/no answers only).
    Route::get('health', HealthController::class)->middleware(['throttle:public-read', 'no-store']);

    // ---- Public (cached) ---------------------------------------------------------
    Route::prefix('public')->middleware(['throttle:public-read', 'public-cache'])->group(function () {
        Route::get('home', [Pub::class, 'home']);
        Route::get('events', [Pub::class, 'events']);
        Route::get('events/{slug}', [Pub::class, 'event']);
        Route::get('events/{slug}/ics', [Pub::class, 'ics']);
        Route::get('categories', [Pub::class, 'categories']);
        Route::get('categories/{slug}', [Pub::class, 'category']);
        Route::get('cities', [Pub::class, 'cities']);
        Route::get('cities/{slug}', [Pub::class, 'city']);
        Route::get('venues', [Pub::class, 'venues']);
        Route::get('venues/{slug}', [Pub::class, 'venue']);
        Route::get('organizers/{slug}', [Pub::class, 'organizer']);
        Route::get('posts', [Pub::class, 'posts']);
        Route::get('posts/{slug}', [Pub::class, 'post']);
        Route::get('pages/{slug}', [Pub::class, 'page']);
        Route::get('faqs', [Pub::class, 'faqs']);
        Route::get('settings', [Pub::class, 'settings']);
        Route::get('search', [Pub::class, 'search']);
        Route::get('sitemap', [Pub::class, 'sitemap']);
        Route::get('llms', [Pub::class, 'llms']);
    });
    Route::post('public/events/{id}/view', [Pub::class, 'trackView'])->middleware('throttle:public-read');
    Route::middleware(['throttle:verify', 'no-store'])->group(function () {
        Route::get('public/verify/{token}', [Pub::class, 'verify']);
        Route::get('public/verify-v/{token}', [Pub::class, 'verifyV']);
    });

    // ---- Checkout (never cached) ---------------------------------------------------
    Route::prefix('checkout')->middleware('no-store')->group(function () {
        Route::post('quote', [Checkout::class, 'quote'])->middleware('throttle:public-read');
        Route::post('reserve', [Checkout::class, 'reserve'])->middleware('throttle:checkout-reserve');
        Route::post('queue/{event}', [Checkout::class, 'joinQueue'])->middleware('throttle:checkout-reserve');
        Route::get('queue/{event}', [Checkout::class, 'queueStatus'])->middleware('throttle:public-read');
        Route::get('orders/{code}', [Checkout::class, 'status'])->middleware('throttle:public-read');
        Route::post('orders/{code}/pay', [Checkout::class, 'pay'])->middleware('throttle:checkout-reserve');
        Route::post('orders/{code}/cancel', [Checkout::class, 'cancel'])->middleware('throttle:public-read');
        Route::get('orders/{code}/tickets', [Checkout::class, 'tickets'])->middleware('throttle:public-read');
        Route::get('orders/{code}/tickets/{ticket}/qr', [Checkout::class, 'ticketQr'])->middleware('throttle:public-read');
        Route::post('my-tickets/lookup', [Checkout::class, 'lookup'])->middleware('throttle:lookup');
        // bKash popup page + its calls. Signed per payment attempt (see PaymentService::start).
        Route::get('pay/bkash/{payment}', [Checkout::class, 'bkashPage'])->name('checkout.bkash.page')->middleware(['signed', 'throttle:public-read']);
        Route::post('pay/bkash/{payment}/create', [Checkout::class, 'bkashCreate'])->name('checkout.bkash.create')->middleware(['signed', 'throttle:bkash-pay']);
        Route::post('pay/bkash/{payment}/execute', [Checkout::class, 'bkashExecute'])->name('checkout.bkash.execute')->middleware(['signed', 'throttle:bkash-pay']);
        Route::post('pay/bkash/{payment}/cancel', [Checkout::class, 'bkashCancel'])->name('checkout.bkash.cancel')->middleware(['signed', 'throttle:bkash-pay']);
    });
    Route::get('tickets/order-pdf/{order}', [Checkout::class, 'orderPdf'])->name('tickets.order-pdf')->middleware(['signed', 'no-store']);
    Route::get('tickets/eticket/{ticket}', [Account::class, 'eticket'])->name('tickets.eticket')->middleware(['signed', 'no-store']);

    // ---- Local demo gateway ------------------------------------------------------------
    Route::get('dev/e2e-codes', [DevController::class, 'codes']);
    Route::get('dev/fake-pay/{payment}', [Checkout::class, 'fakePay'])->name('dev.fake-pay')->middleware('signed');
    Route::get('dev/fake-pay/{payment}/{result}', [Checkout::class, 'fakePayComplete'])->name('dev.fake-pay.complete')->middleware('signed');

    // ---- Signed downloads ------------------------------------------------------------------
    Route::middleware(['signed', 'no-store'])->group(function () {
        Route::get('files/batches/{batch}/{user}', [Files::class, 'batch'])->name('batches.download');
        Route::get('files/tickets/{ticket}/{user}', [Files::class, 'singleTicket'])->name('tickets.single-pdf');
        Route::get('files/ticket-set/{event}/{user}', [Files::class, 'ticketSet'])->name('tickets.set-pdf');
        Route::get('files/documents/{organization}', [Files::class, 'document'])->name('documents.download');
    });

    // ---- Auth ------------------------------------------------------------------------------
    Route::prefix('auth')->middleware(['throttle:auth', 'no-store'])->group(function () {
        Route::post('login', [AuthC::class, 'login']);
        Route::post('two-factor-challenge', [AuthC::class, 'twoFactorChallenge']);
        Route::post('otp/request', [AuthC::class, 'otpRequest']);
        Route::post('otp/verify', [AuthC::class, 'otpVerify']);
        Route::post('google', [AuthC::class, 'google']);
        Route::post('register', [AuthC::class, 'registerBuyer']);
        Route::post('register-organizer', [AuthC::class, 'registerOrganizer']);
        Route::post('forgot-password', [AuthC::class, 'forgotPassword']);
        Route::post('reset-password', [AuthC::class, 'resetPassword']);
        Route::post('device/register', [AuthC::class, 'deviceLogin']);
        Route::post('device/logout', [AuthC::class, 'deviceLogout'])->middleware('auth:sanctum');
        // Guessable secrets (password, codes) stay on the strict auth limiter.
        Route::middleware(['auth:sanctum', 'session.timeouts'])->group(function () {
            Route::post('confirm-password', [AuthC::class, 'confirmPassword']);
            Route::put('password', [AuthC::class, 'changePassword']);
            Route::post('phone/request', [AuthC::class, 'phoneRequest']);
            Route::post('phone/verify', [AuthC::class, 'phoneVerify']);
            Route::post('two-factor/confirm', [AuthC::class, 'twoFactorConfirm']);
        });
    });
    // Signed-in session reads and settings: every page load calls /auth/me, so these use a roomier per-account limit.
    Route::prefix('auth')->middleware(['auth:sanctum', 'session.timeouts', 'throttle:account', 'no-store'])->group(function () {
        Route::post('logout', [AuthC::class, 'logout']);
        Route::get('me', [AuthC::class, 'me']);
        Route::post('impersonation/stop', [AuthC::class, 'stopImpersonating']);
        Route::put('profile', [AuthC::class, 'updateProfile']);
        Route::get('sessions', [AuthC::class, 'sessions']);
        Route::delete('sessions/{id}', [AuthC::class, 'revokeSession'])->whereNumber('id');
        Route::post('sessions/revoke-others', [AuthC::class, 'revokeOtherSessions']);
        Route::post('two-factor/setup', [AuthC::class, 'twoFactorSetup']);
        Route::post('two-factor/disable', [AuthC::class, 'twoFactorDisable'])->middleware('password.recent');
    });

    // ---- Buyer account ------------------------------------------------------------------
    Route::prefix('account')->middleware(['auth:sanctum', 'session.timeouts', 'account:customer', 'no-store', 'throttle:public-read'])->group(function () {
        Route::get('overview', [Account::class, 'overview']);
        Route::get('tickets', [Account::class, 'tickets']);
        Route::get('tickets/{id}/qr', [Account::class, 'ticketQr']);
        Route::get('orders', [Account::class, 'orders']);
        Route::get('orders/{code}', [Account::class, 'order']);
    });

    // ---- Gate (device tokens) -----------------------------------------------------------------
    Route::prefix('gate')->middleware(['auth:sanctum', 'account:user', 'no-store'])->group(function () {
        Route::get('me', [GateC::class, 'me'])->middleware('device:scan:check');
        Route::post('scan', [GateC::class, 'scan'])->middleware(['device:scan:check', 'throttle:gate-scan']);
        Route::post('manual', [GateC::class, 'scan'])->middleware(['device:scan:check', 'throttle:gate-manual']);
        Route::post('approve', [GateC::class, 'approve'])->middleware(['device:scan:approve', 'throttle:gate-scan']);
        Route::post('phone-check', [GateC::class, 'phoneCheck'])->middleware(['device:scan:check', 'throttle:gate-scan']);
        Route::get('stats/{event}', [GateC::class, 'stats'])->middleware('device:scan:check');
    });
    Route::prefix('seller')->middleware(['auth:sanctum', 'account:user', 'no-store', 'device:sell:activate'])->group(function () {
        Route::get('me', [GateC::class, 'me']);
        Route::post('scan', [Seller::class, 'scan'])->middleware('throttle:seller-activate');
        Route::post('activate', [Seller::class, 'activate'])->middleware('throttle:seller-activate');
        Route::get('my-sales', [Seller::class, 'mySales']);
    });

    // ---- Organizer panel -----------------------------------------------------------------------
    Route::prefix('organizer')->middleware(['auth:sanctum', 'account:user,admin', 'session.timeouts:panel', 'org', 'no-store'])->group(function () {
        Route::get('organization', [Org::class, 'show']);
        Route::put('organization', [Org::class, 'update']);
        Route::put('organization/payout', [Org::class, 'updatePayout'])->middleware('password.recent');
        Route::post('organization/logo', [Org::class, 'uploadLogo']);
        Route::post('organization/trade-license', [Org::class, 'uploadTradeLicense']);
        Route::get('dashboard', [Org::class, 'dashboard']);
        Route::post('flags/{id}/resolve', [Org::class, 'resolveFlag']);
        Route::get('members', [Org::class, 'members']);
        Route::post('members', [Org::class, 'addMember']);
        Route::patch('members/{id}', [Org::class, 'updateMember']);
        Route::get('devices', [Org::class, 'devices']);
        Route::post('devices/{id}/revoke', [Org::class, 'revokeDevice']);
        Route::get('settlements', [OrgTicket::class, 'settlements']);
        Route::post('settlements/request', [OrgTicket::class, 'requestSettlement'])->middleware('password.recent');
        Route::get('settlements/{id}/csv', [OrgTicket::class, 'settlementCsv']);

        Route::get('events', [OrgEvent::class, 'index']);
        Route::post('events', [OrgEvent::class, 'store']);
        Route::get('events/{event}', [OrgEvent::class, 'show']);
        Route::put('events/{event}', [OrgEvent::class, 'update']);
        Route::post('events/{event}/image', [OrgEvent::class, 'uploadImage']);
        Route::post('events/{event}/submit', [OrgEvent::class, 'submit']);
        Route::post('events/{event}/status', [OrgEvent::class, 'setStatus']);
        Route::post('events/{event}/cancel-request', [OrgEvent::class, 'requestCancel']);
        Route::post('events/{event}/ticket-types', [OrgEvent::class, 'storeType']);
        Route::put('events/{event}/ticket-types/{type}', [OrgEvent::class, 'updateType']);
        Route::delete('events/{event}/ticket-types/{type}', [OrgEvent::class, 'deleteType']);
        Route::put('events/{event}/allocations', [OrgEvent::class, 'allocations']);
        Route::get('events/{event}/generation-plan', [OrgEvent::class, 'generationPlan']);
        Route::post('events/{event}/generate', [OrgEvent::class, 'generate']);
        Route::post('events/{event}/gates', [OrgEvent::class, 'storeGate']);
        Route::put('events/{event}/gates/{gate}', [OrgEvent::class, 'updateGate']);
        Route::get('events/{event}/staff', [OrgEvent::class, 'staff']);
        Route::post('events/{event}/staff', [OrgEvent::class, 'assignStaff']);
        Route::delete('events/{event}/staff/{id}', [OrgEvent::class, 'unassignStaff']);
        Route::post('events/{event}/ranges', [OrgEvent::class, 'storeRange']);
        Route::delete('events/{event}/ranges/{id}', [OrgEvent::class, 'deleteRange']);
        Route::get('events/{event}/promo-codes', [OrgEvent::class, 'promoCodes']);
        Route::post('events/{event}/promo-codes', [OrgEvent::class, 'storePromo']);
        Route::patch('events/{event}/promo-codes/{id}', [OrgEvent::class, 'updatePromo']);

        Route::get('events/{event}/batches', [OrgTicket::class, 'batches']);
        Route::post('events/{event}/batches/{batch}/download-url', [OrgTicket::class, 'batchDownloadUrl'])->middleware('password.recent');
        Route::post('events/{event}/batches/{batch}/rerender', [OrgTicket::class, 'rerender']);
        Route::post('events/{event}/bulk/preview', [OrgTicket::class, 'bulkPreview']);
        Route::post('events/{event}/bulk/apply', [OrgTicket::class, 'bulkApply'])->middleware('password.recent');
        Route::post('events/{event}/activation-required', [OrgTicket::class, 'setActivationRequired'])->middleware('password.recent');
        Route::post('events/{event}/reallocate', [OrgTicket::class, 'reallocate']);
        Route::get('events/{event}/tickets', [OrgTicket::class, 'search']);
        Route::get('events/{event}/tickets/{ticket}', [OrgTicket::class, 'show']);
        Route::post('events/{event}/tickets/{ticket}/reissue', [OrgTicket::class, 'reissue'])->middleware('password.recent');
        Route::post('events/{event}/tickets/{ticket}/override', [OrgTicket::class, 'override'])->middleware('password.recent');
        Route::post('events/{event}/void', [OrgTicket::class, 'void'])->middleware('password.recent');
        // Ticket board (organizer + admin via X-Organization-Id).
        Route::get('events/{event}/board', [Board::class, 'index']);
        Route::get('events/{event}/board/{ticket}', [Board::class, 'show']);
        Route::post('events/{event}/board/{ticket}/issue', [Board::class, 'issue'])->middleware('password.recent');
        Route::post('events/{event}/board/{ticket}/holder', [Board::class, 'holder']);
        Route::post('events/{event}/board/{ticket}/suspend', [Board::class, 'suspend'])->middleware('password.recent');
        Route::post('events/{event}/board/{ticket}/unsuspend', [Board::class, 'unsuspend'])->middleware('password.recent');
        Route::post('events/{event}/board/{ticket}/watch', [Board::class, 'watch']);
        Route::post('events/{event}/board-pdf', [Board::class, 'pdfUrl'])->middleware('password.recent');
        Route::get('events/{event}/live', [OrgTicket::class, 'live']);
        Route::get('events/{event}/orders', [OrgTicket::class, 'orders']);
        Route::post('events/{event}/orders/{order}/refund', [OrgTicket::class, 'requestRefund']);
        Route::get('events/{event}/export', [OrgTicket::class, 'export']);
        Route::get('events/{event}/reports', [OrgTicket::class, 'reports']);
    });

    // ---- Platform admin -------------------------------------------------------------------------
    // super_admin: everything. manager: everything except admin accounts, settings and integrations.
    Route::prefix('admin')->middleware(['auth:sanctum', 'account:admin', 'session.timeouts:panel', 'no-store'])->group(function () {
        $all = 'platform';
        $ops = 'platform';
        $fin = 'platform';
        $super = 'platform:super_admin';

        Route::middleware($all)->group(function () {
            Route::get('events', [Admin::class, 'events']);
            Route::get('orders', [Admin::class, 'orders']);
            Route::get('orders/{id}', [Admin::class, 'order']);
            Route::get('tickets/search', [Admin::class, 'searchTickets']);
            Route::get('tickets/{id}', [Admin::class, 'ticketTimeline']);
            Route::get('refunds', [Admin::class, 'refunds']);
            Route::get('settlements', [Admin::class, 'settlements']);
            Route::get('fraud', [Admin::class, 'fraud']);
            Route::get('audit', [Admin::class, 'audit']);
        });
        Route::middleware($ops)->group(function () {
            Route::get('organizations', [Admin::class, 'organizations']);
            Route::post('organizations/{organization}/status', [Admin::class, 'setOrganizationStatus']);
            Route::get('events/changes', [Admin::class, 'eventChanges']);
            Route::post('events/{event}/review', [Admin::class, 'reviewEvent']);
            Route::post('events/{event}/flags', [Admin::class, 'updateEventFlags']);
            Route::post('events/{event}/cancel', [Admin::class, 'cancelEvent'])->middleware('password.recent');
            Route::post('events/{event}/bulk', [Admin::class, 'bulkStatus'])->middleware('password.recent');
            Route::post('orders/{id}/refund', [Admin::class, 'requestRefund']);
            Route::post('orders/{id}/review', [Admin::class, 'resolveReview'])->middleware('password.recent');
            Route::post('flags/{id}/resolve', [Admin::class, 'resolveFlag']);
            Route::get('notifications', [Admin::class, 'notifications']);
            Route::post('notifications/{id}/retry', [Admin::class, 'retryNotification']);
            Route::get('cms/{type}', [Admin::class, 'cmsIndex']);
            Route::post('cms/{type}', [Admin::class, 'cmsSave']);
            Route::put('cms/{type}/{id}', [Admin::class, 'cmsSave']);
            Route::delete('cms/{type}/{id}', [Admin::class, 'cmsDelete']);
            Route::post('upload', [Admin::class, 'uploadImage']);

            // Accounts: {type} = customer | user (organizer side) | admin. Admin accounts: super admin only (checked inside).
            Route::get('users', [Manage::class, 'users']);
            Route::post('users/{type}', [Manage::class, 'storeUser'])->whereIn('type', ['customer', 'user', 'admin']);
            Route::get('users/{type}/{id}', [Manage::class, 'user'])->whereIn('type', ['customer', 'user', 'admin']);
            Route::put('users/{type}/{id}', [Manage::class, 'updateUser'])->whereIn('type', ['customer', 'user', 'admin']);
            Route::post('users/{type}/{id}/password', [Manage::class, 'resetPassword'])->middleware('password.recent')->whereIn('type', ['customer', 'user', 'admin']);
            Route::post('users/{type}/{id}/revoke-sessions', [Manage::class, 'revokeSessions'])->whereIn('type', ['customer', 'user', 'admin']);
            Route::post('users/{type}/{id}/reset-2fa', [Manage::class, 'disableTwoFactor'])->middleware('password.recent')->whereIn('type', ['customer', 'user', 'admin']);
            Route::post('users/{type}/{id}/impersonate', [Manage::class, 'impersonate'])->middleware('password.recent')->whereIn('type', ['customer', 'user']);

            Route::post('organizations', [Manage::class, 'storeOrganization']);
            Route::get('organizations/{organization}', [Manage::class, 'organization']);
            Route::put('organizations/{organization}', [Manage::class, 'updateOrganization']);
            Route::post('organizations/{organization}/logo', [Manage::class, 'organizationLogo']);

            Route::post('bookings', [Manage::class, 'manualBooking'])->middleware('password.recent');
            Route::put('orders/{id}', [Manage::class, 'updateOrder']);
            Route::post('orders/{id}/mark-paid', [Manage::class, 'markPaid'])->middleware('password.recent');
            Route::post('orders/{id}/cancel', [Manage::class, 'cancelOrder']);
            Route::post('orders/{id}/resend', [Manage::class, 'resendOrder']);
            Route::post('tickets/{id}/action', [Manage::class, 'ticketAction'])->middleware('password.recent');
        });
        Route::middleware($super)->group(function () {
            Route::get('settings', [Admin::class, 'settings']);
            Route::put('settings', [Admin::class, 'saveSettings']);
            Route::post('branding/logo', [Manage::class, 'uploadLogo']);
            Route::get('integrations', [Manage::class, 'integrations']);
            Route::put('integrations', [Manage::class, 'saveIntegrations'])->middleware('password.recent');
            Route::post('integrations/test', [Manage::class, 'testIntegration']);
        });
        Route::middleware($fin)->group(function () {
            Route::get('rules', [Admin::class, 'rules']);
            Route::post('rules', [Admin::class, 'storeRule']);
            Route::put('rules/{rule}', [Admin::class, 'updateRule']);
            Route::delete('rules/{rule}', [Admin::class, 'deleteRule']);
            Route::post('rules/preview', [Admin::class, 'previewFee']);
            Route::post('refunds/{refund}/execute', [Admin::class, 'executeRefund'])->middleware('password.recent');
            Route::post('events/{event}/settlement', [Admin::class, 'generateSettlement']);
            Route::post('settlements/{settlement}/approve', [Admin::class, 'approveSettlement']);
            Route::post('settlements/{settlement}/paid', [Admin::class, 'paySettlement'])->middleware('password.recent');
            Route::post('invoices/{invoice}/paid', [Admin::class, 'payInvoice']);
        });
        Route::middleware($super)->group(function () {
            Route::post('tickets/{id}/override', [Admin::class, 'overrideTicket'])->middleware('password.recent');
            Route::post('tickets/{id}/restore', [Admin::class, 'restoreTicket'])->middleware('password.recent');
        });
    });
});
