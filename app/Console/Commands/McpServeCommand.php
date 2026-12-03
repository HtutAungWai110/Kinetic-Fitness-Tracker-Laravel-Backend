<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mcp\JsonRpcServer;
use App\Mcp\ToolRegistry;
use Illuminate\Console\Command;

/**
 * Runs the headless MCP server on stdin/stdout.
 *
 * The MCP stdio transport owns stdout: never write logs, banners, or progress
 * output from here. Use stderr (--debug) for diagnostics.
 */
final class McpServeCommand extends Command
{
    protected $signature = 'mcp:serve
                            {--debug : Write protocol diagnostics to stderr}';

    protected $description = 'Serve the headless MCP (Model Context Protocol) server over stdio';

    public function handle(): int
    {
        // Keep PHP diagnostics off the protocol stream.
        ini_set('display_errors', 'stderr');
        ini_set('html_errors', '0');

        $input = fopen('php://stdin', 'rb');
        $output = fopen('php://stdout', 'wb');
        $error = fopen('php://stderr', 'wb');

        if ($input === false || $output === false || $error === false) {
            return self::FAILURE;
        }

        // On Windows, a stdin handle opened over a file redirect starts at EOF,
        // so the first read would return nothing. Pipes are unaffected.
        $position = ftell($input);

        if ($position !== false && $position > 0) {
            rewind($input);
        }

        $server = new JsonRpcServer(
            tools: ToolRegistry::withDefaults(),
            input: $input,
            output: $output,
            error: $error,
            debug: (bool) $this->option('debug'),
        );

        $server->serve();

        return self::SUCCESS;
    }
}
