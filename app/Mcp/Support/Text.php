<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Small text helpers for bounded tool output.
 */
final class Text
{
    public static function limit(string $text, int $maxBytes): string
    {
        if (strlen($text) <= $maxBytes) {
            return $text;
        }

        return substr($text, 0, $maxBytes)."\n\n[... truncated at {$maxBytes} bytes ...]";
    }

    public static function json(mixed $value): string
    {
        $encoded = json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return $encoded === false ? '{"error":"Unable to encode result"}' : $encoded;
    }

    /**
     * Redact, then bound the output.
     */
    public static function output(string $text, int $maxBytes = 20000): string
    {
        return self::limit(Redactor::scrub($text), $maxBytes);
    }
}
