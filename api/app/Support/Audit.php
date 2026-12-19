<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\PersonalAccessToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * The single entry point for writing audit_logs (§7.7). Never pass secrets, tokens or full phone numbers.
 */
final class Audit
{
    private const FORBIDDEN_KEYS = ['password', 'token', 'secret', 'two_factor_secret', 'holder_phone', 'buyer_phone', 'buyer_email', 'settlement_account_no', 'settlement_bkash_no', 'remember_token', 'api_key'];

    public static function record(
        string $action,
        Model|string|null $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?string $organizationId = null,
        ?string $actorRole = null,
    ): AuditLog {
        $user = Auth::user();
        $request = app()->bound('request') ? request() : null;

        $subjectType = $subject instanceof Model ? class_basename($subject) : ($subject ? strtok($subject, ':') : null);
        $subjectId = $subject instanceof Model ? (string) $subject->getKey() : ($subject && str_contains($subject, ':') ? substr($subject, strpos($subject, ':') + 1) : null);

        return AuditLog::create([
            'actor_user_id' => $user?->getAuthIdentifier(),
            'actor_type' => $user instanceof Account ? $user->accountType() : null,
            'actor_role' => $actorRole ?? ($user instanceof Admin ? $user->role->value : null),
            'impersonator_id' => self::impersonatorId(),
            'organization_id' => $organizationId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before' => $before ? self::scrub($before) : null,
            'after' => $after ? self::scrub($after) : null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    private static function impersonatorId(): ?string
    {
        $user = Auth::user();
        $token = $user && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? $token->impersonator_id : null;
    }

    public static function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::FORBIDDEN_KEYS, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::scrub($value);
            } elseif (is_string($value)) {
                $data[$key] = LogRedactor::redact($value);
            }
        }

        return $data;
    }
}
