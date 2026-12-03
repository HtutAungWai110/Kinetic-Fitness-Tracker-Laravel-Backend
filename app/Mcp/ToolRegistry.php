<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Tools\DatabaseSchemaTool;
use App\Mcp\Tools\HttpRequestTool;
use App\Mcp\Tools\LogTailTool;
use App\Mcp\Tools\MigrationsTool;
use App\Mcp\Tools\ProjectInfoTool;
use App\Mcp\Tools\RoutesTool;
use App\Mcp\Tools\RunTestsTool;

/**
 * Holds the tools exposed by the MCP server.
 */
final class ToolRegistry
{
    /**
     * @param  list<Tool>  $tools
     */
    public function __construct(private readonly array $tools) {}

    /**
     * Build the default, read-only first tool set.
     */
    public static function withDefaults(): self
    {
        return new self([
            app(ProjectInfoTool::class),
            app(RoutesTool::class),
            app(DatabaseSchemaTool::class),
            app(MigrationsTool::class),
            app(LogTailTool::class),
            app(HttpRequestTool::class),
            app(RunTestsTool::class),
        ]);
    }

    public function find(string $name): ?Tool
    {
        foreach ($this->tools as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function describe(): array
    {
        return array_map(
            static fn (Tool $tool): array => [
                'name' => $tool->name(),
                'title' => $tool->name(),
                'description' => $tool->description(),
                'inputSchema' => $tool->inputSchema(),
                'annotations' => $tool->annotations(),
            ],
            $this->tools,
        );
    }
}
