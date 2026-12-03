<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | MCP server (headless, stdio)
    |--------------------------------------------------------------------------
    |
    | Used by `php artisan mcp:serve`. The server is a local developer tool:
    | it is never registered as a route and never listens on a port.
    |
    */

    'enabled' => (bool) env('MCP_ENABLED', true),

    /*
    | Base URL used by the `http_request` tool. Requests are restricted to this
    | origin, so the tool cannot be used to reach arbitrary hosts.
    */
    'base_url' => env('MCP_BASE_URL', 'http://127.0.0.1:8000'),

    /*
    | Default timeout (seconds) for `run_tests`.
    */
    'test_timeout' => (int) env('MCP_TEST_TIMEOUT', 180),
];
