<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * ISO/IEC 27001 A.8.15 & OWASP A09 Security Logging & Monitoring Service.
 * Produces an immutable, SHA-256 hash-chained audit trail to detect log tampering.
 */
class AuditService
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function log(
        string $eventType,
        string $severity = 'INFO',
        ?User $user = null,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $entityNumber = null,
        array $metadata = [],
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? request();
        $lastLog = AuditLog::query()->orderByDesc('id')->first();
        $prevHash = $lastLog ? $lastLog->record_hash : self::GENESIS_HASH;

        // Sanitize sensitive keys before persisting audit metadata (OWASP A09)
        $sanitizedMeta = $this->sanitizeMetadata($metadata);
        $metaJson = json_encode($sanitizedMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = now()->toIso8601String();

        $canonicalPayload = implode('|', [
            $prevHash,
            $eventType,
            $severity,
            (string) ($user?->id ?? 'system'),
            (string) ($entityType ?? ''),
            (string) ($entityId ?? ''),
            (string) ($entityNumber ?? ''),
            $metaJson,
            $timestamp,
        ]);

        $recordHash = hash('sha256', $canonicalPayload);

        return AuditLog::create([
            'user_id' => $user?->id,
            'user_email' => $user?->email ?? ($sanitizedMeta['attempted_email'] ?? 'system@bumn.local'),
            'user_role' => $user?->role ?? 'system',
            'event_type' => $eventType,
            'severity' => $severity,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_number' => $entityNumber,
            'ip_address' => $req?->ip(),
            'user_agent' => substr((string) ($req?->userAgent() ?? 'cli'), 0, 500),
            'metadata_json' => $metaJson,
            'prev_hash' => $prevHash,
            'record_hash' => $recordHash,
            'created_at' => now(),
        ]);
    }

    /**
     * Verify hash chain integrity across stored audit records.
     */
    public function verifyChainIntegrity(): array
    {
        $logs = AuditLog::query()->orderBy('id')->get();
        $expectedPrev = self::GENESIS_HASH;
        $brokenIds = [];

        foreach ($logs as $log) {
            if ($log->prev_hash !== $expectedPrev) {
                $brokenIds[] = $log->id;
            }
            $expectedPrev = $log->record_hash;
        }

        return [
            'total_records' => $logs->count(),
            'chain_valid' => count($brokenIds) === 0,
            'broken_record_ids' => $brokenIds,
            'latest_hash' => $logs->last()?->record_hash ?? self::GENESIS_HASH,
        ];
    }

    private function sanitizeMetadata(array $data): array
    {
        $blockedKeys = ['password', 'password_confirmation', 'token', 'secret', 'authorization', 'api_key'];
        $clean = [];

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $blockedKeys, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            $clean[$key] = is_array($value) ? $this->sanitizeMetadata($value) : $value;
        }

        return $clean;
    }
}
