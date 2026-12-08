<?php

use App\Http\Controllers\Api\AdminInventoryController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\CategoriesController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PayMongoController;
use App\Http\Controllers\Api\PayMongoWebhookController;
use App\Http\Controllers\Api\PersonalEmailController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\FavoritesController;
use App\Http\Controllers\Api\FcmDeviceTokenController;
use App\Http\Controllers\Api\ItemsController;
use App\Http\Controllers\Api\MessagesController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StudentManagementController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// PayMongo Webhook (Public)
Route::post('/paymongo/webhook', [PayMongoWebhookController::class, 'handleWebhook']);

// Google is a way to sign in, not a way past the school's checks: registering
// still needs the verification document, so it has its own route.
Route::post('/auth/google', [GoogleAuthController::class, 'login']);
Route::post('/auth/google/register', [GoogleAuthController::class, 'register']);

// Proving a school email address. This is what replaced the uploaded student
// ID: only a student holds one of these addresses, and only its holder can read
// what is sent to it.
Route::post('/auth/verify-email', [AuthController::class, 'verifyEmail']);
Route::post('/auth/resend-code', [AuthController::class, 'resendCode']);

// Forgotten passwords, by emailed code.
Route::post('/auth/forgot-password', [PasswordResetController::class, 'request']);
Route::post('/auth/reset-password', [PasswordResetController::class, 'reset']);

// Public categories routes (can view categories without auth)
Route::get('/categories', [CategoriesController::class, 'getAllCategories']);
Route::get('/categories/{category_id}', [CategoriesController::class, 'getCategoryById']);

// When the store is open. The meet-up picker is drawn from it.
Route::get('/store/hours', [StoreController::class, 'hours']);

// Verified buyer reviews for completed transactions (public so prospective buyers can read them).
Route::get('/reviews', [ReviewController::class, 'index']);

// Public items routes (can view items without auth, but supports optional Sanctum auth)
Route::get('/items', [ItemsController::class, 'getAllItems']);
// A student's own listing history, every status. Declared before the wildcard
// below so "mine" is never read as an item id.
Route::get('/items/mine', [ItemsController::class, 'myItems'])->middleware('auth:sanctum');
Route::get('/items/{item_id}', [ItemsController::class, 'getItemDetails']);

