<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()->orderByDesc('id');

        if ($request->filled('severity')) {
            $query->where('severity', $request->string('severity'));
        }
        if ($request->filled('event_type')) {
            $query->where('event_type', 'like', '%'.$request->string('event_type').'%');
        }

        $logs = $query->limit(100)->get();

        return response()->json([
            'data' => $logs,
            'chain_integrity' => $this->audit->verifyChainIntegrity(),
            'security_controls' => [
                'password_hashing' => strtoupper((string) config('hashing.driver', 'argon2id')),
                'token_expiration_minutes' => (int) config('sanctum.expiration', 120),
                'brute_force_lockout' => '5 attempts -> 15 min lockout (OWASP A07)',
                'segregation_of_duties' => 'Enforced on FPBJ Approval & DoA limits (ISO 27001 A.5.3)',
                'three_way_matching' => 'Automated PO vs BAST Accepted Qty vs Invoice verification',
                'audit_trail' => 'SHA-256 tamper-evident hash chain (ISO 27001 A.8.15 / OWASP A09)',
                'http_security_headers' => 'CSP, X-Frame-Options: DENY, X-Content-Type-Options: nosniff, Referrer-Policy',
            ],
        ]);
    }
}
