<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs the PHPUnit suite so an agent can verify a change without leaving MCP.
 */
final class RunTestsTool extends AbstractTool
{
    public function name(): string
    {
        return 'run_tests';
    }

    public function description(): string
    {
        return 'Run `php artisan test` (PHPUnit) with an optional filter/testsuite. Returns the exit code and output.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'filter' => [
                    'type' => 'string',
                    'description' => 'PHPUnit --filter expression, e.g. AuthenticationTest.',
                ],
                'testsuite' => [
                    'type' => 'string',
                    'description' => 'Optional testsuite name, e.g. Feature or Unit.',
                ],
                'compact' => [
                    'type' => 'boolean',
                    'default' => true,
                    'description' => 'Use the compact output format.',
                ],
                'timeout' => [
                    'type' => 'integer',
                    'minimum' => 10,
                    'maximum' => 900,
                    'description' => 'Timeout in seconds. Defaults to mcp.test_timeout (180).',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'openWorldHint' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, ['filter', 'testsuite', 'compact', 'timeout']);

        $timeout = max(10, min(900, (int) ($arguments['timeout'] ?? config('mcp.test_timeout', 180))));

        $compact = (bool) ($arguments['compact'] ?? true);
        $command = [PHP_BINARY, 'artisan', 'test', '--colors=never'];
        $command[] = $compact ? '--compact' : '--no-ansi';

        if (isset($arguments['filter']) && $arguments['filter'] !== '') {
            $command[] = '--filter='.(string) $arguments['filter'];
        }

        if (isset($arguments['testsuite']) && $arguments['testsuite'] !== '') {
            $command[] = '--testsuite='.(string) $arguments['testsuite'];
        }

        $process = new Process($command, base_path(), null, null, $timeout);
        $started = microtime(true);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return [
                'text' => Text::output(sprintf(
                    "Tests timed out after %d seconds.\n\n%s\n%s",
                    $timeout,
                    $process->getOutput(),
                    $process->getErrorOutput(),
                )),
                'isError' => true,
            ];
        }

        $elapsed = round(microtime(true) - $started, 1);
        $exitCode = $process->getExitCode() ?? 1;
        $output = trim($process->getOutput()."\n".$process->getErrorOutput());

        return [
            'text' => Text::output(sprintf(
                "Exit code: %d (%.1fs)\nCommand: %s\n\n%s",
                $exitCode,
                $elapsed,
                implode(' ', $command),
                $output === '' ? '(no output)' : $output,
            )),
            'isError' => $exitCode !== 0,
        ];
    }
}
