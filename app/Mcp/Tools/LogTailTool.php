<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use InvalidArgumentException;

/**
 * Reads the tail of the application log without loading the whole file.
 */
final class LogTailTool extends AbstractTool
{
    private const MAX_BYTES = 524288;

    public function name(): string
    {
        return 'log_tail';
    }

    public function description(): string
    {
        return 'Read the last lines of storage/logs/laravel.log, optionally filtered by text or level (ERROR, WARNING, ...).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'lines' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 500,
                    'default' => 50,
                ],
                'contains' => [
                    'type' => 'string',
                    'description' => 'Only keep lines containing this text (case-insensitive).',
                ],
                'level' => [
                    'type' => 'string',
                    'description' => 'Only keep lines containing this log level, e.g. ERROR or WARNING.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, ['lines', 'contains', 'level']);

        $lines = max(1, min(500, (int) ($arguments['lines'] ?? 50)));
        $contains = isset($arguments['contains']) ? (string) $arguments['contains'] : null;
        $level = isset($arguments['level']) ? strtoupper((string) $arguments['level']) : null;

        if ($contains !== null && $contains === '') {
            throw new InvalidArgumentException('`contains` must not be empty.');
        }

        $path = storage_path('logs/laravel.log');

        if (! is_file($path)) {
            return ['text' => "No log file at {$path}.", 'isError' => false];
        }

        $size = (int) filesize($path);
        $read = min($size, self::MAX_BYTES);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return ['text' => "Unable to open {$path}.", 'isError' => true];
        }

        if ($read < $size) {
            fseek($handle, $size - $read);
        }

        $data = (string) stream_get_contents($handle);
        fclose($handle);

        $all = preg_split('/\r\n|\r|\n/', $data) ?: [];

        if ($read < $size && $all !== []) {
            array_shift($all);
        }

        if ($contains !== null) {
            $all = array_values(array_filter(
                $all,
                static fn (string $line): bool => stripos($line, $contains) !== false,
            ));
        }

        if ($level !== null) {
            $all = array_values(array_filter(
                $all,
                static fn (string $line): bool => str_contains(strtoupper($line), $level),
            ));
        }

        $tail = array_slice($all, -$lines);

        if ($tail === []) {
            return ['text' => 'No log lines matched.', 'isError' => false];
        }

        return [
            'text' => Text::output(implode("\n", $tail)),
            'isError' => false,
        ];
    }
}
