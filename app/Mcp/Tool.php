<?php

declare(strict_types=1);

namespace App\Mcp;

/**
 * A single MCP tool exposed over the headless stdio server.
 */
interface Tool
{
    /**
     * The tool name used by MCP clients. Keep it short, snake_case and unique.
     */
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema describing the tool arguments.
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    /**
     * MCP tool annotations (readOnlyHint, destructiveHint, openWorldHint).
     *
     * @return array<string, bool>
     */
    public function annotations(): array;

    /**
     * Execute the tool.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{text: string, isError: bool}
     */
    public function call(array $arguments): array;
}
