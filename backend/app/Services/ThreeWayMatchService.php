<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;

/**
 * 3-Way Matching Engine (PO vs Quality-Checked Receipt/BAST vs Vendor Invoice).
 */
class ThreeWayMatchService
{
    public function evaluate(PurchaseOrder $po, GoodsReceipt $receipt, array $billedItems): array
    {
        $po->loadMissing('items');
        $receipt->loadMissing('items');

        $poItemsById = $po->items->keyBy('id');
        $grItemsByPoItemId = $receipt->items->keyBy('purchase_order_item_id');

        $lineChecks = [];
        $hasVariance = false;

        foreach ($billedItems as $billed) {
            $poItemId = (int) $billed['purchase_order_item_id'];
            $billedQty = (float) $billed['billed_qty'];
            $billedPrice = (float) $billed['unit_price'];

            $poItem = $poItemsById->get($poItemId);
            $grItem = $grItemsByPoItemId->get($poItemId);

            $poPrice = $poItem ? (float) $poItem->unit_price : 0.0;
            $poQty = $poItem ? (float) $poItem->quantity : 0.0;
            $acceptedQty = $grItem ? (float) $grItem->accepted_qty : 0.0;

            $qtyMatches = $billedQty <= $acceptedQty && $billedQty > 0;
            $priceMatches = abs($billedPrice - $poPrice) < 0.01;
            $lineMatched = $qtyMatches && $priceMatches;

            if (! $lineMatched) {
                $hasVariance = true;
            }

            $lineChecks[] = [
                'purchase_order_item_id' => $poItemId,
                'item_name' => $poItem?->item_name ?? 'Unknown Item',
                'po_qty' => $poQty,
                'gr_accepted_qty' => $acceptedQty,
                'invoice_billed_qty' => $billedQty,
                'po_unit_price' => $poPrice,
                'invoice_unit_price' => $billedPrice,
                'qty_match' => $qtyMatches,
                'price_match' => $priceMatches,
                'status' => $lineMatched ? 'MATCHED' : 'VARIANCE',
            ];
        }

        return [
            'status' => $hasVariance ? 'VARIANCE_DETECTED' : 'MATCHED',
            'checked_at' => now()->toIso8601String(),
            'po_number' => $po->po_number,
            'receipt_number' => $receipt->receipt_number,
            'bast_number' => $receipt->bast_number,
            'inspection_status' => $receipt->inspection_status,
            'lines' => $lineChecks,
        ];
    }
}
