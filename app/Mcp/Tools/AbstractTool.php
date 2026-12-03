<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;

/**
 * Base class for tools that only read project state.
 */
abstract class AbstractTool implements Tool
{
    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return [
            'readOnlyHint' => true,
            'destructiveHint' => false,
            'openWorldHint' => false,
        ];
    }

    /**
     * Reject unknown arguments so the model gets a useful error instead of a
     * silently ignored typo.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $allowed
     */
    protected function rejectUnknownArguments(array $arguments, array $allowed): void
    {
        $unknown = array_diff(array_keys($arguments), $allowed);

        if ($unknown !== []) {
            throw new \InvalidArgumentException(
                'Unknown argument(s): '.implode(', ', $unknown).'. Allowed: '.implode(', ', $allowed),
            );
        }
    }
}
