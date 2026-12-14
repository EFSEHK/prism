<?php

namespace App\Support;

/**
 * Strips secrets from request payloads before they are written to the activity log.
 */
class AuditRedactor
{
    /**
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    public static function redact(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            if (self::isSensitiveKey((string) $key)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::redact($value);

                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        if (in_array($normalized, ['password', 'current_password', 'password_confirmation', 'file'], true)) {
            return true;
        }

        return (bool) preg_match('/token/i', $key);
    }
}
