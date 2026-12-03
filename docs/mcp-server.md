# MCP Server (headless, stdio)

A local [Model Context Protocol](https://modelcontextprotocol.io/) server that exposes this
Laravel project to an AI coding agent (OpenCode). It is a **developer tool**: it is not a route,
it never listens on a port, and it is never deployed.

- Entry point: `app/Console/Commands/McpServeCommand.php` (`php artisan mcp:serve`)
- Transport: JSON-RPC 2.0 over stdin/stdout, one JSON object per line
- Protocol revisions accepted: `2025-11-25`, `2025-06-18`, `2025-03-26`, `2024-11-05`
- Config: [`config/mcp.php`](../config/mcp.php)

## Run

```sh
php artisan mcp:serve            # protocol traffic on stdout only
php artisan mcp:serve --debug    # also log received methods to stderr
```

**stdout belongs to the protocol.** Anything else written to stdout (a `dump()`, `echo`, PHP
warning, or Artisan banner) corrupts the stream for the client. Diagnostics go to stderr;
`display_errors` is redirected to stderr when the command starts.

## Register with OpenCode

Project config (`opencode.jsonc`) in the repository that should see these tools:

```jsonc
{
  "$schema": "https://opencode.ai/config.json",
  "mcp": {
    "servers": {
      "laravel": {
        "type": "local",
        "command": ["php", "artisan", "mcp:serve"],
        "cwd": "D:/Projects/fitness-app-laravel",
        "protocol": "legacy",
        "timeout": 120000
      }
    }
  }
}
```

`protocol: "legacy"` skips the 2026-07-28 `server/discover` probe; this server negotiates the
revision in the `initialize` handshake instead. Verify with `opencode mcp list`.

## Tools

| Tool | Arguments | What it does |
|------|-----------|--------------|
| `project_info` | — | Laravel/PHP versions, environment, database name, applied migration count, registered route count, git branch/commit |
| `routes` | `filter`, `method`, `include_middleware`, `limit` | Lists registered routes; `filter` matches URI, name, or action case-insensitively |
| `db_schema` | `table` | Tables, columns, types, nullability, defaults, keys (`information_schema` on MySQL, `Schema::getTables()` elsewhere) |
| `migrations` | — | `migrate:status` output |
| `log_tail` | `lines`, `contains`, `level` | Tail of `storage/logs/laravel.log`, optionally filtered |
| `http_request` | `method`, `path` (**required**), `json_body`, `headers`, `timeout` | Calls the local API; redirects are not followed |
| `run_tests` | `filter`, `testsuite`, `compact`, `timeout` | Runs `php artisan test` and returns the exit code plus output |

Notes:

- `http_request` only accepts a path. Absolute URLs are rejected and the request is built against
  `MCP_BASE_URL` (default `http://127.0.0.1:8000`), so it cannot be pointed at another host.
- `run_tests` shells out with `Symfony\Process` and a timeout (`MCP_TEST_TIMEOUT`, default 180 s).
- Tools reject unknown arguments, so a typo returns an error instead of being silently ignored.

## Method support

| Method | Behaviour |
|--------|-----------|
| `initialize` | Echoes the requested protocol revision if supported, otherwise returns the newest supported one; advertises the `tools` capability and server instructions |
| `notifications/*` | Accepted and ignored (no response, per JSON-RPC) |
| `tools/list` | Every tool with `name`, `title`, `description`, `inputSchema`, `annotations` |
| `tools/call` | Executes a tool; returns `content[].text` and `isError` |
| `ping` | Empty result object |

Unknown methods return `-32601`, malformed JSON returns `-32700`, unknown tool names return
`-32602`. Tool exceptions are reported as `isError: true` results, not transport errors.

## Safety

- Default annotations are `readOnlyHint: true`, `destructiveHint: false`, `openWorldHint: false`.
  `http_request` sets `openWorldHint: true`; `run_tests` sets `readOnlyHint: false`.
- Every tool result passes through `App\Mcp\Support\Text::output()`: bearer tokens,
  Sanctum `id|token` values, JSON secret fields, `key=value` secrets, and private keys are
  redacted, then the payload is truncated (20 KB default).
- The server runs with the local user's privileges and full application access. Do not expose it
  over a network socket, and do not give it to untrusted clients.
- Arguments are **not** redacted — never pass real user credentials or production secrets.

## Tests

```sh
php artisan test --filter=Mcp
```

`tests/Feature/Mcp/McpServerTest.php` drives the server through in-memory streams (`initialize`,
`tools/list`, `tools/call`, notifications, parse errors, unknown tools/arguments).
`tests/Unit/Mcp/RedactorTest.php` covers redaction and truncation.

## Troubleshooting

| Symptom | Cause / fix |
|---------|-------------|
| Client sees no tools | Check `opencode mcp list`; run `php artisan mcp:serve` by hand and send `{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}` followed by newline |
| Client hangs on startup | Something wrote to stdout before the handshake; remove stray output and use `--debug` for diagnostics |
| Tools behave like an older build after editing `app/Mcp` | The stdio process keeps the code it booted with; reconnect the server in `/mcps` (or restart OpenCode) |
| Garbled protocol errors | A tool printed to stdout (e.g. `echo`, `dump`, a PHP warning escaping to stdout) |
| `db_schema` empty | The configured database is missing; run `php artisan migrate` |
| `http_request` connection refused | No server on `MCP_BASE_URL`; start `php artisan serve` |
| Windows manual test with `<` returns nothing | Older builds leave a redirected stdin handle at EOF; the command rewinds it. Prefer `type input.jsonl \| php artisan mcp:serve` |

## Extending

1. Implement `App\Mcp\Tool` (or extend `App\Mcp\Tools\AbstractTool` for read-only tools).
2. Return `['text' => ..., 'isError' => bool]`; pass text through `Text::output()`.
3. Register the class in `App\Mcp\ToolRegistry::withDefaults()`.
4. Add a case to `tests/Feature/Mcp/McpServerTest.php`.
5. Update the tools table above and `docs/CHANGELOG.md`.
