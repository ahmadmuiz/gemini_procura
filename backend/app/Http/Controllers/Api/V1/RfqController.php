<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Rfq;
use App\Models\RfqQuotation;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RfqController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): JsonResponse
    {
        $rfqs = Rfq::with(['items', 'quotations.vendor', 'selectedVendor', 'creator:id,name,department', 'fpbj:id,rfq_id,fpbj_number,status'])
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $rfqs]);
    }

    public function show(Rfq $rfq): JsonResponse
    {
        $rfq->load(['items.catalogItem', 'quotations.vendor', 'selectedVendor', 'creator:id,name,email,department', 'fpbj']);

        return response()->json(['data' => $rfq]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:220'],
            'procurement_type' => ['required', 'in:GOODS,SERVICE,MIXED'],
            'procurement_method' => ['required', 'in:TENDER_TERBUKA,SELEKSI_TERBATAS,PENUNJUKAN_LANGSUNG,PENGADAAN_LANGSUNG'],
            'department' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'hps_basis' => ['required', 'string', 'max:240'],
            'submission_deadline' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_item_id' => ['nullable', 'exists:catalog_items,id'],
            'items.*.item_type' => ['required', 'in:GOODS,SERVICE'],
            'items.*.item_name' => ['required', 'string', 'max:220'],
            'items.*.specification' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:32'],
            'items.*.hps_unit_price' => ['required', 'numeric', 'gt:0'],
        ]);

        $rfq = DB::transaction(function () use ($data, $request) {
            $nextSeq = (Rfq::max('id') ?? 0) + 1;
            $rfqNumber = sprintf('RFQ/%s/%04d', now()->format('Y'), $nextSeq);

            $hpsSubtotal = 0.0;
            $preparedItems = [];
            foreach ($data['items'] as $item) {
                $subtotal = round((float) $item['quantity'] * (float) $item['hps_unit_price'], 2);
                $hpsSubtotal += $subtotal;
                $preparedItems[] = [
                    'catalog_item_id' => $item['catalog_item_id'] ?? null,
                    'item_type' => $item['item_type'],
                    'item_name' => $item['item_name'],
                    'specification' => $item['specification'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'],
                    'hps_unit_price' => $item['hps_unit_price'],
                    'hps_subtotal' => $subtotal,
                ];
            }

            $hpsPpn = round($hpsSubtotal * 0.11, 2);
            $hpsGrandTotal = round($hpsSubtotal + $hpsPpn, 2);

            $rfq = Rfq::create([
                'rfq_number' => $rfqNumber,
                'title' => $data['title'],
                'procurement_type' => $data['procurement_type'],
                'procurement_method' => $data['procurement_method'],
                'department' => $data['department'],
                'description' => $data['description'] ?? null,
                'hps_total' => $hpsSubtotal,
                'hps_ppn' => $hpsPpn,
                'hps_grand_total' => $hpsGrandTotal,
                'hps_basis' => $data['hps_basis'],
                'submission_deadline' => $data['submission_deadline'],
                'status' => 'PUBLISHED',
                'created_by' => $request->user()->id,
            ]);

            $rfq->items()->createMany($preparedItems);

            return $rfq;
        });

        $this->audit->log(
            eventType: 'RFQ_CREATED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'Rfq',
            entityId: $rfq->id,
            entityNumber: $rfq->rfq_number,
            metadata: ['hps_grand_total' => (float) $rfq->hps_grand_total, 'item_count' => $rfq->items()->count()],
            request: $request,
        );

        return response()->json([
            'data' => $rfq->load(['items', 'quotations.vendor', 'creator:id,name,department']),
        ], 201);
    }

    public function addQuotation(Request $request, Rfq $rfq): JsonResponse
    {
        if (! in_array($rfq->status, ['DRAFT', 'PUBLISHED', 'EVALUATION'], true)) {
            return response()->json([
                'message' => 'RFQ ini tidak dapat menerima penawaran baru (status: '.$rfq->status.').',
            ], 422);
        }

        $data = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'quotation_number' => ['required', 'string', 'max:64'],
            'quoted_amount' => ['required', 'numeric', 'gt:0'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:365'],
            'validity_days' => ['nullable', 'integer', 'min:7', 'max:180'],
            'technical_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'commercial_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $quotedAmount = round((float) $data['quoted_amount'], 2);
        $quotedPpn = round($quotedAmount * 0.11, 2);
        $quotedGrandTotal = round($quotedAmount + $quotedPpn, 2);
        $exceedsHps = $quotedAmount > (float) $rfq->hps_total;

        $commercialScore = $data['commercial_score'] ?? (
            $exceedsHps
                ? 50.00
                : min(100, round(((float) $rfq->hps_total / max(1, $quotedAmount)) * 85, 2))
        );

        $quotation = $rfq->quotations()->create([
            'vendor_id' => $data['vendor_id'],
            'quotation_number' => $data['quotation_number'],
            'quoted_amount' => $quotedAmount,
            'quoted_ppn' => $quotedPpn,
            'quoted_grand_total' => $quotedGrandTotal,
            'delivery_days' => $data['delivery_days'],
            'validity_days' => $data['validity_days'] ?? 30,
            'technical_score' => $data['technical_score'],
            'commercial_score' => $commercialScore,
            'exceeds_hps' => $exceedsHps,
            'notes' => $data['notes'] ?? null,
            'status' => $exceedsHps ? 'REJECTED' : 'SUBMITTED',
            'submitted_at' => now(),
        ]);

        if ($rfq->status === 'PUBLISHED') {
            $rfq->update(['status' => 'EVALUATION']);
        }

        $this->audit->log(
            eventType: 'RFQ_QUOTATION_RECORDED',
            severity: $exceedsHps ? 'WARNING' : 'INFO',
            user: $request->user(),
            entityType: 'Rfq',
            entityId: $rfq->id,
            entityNumber: $rfq->rfq_number,
            metadata: [
                'quotation_number' => $quotation->quotation_number,
                'vendor_id' => $quotation->vendor_id,
                'quoted_amount' => $quotedAmount,
                'hps_total' => (float) $rfq->hps_total,
                'exceeds_hps' => $exceedsHps,
            ],
            request: $request,
        );

        return response()->json([
            'data' => $quotation->load('vendor'),
            'warning' => $exceedsHps ? 'Penawaran melebihi HPS (Harga Perkiraan Sendiri) dan ditandai otomatis sebagai REJECTED sesuai ketentuan pengadaan BUMN.' : null,
        ], 201);
    }

    public function award(Request $request, Rfq $rfq): JsonResponse
    {
        $data = $request->validate([
            'quotation_id' => ['required', 'exists:rfq_quotations,id'],
        ]);

        /** @var RfqQuotation $quotation */
        $quotation = $rfq->quotations()->where('id', $data['quotation_id'])->firstOrFail();

        if ($quotation->exceeds_hps) {
            return response()->json([
                'message' => 'Gagal menetapkan pemenang: Nilai penawaran vendor melebihi Estimasi HPS.',
                'code' => 'QUOTATION_EXCEEDS_HPS',
            ], 422);
        }

        DB::transaction(function () use ($rfq, $quotation) {
            $rfq->quotations()->where('id', '!=', $quotation->id)->update(['status' => 'REJECTED']);
            $quotation->update(['status' => 'WINNER']);
            $rfq->update([
                'status' => 'AWARDED',
                'selected_vendor_id' => $quotation->vendor_id,
                'selected_quotation_id' => $quotation->id,
            ]);
        });

        $this->audit->log(
            eventType: 'RFQ_AWARDED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'Rfq',
            entityId: $rfq->id,
            entityNumber: $rfq->rfq_number,
            metadata: [
                'winning_vendor_id' => $quotation->vendor_id,
                'winning_amount' => (float) $quotation->quoted_grand_total,
                'hps_grand_total' => (float) $rfq->hps_grand_total,
                'efficiency_saving' => round((float) $rfq->hps_grand_total - (float) $quotation->quoted_grand_total, 2),
            ],
            request: $request,
        );

        return response()->json([
            'data' => $rfq->fresh()->load(['items', 'quotations.vendor', 'selectedVendor']),
        ]);
    }
}
