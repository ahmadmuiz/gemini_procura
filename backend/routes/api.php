<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FpbjController;
use App\Http\Controllers\Api\V1\GoodsReceiptController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\PurchaseRequisitionController;
use App\Http\Controllers\Api\V1\RfqController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public health & rate-limited authentication (OWASP A07)
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'service' => 'BUMN e-Procurement API',
        'database' => 'sqlite',
        'timestamp' => now()->toIso8601String(),
    ]));

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Authenticated API routes (Sanctum Bearer Token)
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

        // Executive Dashboard
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // Master Data (Read for all authenticated; Write restricted by RBAC)
        Route::get('/master/coas', [MasterDataController::class, 'coas']);
        Route::get('/master/budgets', [MasterDataController::class, 'budgets']);
        Route::get('/master/vendors', [MasterDataController::class, 'vendors']);
        Route::get('/master/catalog-items', [MasterDataController::class, 'catalogItems']);
        Route::get('/master/users', [MasterDataController::class, 'users']);

        Route::middleware('role:admin,finance')->group(function () {
            Route::post('/master/coas', [MasterDataController::class, 'storeCoa']);
            Route::post('/master/budgets', [MasterDataController::class, 'storeBudget']);
        });
        Route::middleware('role:admin,procurement')->group(function () {
            Route::post('/master/vendors', [MasterDataController::class, 'storeVendor']);
            Route::post('/master/catalog-items', [MasterDataController::class, 'storeCatalogItem']);
        });

        // 1. RFQ & Estimasi HPS
        Route::get('/rfqs', [RfqController::class, 'index']);
        Route::get('/rfqs/{rfq}', [RfqController::class, 'show']);
        Route::post('/rfqs', [RfqController::class, 'store'])->middleware('role:admin,requester,procurement');
        Route::post('/rfqs/{rfq}/quotations', [RfqController::class, 'addQuotation'])->middleware('role:admin,procurement');
        Route::post('/rfqs/{rfq}/award', [RfqController::class, 'award'])->middleware('role:admin,procurement,approver');

        // 2. FPBJ (Formulir Permintaan Barang dan Jasa) + COA & Budget Check
        Route::get('/fpbjs', [FpbjController::class, 'index']);
        Route::get('/fpbjs/{fpbj}', [FpbjController::class, 'show']);
        Route::post('/fpbjs', [FpbjController::class, 'store'])->middleware('role:admin,requester,procurement');
        Route::post('/fpbjs/{fpbj}/approve', [FpbjController::class, 'approve'])->middleware('role:admin,approver');
        Route::post('/fpbjs/{fpbj}/reject', [FpbjController::class, 'reject'])->middleware('role:admin,approver');

        // 3. Purchase Requisition (Oracle ERP Integration)
        Route::get('/purchase-requisitions', [PurchaseRequisitionController::class, 'index']);
        Route::get('/purchase-requisitions/{purchaseRequisition}', [PurchaseRequisitionController::class, 'show']);
        Route::post('/purchase-requisitions/{purchaseRequisition}/resync-oracle', [PurchaseRequisitionController::class, 'resyncOracle'])
            ->middleware('role:admin,procurement,approver');

        // 4. Purchase Order & Kontrak / SPK
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index']);
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
        Route::post('/purchase-orders/from-pr', [PurchaseOrderController::class, 'storeFromPr'])->middleware('role:admin,procurement');
        Route::post('/purchase-orders/{purchaseOrder}/issue', [PurchaseOrderController::class, 'issue'])->middleware('role:admin,procurement,approver');

        // 5. Receiving (Barang & Jasa) + Check Terima Barang (QC / BAST)
        Route::get('/goods-receipts', [GoodsReceiptController::class, 'index']);
        Route::get('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show']);
        Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('role:admin,warehouse,procurement,requester');
        Route::post('/goods-receipts/{goodsReceipt}/inspect', [GoodsReceiptController::class, 'inspect'])->middleware('role:admin,warehouse,approver');

        // 6. Invoice & 3-Way Matching -> Oracle AP
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::post('/invoices/from-receipt', [InvoiceController::class, 'storeFromReceipt'])->middleware('role:admin,finance,procurement');
        Route::post('/invoices/{invoice}/verify-post', [InvoiceController::class, 'verifyAndPost'])->middleware('role:admin,finance');
        Route::post('/invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->middleware('role:admin,finance');

        // 7. Immutable Security & Compliance Audit Trail
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
    });
});
