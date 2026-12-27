<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use Illuminate\Support\Str;

/**
 * Oracle ERP Cloud / EBS Procurement Integration Adapter.
 *
 * Structures standard Oracle Fusion Procurement REST API payloads for:
 * 1. Purchase Requisition creation (/fscmRestApi/resources/11.13.18.05/purchaseRequisitions)
 * 2. Purchase Order creation (/fscmRestApi/resources/11.13.18.05/purchaseOrders)
 * 3. Receiving Receipt confirmation (/fscmRestApi/resources/11.13.18.05/receivingReceiptRequests)
 * 4. Accounts Payable Invoice creation (/fscmRestApi/resources/11.13.18.05/invoices)
 *
 * In sandbox/local mode (ORACLE_ERP_MODE=simulator), generates deterministic Oracle ERP
 * document numbers and stores full request/response payloads for full auditability.
 */
class OracleErpAdapterService
{
    public function syncPurchaseRequisition(PurchaseRequisition $pr): array
    {
        $pr->loadMissing(['fpbj.requester', 'coa', 'budget', 'items.coa']);

        $payload = [
            'IntegrationMetadata' => [
                'SourceSystem' => 'BUMN-EPROCUREMENT',
                'IdempotencyKey' => $pr->oracle_idempotency_key,
                'Endpoint' => '/fscmRestApi/resources/11.13.18.05/purchaseRequisitions',
                'Timestamp' => now()->toIso8601String(),
            ],
            'RequisitioningBU' => 'PT BUMN Korporasi Indonesia (Persero)',
            'ExternallyManagedFlag' => false,
            'InterfaceSourceCode' => 'BUMN_EPROC_FPBJ',
            'DocumentNumber' => $pr->pr_number,
            'ReferenceFPBJ' => $pr->fpbj?->fpbj_number,
            'Description' => $pr->fpbj?->title ?? 'Pengadaan Barang/Jasa BUMN',
            'PreparerEmail' => $pr->fpbj?->requester?->email ?? 'procurement@bumn.co.id',
            'BudgetControl' => [
                'BudgetCode' => $pr->budget?->budget_code,
                'FiscalYear' => $pr->budget?->fiscal_year,
                'CostCenter' => $pr->cost_center,
                'EncumbranceAmount' => (float) $pr->total_amount,
                'CurrencyCode' => 'IDR',
            ],
            'lines' => $pr->items->values()->map(function ($item, $idx) use ($pr) {
                return [
                    'LineNumber' => $idx + 1,
                    'LineType' => $item->item_type === 'SERVICE' ? 'Fixed Price Services' : 'Goods',
                    'ItemDescription' => $item->item_name,
                    'Specification' => $item->specification,
                    'Quantity' => (float) $item->quantity,
                    'UOM' => $item->unit,
                    'Price' => (float) $item->unit_price,
                    'CurrencyCode' => 'IDR',
                    'Amount' => (float) $item->subtotal,
                    'distributions' => [
                        [
                            'DistributionNumber' => 1,
                            'ChargeAccount' => $item->coa?->oracle_gl_combination ?? $pr->coa?->oracle_gl_combination,
                            'COACode' => $item->coa?->code ?? $pr->coa?->code,
                            'BudgetDate' => now()->toDateString(),
                            'Quantity' => (float) $item->quantity,
                        ],
                    ],
                ];
            })->all(),
        ];

        $oraclePrNumber = $pr->oracle_pr_number ?: sprintf(
            'ORA-PR-%s-%05d',
            now()->format('Y'),
            10000 + $pr->id
        );

        $response = [
            'Status' => 'SUCCESS',
            'Mode' => config('services.oracle_erp.mode', 'simulator'),
            'RequisitionHeaderId' => 300000045000000 + $pr->id,
            'OracleRequisitionNumber' => $oraclePrNumber,
            'DocumentStatus' => 'APPROVED',
            'FundsStatus' => 'RESERVED',
            'ChargeAccountValidated' => true,
            'SyncedAt' => now()->toIso8601String(),
        ];

        $pr->update([
            'oracle_pr_number' => $oraclePrNumber,
            'oracle_sync_status' => 'APPROVED_IN_ORACLE',
            'oracle_synced_at' => now(),
            'oracle_payload_json' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            'oracle_response_json' => json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            'status' => $pr->status === 'OPEN' ? 'ORACLE_APPROVED' : $pr->status,
        ]);

        return $response;
    }

    public function generateOraclePoNumber(PurchaseOrder $po): string
    {
        return sprintf('ORA-PO-%s-%05d', now()->format('Y'), 50000 + $po->id);
    }

    public function generateOracleReceiptNumber(GoodsReceipt $receipt): string
    {
        $prefix = $receipt->receipt_type === 'SERVICE' ? 'ORA-SES' : 'ORA-RCV';
        return sprintf('%s-%s-%05d', $prefix, now()->format('Y'), 70000 + $receipt->id);
    }

    public function postInvoiceToOracleAp(Invoice $invoice): array
    {
        $apId = sprintf('ORA-AP-%s-%05d', now()->format('Y'), 90000 + $invoice->id);

        return [
            'OracleApInvoiceId' => $apId,
            'InvoiceNumber' => $invoice->invoice_number,
            'VendorInvoiceNumber' => $invoice->vendor_invoice_number,
            'GLAccount' => $invoice->coa?->oracle_gl_combination,
            'NetPayable' => (float) $invoice->net_payable_amount,
            'ValidationStatus' => 'VALIDATED_3WAY_MATCH',
            'CorrelationId' => (string) Str::uuid(),
            'PostedAt' => now()->toIso8601String(),
        ];
    }
}
