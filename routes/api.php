<?php

use Illuminate\Support\Facades\Route;

// Auth
Route::post('login', [\App\Http\Controllers\Api\AuthController::class, 'login']);

// Public API (no authentication required)
Route::prefix('public')->group(function () {
    // Room types for public viewing
    Route::get('room-types', [\App\Http\Controllers\Api\RoomTypeController::class, 'index']);

    // Availability search
    Route::get('availability', [\App\Http\Controllers\Api\AvailabilityController::class, 'search']);

    // Customer operations (for booking)
    Route::get('customers/all', [\App\Http\Controllers\Api\CustomerController::class, 'fetchAll']);
    Route::post('customers', [\App\Http\Controllers\Api\CustomerController::class, 'store']);

    // Reservation creation
    Route::post('reservations', [\App\Http\Controllers\Api\ReservationController::class, 'store']);

    // Public hotel settings
    Route::get('settings/hotel', [\App\Http\Controllers\Api\HotelSettingController::class, 'publicShow']);

    Route::post('participate', [\App\Http\Controllers\ContestController::class, 'store']);

    // Guest services (room-service style requests, no login required)
    Route::get('general-services', [\App\Http\Controllers\Api\GeneralServiceController::class, 'publicIndex']);
    Route::get('rooms/occupied', [\App\Http\Controllers\Api\GeneralServiceRequestController::class, 'occupiedRooms']);
    Route::post('general-service-requests', [\App\Http\Controllers\Api\GeneralServiceRequestController::class, 'store']);
});

