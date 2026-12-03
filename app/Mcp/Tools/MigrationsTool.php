<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Reports migration status without mutating the database.
 */
final class MigrationsTool extends AbstractTool
{
    public function name(): string
    {
        return 'migrations';
    }

    public function description(): string
    {
        return 'Show the migrate:status table (applied and pending migrations).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, []);

        try {
            Artisan::call('migrate:status', ['--no-ansi' => true]);
        } catch (Throwable $exception) {
            return [
                'text' => 'migrate:status failed: '.$exception->getMessage(),
                'isError' => true,
            ];
        }

        $output = trim(Artisan::output());

        return [
            'text' => Text::output($output !== '' ? $output : 'No migrations reported.'),
            'isError' => false,
        ];
    }
}