// Protected routes (require authentication)
Route::middleware('auth:sanctum')->group(function () {
    // Auth routes
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/device-tokens', [FcmDeviceTokenController::class, 'store']);
    Route::delete('/device-tokens', [FcmDeviceTokenController::class, 'destroy']);

    Route::get('/notifications/chat', [\App\Http\Controllers\Api\ChatNotificationsController::class, 'index']);

    // Profile routes
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/profile/picture', [AuthController::class, 'updateProfilePicture']);
    Route::get('/wallet', [AuthController::class, 'getWalletBalance']);

    // Messages routes
    Route::prefix('messages')->group(function () {
        Route::post('/{item_id}', [MessagesController::class, 'sendMessage']);
        Route::get('/{item_id}', [MessagesController::class, 'getMessagesByItem']);
        Route::delete('/{message_id}', [MessagesController::class, 'deleteMessage']);
        Route::post('/{message_id}/read', [MessagesController::class, 'markRead']);
    });

    // Conversations routes
    Route::prefix('conversations')->group(function () {
        Route::get('/', [MessagesController::class, 'getConversations']);
        Route::get('/{user_id}', [MessagesController::class, 'getConversationWithUser']);
        // Per-person housekeeping of one thread: name, pin, archive, clear.
        Route::patch('/{item_id}/{user_id}', [MessagesController::class, 'updateConversation']);
        Route::delete('/{item_id}/{user_id}', [MessagesController::class, 'clearConversation']);
    });

    // Protected items routes (student seller)
    Route::prefix('items')->group(function () {
        Route::post('/', [ItemsController::class, 'createItem']);
        Route::put('/{item_id}', [ItemsController::class, 'updateItem']);
        Route::delete('/{item_id}', [ItemsController::class, 'deleteItem']);
    });

    // Favorites routes
    Route::prefix('favorites')->group(function () {
        Route::post('/', [FavoritesController::class, 'addFavorite']);
        Route::get('/', [FavoritesController::class, 'getFavorites']);
        Route::delete('/{item_id}', [FavoritesController::class, 'removeFavorite']);
        Route::get('/{item_id}/check', [FavoritesController::class, 'checkFavorite']);
    });

    /*
     * Buyer checkout.
     *
     * `quote` returns the server's own breakdown so the confirmation screen
     * cannot disagree with what is actually charged.
     */
    Route::prefix('checkout')->group(function () {
        Route::get('/quote', [CheckoutController::class, 'quote']);
        Route::get('/payment-details', [CheckoutController::class, 'paymentDetails']);
        Route::post('/', [CheckoutController::class, 'store']);
        Route::post('/{transaction_id}/payment-proof', [CheckoutController::class, 'uploadPaymentProof']);
        Route::post('/{transaction_id}/payment-method', [CheckoutController::class, 'changePaymentMethod']);
        Route::post('/{transaction_id}/cancel', [CheckoutController::class, 'cancel']);
    });

    // PayMongo Sandbox Checkout Session Creation
    Route::post('/paymongo/checkout', [PayMongoController::class, 'createCheckoutSession']);

    // The address a student keeps after graduating. Proven by a code before it
    // counts, and proven again on every change - otherwise anyone holding an
    // open session could point the recovery address at themselves.
    // Changing the password of the account you are signed in as.
    Route::get('/account/password', [\App\Http\Controllers\Api\AccountPasswordController::class, 'show']);
    Route::post('/account/password', [\App\Http\Controllers\Api\AccountPasswordController::class, 'update']);

    Route::prefix('account/personal-email')->group(function () {
        Route::post('/', [PersonalEmailController::class, 'request']);
        Route::get('/status', [PersonalEmailController::class, 'status']);
        Route::post('/verify', [PersonalEmailController::class, 'verify']);
        Route::post('/password', [PersonalEmailController::class, 'password']);
        Route::post('/confirm', [PersonalEmailController::class, 'confirm']);
        Route::delete('/', [PersonalEmailController::class, 'destroy']);
    });

    // Transactions routes
    Route::prefix('transactions')->group(function () {
        // Superseded by POST /api/checkout; kept for older app builds.
        Route::post('/', [TransactionController::class, 'createTransaction']);
        Route::get('/', [TransactionController::class, 'getUserTransactions']);
        Route::get('/{transaction_id}/receipt', [TransactionController::class, 'getReceipt']);
        Route::post('/{transaction_id}/review', [ReviewController::class, 'store']);
        Route::put('/{transaction_id}/pickup-schedule', [TransactionController::class, 'setPickupSchedule']);
    });

    // Points routes
    Route::prefix('points')->group(function () {
        Route::get('/history', [TransactionController::class, 'getPointHistory']);
        Route::get('/given', [TransactionController::class, 'getPointsGiven'])->middleware('admin');
        Route::get('/received', [TransactionController::class, 'getPointsReceived'])->middleware('admin');
    });

    /*
     * Admin-only.
     *
     * Setting the acquisition price, verifying turnover, setting the public
     * price, publishing, verifying payments and completing or cancelling
     * transactions are all gated here by role, read from the token.
     */
    Route::middleware('admin')->group(function () {
        Route::post('/paymongo/webhook/setup', [PayMongoWebhookController::class, 'setupWebhook']);
        Route::get('/admin/settings/store-hours', [\App\Http\Controllers\Api\StoreHoursSettingsController::class, 'show']);
        Route::put('/admin/settings/store-hours', [\App\Http\Controllers\Api\StoreHoursSettingsController::class, 'update']);
        Route::get('/admin/settings/gcash', [\App\Http\Controllers\Api\PaymentSettingsController::class, 'show']);
        Route::post('/admin/settings/gcash', [\App\Http\Controllers\Api\PaymentSettingsController::class, 'update']);

        // Student management
        Route::prefix('admin/students')->group(function () {
            Route::get('/', [StudentManagementController::class, 'getAllStudents']);
            Route::get('/pending', [StudentManagementController::class, 'getPendingStudents']);
            Route::put('/{user_id}/approve', [StudentManagementController::class, 'approveStudent']);
            Route::put('/{user_id}/decline', [StudentManagementController::class, 'declineStudent']);
            Route::put('/{user_id}/block', [StudentManagementController::class, 'blockStudent']);
            Route::put('/{user_id}/unblock', [StudentManagementController::class, 'unblockStudent']);
            Route::get('/{user_id}', [StudentManagementController::class, 'getStudentDetails']);
        });

        Route::get('/admin/dashboard', [AuthController::class, 'getDashboardStats']);

        /*
         * Inventory and offers.
         *
         * The literal segments are declared before `{item_id}` so they are not
         * swallowed by the wildcard.
         */
        Route::prefix('admin/items')->group(function () {
            Route::get('/', [AdminInventoryController::class, 'index']);
            Route::get('/pending', [AdminInventoryController::class, 'pending']);
            Route::get('/scan', [AdminInventoryController::class, 'scan']);

            Route::post('/{item_id}/acquisition-price', [AdminInventoryController::class, 'setAcquisitionPrice']);
            Route::post('/{item_id}/meetup', [AdminInventoryController::class, 'setMeetupSchedule']);
            Route::post('/{item_id}/verify-turnover', [AdminInventoryController::class, 'verifyTurnover']);
            Route::post('/{item_id}/seller-payout', [AdminInventoryController::class, 'recordSellerPayout']);
            Route::get('/{item_id}/publish-preview', [AdminInventoryController::class, 'publishPreview']);
            Route::post('/{item_id}/publish', [AdminInventoryController::class, 'publish']);
            Route::post('/{item_id}/unpublish', [AdminInventoryController::class, 'unpublish']);
            Route::post('/{item_id}/reject', [AdminInventoryController::class, 'reject']);

            // Ofelia's own photos, while the item is still off the catalog.
            Route::get('/{item_id}/photos', [AdminInventoryController::class, 'photos']);
            Route::post('/{item_id}/photos', [AdminInventoryController::class, 'addPhotos']);
            Route::delete('/{item_id}/photos/{photo_id}', [AdminInventoryController::class, 'deletePhoto']);

            Route::put('/{item_id}', [AdminInventoryController::class, 'update']);

            // Deleting an offer outright. Admin only, and refused once the
            // store has taken the item in.
            Route::delete('/{item_id}', [AdminInventoryController::class, 'destroy']);
        });

        // Transaction management
        Route::prefix('admin/transactions')->group(function () {
            Route::get('/', [TransactionController::class, 'getAllTransactions']);
            Route::get('/cash', [TransactionController::class, 'getCashTransactions']);
            Route::get('/trade', [TransactionController::class, 'getTradeTransactions']);
            Route::get('/profit-summary', [TransactionController::class, 'getProfitSummary']);
            Route::post('/expire-abandoned', [TransactionController::class, 'expireAbandoned']);
            // The literal segment must precede the wildcard below.
            Route::get('/scan', [TransactionController::class, 'scan']);

            Route::get('/{transaction_id}', [TransactionController::class, 'getTransaction']);
            Route::post('/{transaction_id}/verify-payment', [TransactionController::class, 'verifyPayment']);
            Route::post('/{transaction_id}/approve-order', [TransactionController::class, 'approveOrder']);
            Route::post('/{transaction_id}/reject-payment', [TransactionController::class, 'rejectPayment']);
            Route::post('/{transaction_id}/ready-for-pickup', [TransactionController::class, 'markReadyForPickup']);
            Route::post('/{transaction_id}/complete', [TransactionController::class, 'complete']);
            Route::match(['put', 'post'], '/{transaction_id}/pickup-schedule', [TransactionController::class, 'setPickupSchedule']);
            Route::post('/{transaction_id}/forfeit', [TransactionController::class, 'forfeitOverdue']);
            Route::post('/{transaction_id}/cancel', [TransactionController::class, 'cancel']);
            Route::post('/{transaction_id}/refund', [TransactionController::class, 'processRefund']);
            Route::put('/{transaction_id}', [TransactionController::class, 'updateTransactionStatus']);
        });

        // What has been happening in the store, assembled from the rows that
        // already record it. Both the app and the website read this one feed.
        Route::get('admin/activity', [ActivityController::class, 'index']);

        // Category management. Reading them is public (both apps need the
        // picker); changing them is Admin's alone.
        Route::prefix('admin/categories')->group(function () {
            Route::post('/', [CategoriesController::class, 'store']);
            Route::put('/{category_id}', [CategoriesController::class, 'update']);
            Route::delete('/{category_id}', [CategoriesController::class, 'destroy']);
        });

        Route::prefix('admin')->group(function () {
            // Manual point adjustment. This is no longer a seller payout -
            // sellers are paid cash via admin/items/{item}/seller-payout.
            Route::post('/send-points', [TransactionController::class, 'sendPoints']);
            Route::get('/item/{item_id}/points-status', [TransactionController::class, 'checkItemPointsStatus']);
            Route::post('/mark-as-sold', [TransactionController::class, 'markAsSold']);
            Route::post('/mark-as-reserved', [TransactionController::class, 'markAsReserved']);
        });

        // Reports / analytics
        Route::prefix('admin/reports')->group(function () {
            Route::get('/sales', [TransactionController::class, 'getSalesReport']);
            Route::get('/profit', [TransactionController::class, 'getProfitReport']);
            Route::get('/categories', [TransactionController::class, 'getCategoryReport']);
            Route::get('/users', [TransactionController::class, 'getUserReport']);
        });
    });
});