// Protected API
Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [\App\Http\Controllers\Api\AuthController::class, 'me']);
    Route::post('logout', [\App\Http\Controllers\Api\AuthController::class, 'logout']);

    // Resources
    Route::apiResource('floors', \App\Http\Controllers\Api\FloorController::class);
    Route::apiResource('room-types', \App\Http\Controllers\Api\RoomTypeController::class);
    Route::apiResource('room-statuses', \App\Http\Controllers\Api\RoomStatusController::class);
    Route::get('rooms/all', [\App\Http\Controllers\Api\RoomController::class, 'all']);
    Route::patch('rooms/{room}/status', [\App\Http\Controllers\Api\RoomController::class, 'updateStatus']);
    Route::apiResource('rooms', \App\Http\Controllers\Api\RoomController::class);
    Route::apiResource('reservations', \App\Http\Controllers\Api\ReservationController::class)
        ->middlewareFor(['store', 'update', 'destroy'], 'shift.open');
    Route::get('customers/all', [\App\Http\Controllers\Api\CustomerController::class, 'fetchAll']);
    Route::get('customers/trashed', [\App\Http\Controllers\Api\CustomerController::class, 'trashed']);
    Route::post('customers/{id}/restore', [\App\Http\Controllers\Api\CustomerController::class, 'restore']);
    Route::delete('customers/{id}/force', [\App\Http\Controllers\Api\CustomerController::class, 'forceDestroy']);
    Route::apiResource('customers', \App\Http\Controllers\Api\CustomerController::class);
    Route::apiResource('users', \App\Http\Controllers\Api\UserController::class);
    Route::apiResource('services', \App\Http\Controllers\Api\ServiceController::class);
    Route::apiResource('general-services', \App\Http\Controllers\Api\GeneralServiceController::class)->except(['show']);
    Route::get('reservation-services/{reservationService}/pdf', [\App\Http\Controllers\Api\ReservationServiceController::class, 'exportPdf']);
    Route::apiResource('reservation-services', \App\Http\Controllers\Api\ReservationServiceController::class)
        ->middlewareFor(['store', 'update', 'destroy'], 'shift.open');
    Route::post('reservation-services/{reservationService}/pay', [\App\Http\Controllers\Api\ReservationServiceController::class, 'pay'])
        ->middleware('shift.open');

    // Availability
    Route::get('availability', [\App\Http\Controllers\Api\AvailabilityController::class, 'search']);

    // Reservation workflow
    Route::post('reservations/{reservation}/confirm', [\App\Http\Controllers\Api\ReservationController::class, 'confirm']);
    Route::post('reservations/{reservation}/check-in', [\App\Http\Controllers\Api\ReservationController::class, 'checkIn']);
    Route::post('reservations/{reservation}/check-out', [\App\Http\Controllers\Api\ReservationController::class, 'checkOut'])->middleware('shift.open');
    Route::patch('reservations/{reservation}/key-cards', [\App\Http\Controllers\Api\ReservationController::class, 'updateKeyCards']);
    Route::post('reservations/{reservation}/cancel',[\App\Http\Controllers\Api\ReservationController::class, 'cancel']);
    Route::post('reservations/{reservation}/change-dates', [\App\Http\Controllers\Api\ReservationController::class, 'changeDates'])->middleware('shift.open');
    Route::post('reservations/{reservation}/extend',[\App\Http\Controllers\Api\ReservationController::class, 'extend'])->middleware('shift.open');
    Route::post('reservations/{reservation}/cancel-extension', [\App\Http\Controllers\Api\ReservationController::class, 'cancelExtension'])->middleware('shift.open');
    Route::post('reservations/{reservation}/guests', [\App\Http\Controllers\Api\ReservationGuestController::class, 'store']);
    Route::put('reservations/{reservation}/guests/{guest}', [\App\Http\Controllers\Api\ReservationGuestController::class, 'update']);
    Route::delete('reservations/{reservation}/guests/{guest}', [\App\Http\Controllers\Api\ReservationGuestController::class, 'destroy']);
    Route::post('reservations/{reservation}/guests/{guest}/check-in', [\App\Http\Controllers\Api\ReservationGuestController::class, 'checkIn']);
    Route::post('reservations/{reservation}/guests/{guest}/check-out', [\App\Http\Controllers\Api\ReservationGuestController::class, 'checkOut']);
    Route::post('reservations/{reservation}/transfer-room', [\App\Http\Controllers\Api\ReservationController::class, 'transferRoom'])->middleware('shift.open');
    Route::get('reservations/export/excel', [\App\Http\Controllers\Api\ReservationController::class, 'exportExcel']);
    Route::get('reports/monthly', [\App\Http\Controllers\Api\MonthlyReportController::class, 'show']);
    Route::get('reports/monthly/excel', [\App\Http\Controllers\Api\MonthlyReportController::class, 'export']);
    Route::get('reports/daily/excel', [AppHttpControllersApiDailyReportController::class, 'export']);
    Route::post('reservations/send-checkout-reminders', [\App\Http\Controllers\Api\ReservationController::class, 'sendCheckoutReminders']);
    Route::post('reservations/{reservation}/send-checkout-reminder', [\App\Http\Controllers\Api\ReservationController::class, 'sendCheckoutReminder']);
    Route::get('reservations/today/{type}/pdf', [\App\Http\Controllers\Api\ReservationController::class, 'exportTodayPdf'])
        ->whereIn('type', ['arrivals', 'departures']);
    Route::get('reservations/{reservation}/invoice/pdf', [\App\Http\Controllers\Api\ReservationController::class, 'exportInvoicePdf']);
    Route::get('reservations/{reservation}/status-logs', [\App\Http\Controllers\Api\ReservationController::class, 'statusLogs']);
    Route::get('reservations/{reservation}/extension-invoice/pdf', [\App\Http\Controllers\Api\ReservationController::class, 'exportExtensionInvoicePdf']);

    // Hotel settings
    Route::get('settings/hotel', [\App\Http\Controllers\Api\HotelSettingController::class, 'show']);
    Route::post('settings/hotel', [\App\Http\Controllers\Api\HotelSettingController::class, 'update']);
    Route::delete('settings/hotel/image', [\App\Http\Controllers\Api\HotelSettingController::class, 'deleteImage']);
    Route::get('settings/notifications/status', [\App\Http\Controllers\Api\HotelSettingController::class, 'notificationStatus']);
    Route::get('settings/whatsapp-notification-numbers', [\App\Http\Controllers\Api\WhatsAppNotificationNumberController::class, 'index']);
    Route::post('settings/whatsapp-notification-numbers', [\App\Http\Controllers\Api\WhatsAppNotificationNumberController::class, 'store']);
    Route::delete('settings/whatsapp-notification-numbers/{number}', [\App\Http\Controllers\Api\WhatsAppNotificationNumberController::class, 'destroy']);

    // Payments
    Route::apiResource('payments', \App\Http\Controllers\Api\PaymentController::class);
    Route::get('customers/{customer}/payments', [\App\Http\Controllers\Api\PaymentController::class, 'getCustomerPayments']);
    Route::get('payments/{payment}/invoice/pdf', [\App\Http\Controllers\Api\PaymentController::class, 'exportInvoicePdf']);

    // Transactions
    Route::apiResource('transactions', \App\Http\Controllers\Api\TransactionController::class)
        ->middlewareFor(['store', 'update', 'destroy'], 'shift.open');
    Route::get('customers/{customer}/transactions', [\App\Http\Controllers\Api\TransactionController::class, 'getCustomerTransactions']);
    Route::get('transactions/{transaction}/invoice/pdf', [\App\Http\Controllers\Api\TransactionController::class, 'exportInvoicePdf']);

    // Customer Balance
    Route::get('customers/{customer}/balance', [\App\Http\Controllers\Api\CustomerController::class, 'getBalance']);

    // Customer Ledger
    Route::get('customers/{customer}/ledger', [\App\Http\Controllers\Api\CustomerController::class, 'getLedger']);

    // Customer PDF Export
    Route::get('customers/{customer}/ledger/pdf', [\App\Http\Controllers\Api\CustomerController::class, 'exportLedgerPdf']);

    // Customer Document Management
    Route::post('customers/{customer}/document', [\App\Http\Controllers\Api\CustomerController::class, 'uploadDocument']);
    Route::delete('customers/{customer}/document', [\App\Http\Controllers\Api\CustomerController::class, 'deleteDocument']);
    Route::get('customers/{customer}/document', [\App\Http\Controllers\Api\CustomerController::class, 'downloadDocument']);

    // Customer documents (multiple per customer)
    Route::get('customers/{customer}/documents', [\App\Http\Controllers\Api\CustomerController::class, 'listDocuments']);
    Route::post('customers/{customer}/documents', [\App\Http\Controllers\Api\CustomerController::class, 'storeDocuments']);
    Route::get('customers/{customer}/documents/{document}/file', [\App\Http\Controllers\Api\CustomerController::class, 'showDocument']);
    Route::delete('customers/{customer}/documents/{document}', [\App\Http\Controllers\Api\CustomerController::class, 'destroyDocument']);

    // Costs (expenses)
    Route::get('costs/export/excel', [\App\Http\Controllers\Api\CostController::class, 'exportExcel']);
    Route::apiResource('costs', \App\Http\Controllers\Api\CostController::class)
        ->middlewareFor(['store', 'update', 'destroy'], 'shift.open');

    // Cost Categories
    Route::apiResource('cost-categories', \App\Http\Controllers\Api\CostCategoryController::class);

    // Inventory Categories (must come before inventory routes to avoid route conflicts)
    Route::apiResource('inventory-categories', \App\Http\Controllers\Api\InventoryCategoryController::class);
    Route::get('inventory/categories', [\App\Http\Controllers\Api\InventoryCategoryController::class, 'index']);

    // Inventory
    Route::get('inventory/low-stock', [\App\Http\Controllers\Api\InventoryController::class, 'lowStock']);
    Route::get('inventory/{inventory}/history', [\App\Http\Controllers\Api\InventoryController::class, 'history']);
    Route::post('inventory/{inventory}/update-stock', [\App\Http\Controllers\Api\InventoryController::class, 'updateStock']);
    Route::apiResource('inventory', \App\Http\Controllers\Api\InventoryController::class);

    // Inventory Orders
    Route::post('inventory-orders/{inventoryOrder}/approve', [\App\Http\Controllers\Api\InventoryOrderController::class, 'approve']);
    Route::get('inventory-orders/{inventoryOrder}/pdf', [\App\Http\Controllers\Api\InventoryOrderController::class, 'exportPdf']);
    Route::apiResource('inventory-orders', \App\Http\Controllers\Api\InventoryOrderController::class);

    // Inventory Receipts (must come before inventory routes to avoid route conflicts)
    Route::get('inventory-receipts/{inventoryReceipt}/pdf', [\App\Http\Controllers\Api\InventoryReceiptController::class, 'exportPdf']);
    Route::apiResource('inventory-receipts', \App\Http\Controllers\Api\InventoryReceiptController::class);

    // Cleaning Notifications
    Route::get('cleaning-notifications', [\App\Http\Controllers\Api\CleaningNotificationController::class, 'index']);
    Route::get('cleaning-notifications/count', [\App\Http\Controllers\Api\CleaningNotificationController::class, 'count']);
    Route::get('cleaning-notifications/{cleaningNotification}', [\App\Http\Controllers\Api\CleaningNotificationController::class, 'show']);
    Route::post('cleaning-notifications/{cleaningNotification}/complete', [\App\Http\Controllers\Api\CleaningNotificationController::class, 'complete']);
    Route::post('cleaning-notifications/{cleaningNotification}/dismiss', [\App\Http\Controllers\Api\CleaningNotificationController::class, 'dismiss']);

    // Cleaning staff, cleaning log (who cleaned which room, supervisor rating) and
    // the cleaning supervisor's available-rooms message
    Route::apiResource('cleaning-staff', \App\Http\Controllers\Api\CleaningStaffController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['cleaning-staff' => 'cleaningStaff']);
    Route::get('cleaning-records/summary', [\App\Http\Controllers\Api\CleaningRecordController::class, 'summary']);
    Route::get('cleaning-records/available-rooms', [\App\Http\Controllers\Api\CleaningRecordController::class, 'availableRooms']);
    Route::post('cleaning-records/send-available-rooms', [\App\Http\Controllers\Api\CleaningRecordController::class, 'sendAvailableRooms']);
    Route::get('cleaning-records', [\App\Http\Controllers\Api\CleaningRecordController::class, 'index']);
    Route::post('cleaning-records', [\App\Http\Controllers\Api\CleaningRecordController::class, 'store']);
    Route::put('cleaning-records/{cleaningRecord}/ratings', [\App\Http\Controllers\Api\CleaningRecordController::class, 'rate']);

    // Contest Participants
    Route::get('contest-participants', [\App\Http\Controllers\ContestController::class, 'index']);
    Route::post('contest-draw', [\App\Http\Controllers\ContestController::class, 'draw']);

    // Shifts
    Route::get('shifts/current', [\App\Http\Controllers\Api\ShiftController::class, 'current']);
    Route::post('shifts/open', [\App\Http\Controllers\Api\ShiftController::class, 'open']);
    Route::post('shifts/{shift}/close', [\App\Http\Controllers\Api\ShiftController::class, 'close']);
    Route::get('shifts/{shift}/pdf', [\App\Http\Controllers\Api\ShiftController::class, 'exportPdf']);
    Route::get('shifts', [\App\Http\Controllers\Api\ShiftController::class, 'index']);
    Route::get('shifts/{shift}', [\App\Http\Controllers\Api\ShiftController::class, 'show']);

    // Accounting
    Route::get('accounting/summary', [\App\Http\Controllers\Api\AccountingController::class, 'getSummary']);
    Route::get('accounting/transactions', [\App\Http\Controllers\Api\AccountingController::class, 'getTransactions']);
    Route::get('accounting/customer-balances', [\App\Http\Controllers\Api\AccountingController::class, 'getCustomerBalances']);
    Route::get('accounting/monthly-report', [\App\Http\Controllers\Api\AccountingController::class, 'getMonthlyReport']);
    Route::get('accounting/report/pdf', [\App\Http\Controllers\Api\AccountingController::class, 'exportReportPdf']);
    Route::get('accounting/monthly-report/pdf', [\App\Http\Controllers\Api\AccountingController::class, 'exportMonthlyReportPdf']);
    Route::get('accounting/net-breakdown/pdf', [\App\Http\Controllers\Api\AccountingController::class, 'exportNetBreakdownPdf']);
    Route::get('accounting/report/excel', [\App\Http\Controllers\Api\AccountingController::class, 'exportReportExcel']);
});
