<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES = 15;

    public function __construct(private readonly AuditService $audit) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:160'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->audit->log(
                eventType: 'AUTH_LOGIN_FAILED',
                severity: 'WARNING',
                metadata: ['attempted_email' => $email, 'reason' => 'invalid_credentials'],
                request: $request,
            );

            return response()->json([
                'message' => 'Email atau kata sandi tidak valid.',
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        if (! $user->is_active) {
            $this->audit->log(
                eventType: 'AUTH_LOGIN_INACTIVE',
                severity: 'WARNING',
                user: $user,
                request: $request,
            );

            return response()->json([
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Administrator Keamanan.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        if ($user->isLocked()) {
            $minutesLeft = max(1, (int) now()->diffInMinutes($user->locked_until, false));
            $this->audit->log(
                eventType: 'AUTH_LOGIN_LOCKED',
                severity: 'HIGH',
                user: $user,
                metadata: ['minutes_remaining' => $minutesLeft],
                request: $request,
            );

            return response()->json([
                'message' => "Akun terkunci sementara karena percobaan login gagal berulang (OWASP A07). Coba lagi dalam {$minutesLeft} menit.",
                'code' => 'ACCOUNT_LOCKED',
            ], 423);
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            $attempts = $user->failed_login_attempts + 1;
            $update = ['failed_login_attempts' => $attempts];
            $severity = 'WARNING';

            if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                $update['locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
                $severity = 'HIGH';
            }

            $user->forceFill($update)->save();

            $this->audit->log(
                eventType: $attempts >= self::MAX_FAILED_ATTEMPTS ? 'AUTH_ACCOUNT_LOCKED' : 'AUTH_LOGIN_FAILED',
                severity: $severity,
                user: $user,
                metadata: ['failed_attempts' => $attempts],
                request: $request,
            );

            return response()->json([
                'message' => 'Email atau kata sandi tidak valid.',
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        // Reset lockout counter and record login metadata
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $deviceName = $credentials['device_name'] ?? 'web-spa';
        $token = $user->createToken($deviceName, [$user->role])->plainTextToken;

        $this->audit->log(
            eventType: 'AUTH_LOGIN_SUCCESS',
            severity: 'INFO',
            user: $user,
            metadata: ['device_name' => $deviceName],
            request: $request,
        );

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token,
            'expires_in_minutes' => (int) config('sanctum.expiration', 120),
            'user' => $this->serializeUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->serializeUser($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        $this->audit->log(
            eventType: 'AUTH_LOGOUT',
            severity: 'INFO',
            user: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Sesi berhasil diakhiri dan token telah dicabut.',
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => [
                'required',
                'string',
                'confirmed',
                'different:current_password',
                Password::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            $this->audit->log(
                eventType: 'AUTH_PASSWORD_CHANGE_FAILED',
                severity: 'WARNING',
                user: $user,
                request: $request,
            );

            return response()->json([
                'message' => 'Kata sandi saat ini tidak cocok.',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['new_password']),
            'password_changed_at' => now(),
        ])->save();

        // Revoke all other tokens on password rotation (OWASP ASVS V3.3.3)
        $currentId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        $this->audit->log(
            eventType: 'AUTH_PASSWORD_CHANGED',
            severity: 'INFO',
            user: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Kata sandi berhasil diperbarui dengan hashing Argon2id dan sesi lain dicabut.',
        ]);
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'nip' => $user->nip,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'department' => $user->department,
            'job_title' => $user->job_title,
            'approval_limit' => (float) $user->approval_limit,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'password_changed_at' => $user->password_changed_at?->toIso8601String(),
        ];
    }
}
