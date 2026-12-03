<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Removes credentials and tokens from tool output before it reaches the model.
 */
final class Redactor
{
    /**
     * @var array<string, string>
     */
    private const PATTERNS = [
        '/(Bearer\s+)[A-Za-z0-9\-._~+\/|=]+/i' => '$1[REDACTED]',
        '/\b(\d+\|)[A-Za-z0-9]{32,}/' => '$1[REDACTED]',
        '/("(?:password|password_confirmation|current_password|token|access_token|refresh_token|secret|api_key|authorization|id_token)"\s*:\s*")[^"]*(")/i' => '$1[REDACTED]$2',
        '/\b(password|token|secret|api_key|authorization)=([^&\s"\']+)/i' => '$1=[REDACTED]',
        '/(-----BEGIN [A-Z ]*PRIVATE KEY-----).*?(-----END [A-Z ]*PRIVATE KEY-----)/s' => '$1[REDACTED]$2',
    ];

    public static function scrub(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }
}
