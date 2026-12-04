<?php

namespace App\Support;

use Illuminate\Support\Str;

class LegalDeletionInput
{
    public const BASES = ['data_subject_request', 'authority_request', 'other_verified'];

    public const RESULTS = ['requested', 'retry_requested', 'completed', 'already_pending', 'not_found', 'rejected_access', 'rejected_validation', 'rejected_mfa', 'rejected_limit', 'rejected_config', 'rejected_transport', 'rejected_unavailable', 'worker_failed', 'awaiting_admin'];

    public static function id(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D', $value) && Str::isUlid($value) ? $value : null;
    }

    public static function basis(mixed $value): ?string
    {
        return in_array($value, self::BASES, true) ? $value : null;
    }

    public static function ticket(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = strtoupper($value);

        return preg_match('/\A[A-Z0-9][A-Z0-9_-]{2,47}\z/D', $value) && preg_match('/[0-9]/', $value) && ! preg_match('/[0-9]{9,}/', $value) ? $value : null;
    }
}
