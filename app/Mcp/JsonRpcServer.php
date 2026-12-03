<?php

declare(strict_types=1);

namespace App\Mcp;

use Throwable;

/**
 * Headless MCP server speaking JSON-RPC 2.0 over stdio.
 *
 * Transport: newline-delimited JSON on stdin/stdout. Nothing else may be
 * written to stdout while this server runs; diagnostics go to stderr.
 */
final class JsonRpcServer
{
    /**
     * Protocol revisions this server can speak.
     *
     * @var list<string>
     */
    private const SUPPORTED_PROTOCOL_VERSIONS = [
        '2025-11-25',
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    private const INSTRUCTIONS = <<<'TEXT'
        Local Laravel project tools for the fitness tracking backend.

        - `project_info` reports Laravel/PHP/database versions and git state.
        - `routes` lists registered routes, useful before wiring an Android screen.
        - `db_schema` shows MySQL tables and columns.
        - `migrations` reports pending/applied migrations.
        - `log_tail` reads the end of storage/logs/laravel.log.
        - `http_request` calls the local API (127.0.0.1:8000 by default) to verify a contract.
        - `run_tests` runs the PHPUnit suite with an optional filter.

        Tools are read-only by default. Prefer `http_request` against the live API and
        `run_tests` after changes. Never pass secrets in arguments; values are redacted
        in output but the arguments themselves are the agent's responsibility.
        TEXT;

    /**
     * @param  resource  $input
     * @param  resource  $output
     * @param  resource  $error
     */
    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly mixed $input,
        private readonly mixed $output,
        private readonly mixed $error,
        private readonly string $name = 'laravel-fitness',
        private readonly string $version = '1.0.0',
        private readonly bool $debug = false,
    ) {}

    public function serve(): void
    {
        while (($line = fgets($this->input)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $message = json_decode($line, true);

            if (! is_array($message)) {
                $this->respondError(null, -32700, 'Parse error');

                continue;
            }

            $this->handleMessage($message);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function handleMessage(array $message): void
    {
        $hasId = array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;

        if (! is_string($method)) {
            if ($hasId) {
                $this->respondError($id, -32600, 'Invalid Request');
            }

            return;
        }

        $this->diagnostic("received {$method}");

        // Notifications never receive a response.
        if (! $hasId) {
            return;
        }

        $params = $message['params'] ?? [];

        if (! is_array($params)) {
            $this->respondError($id, -32602, 'Invalid params');

            return;
        }

        match ($method) {
            'initialize' => $this->handleInitialize($id, $params),
            'ping' => $this->respond($id, new \stdClass),
            'tools/list' => $this->respond($id, ['tools' => $this->tools->describe()]),
            'tools/call' => $this->handleToolCall($id, $params),
            default => $this->respondError($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function handleInitialize(mixed $id, array $params): void
    {
        $requested = $params['protocolVersion'] ?? null;

        $version = is_string($requested) && in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true)
            ? $requested
            : self::SUPPORTED_PROTOCOL_VERSIONS[0];

        $this->respond($id, [
            'protocolVersion' => $version,
            'capabilities' => [
                'tools' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => $this->name,
                'version' => $this->version,
            ],
            'instructions' => self::INSTRUCTIONS,
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function handleToolCall(mixed $id, array $params): void
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];

        if (! is_string($name) || ! is_array($arguments)) {
            $this->respondError($id, -32602, 'Invalid params: name and arguments are required');

            return;
        }

        $tool = $this->tools->find($name);

        if ($tool === null) {
            $this->respondError($id, -32602, "Unknown tool: {$name}");

            return;
        }

        try {
            $result = $tool->call($arguments);
        } catch (Throwable $exception) {
            $result = [
                'text' => sprintf(
                    '%s: %s',
                    $exception::class,
                    $exception->getMessage(),
                ),
                'isError' => true,
            ];
        }

        $this->respond($id, [
            'content' => [
                ['type' => 'text', 'text' => $result['text']],
            ],
            'isError' => $result['isError'],
        ]);
    }

    /**
     * @param  array<string, mixed>|\stdClass  $result
     */
    private function respond(mixed $id, array|\stdClass $result): void
    {
        $this->send([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ]);
    }

    private function respondError(mixed $id, int $code, string $message): void
    {
        $this->send([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            $json = '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Encoding error"}}';
        }

        fwrite($this->output, $json."\n");
        fflush($this->output);
    }

    private function diagnostic(string $message): void
    {
        if (! $this->debug) {
            return;
        }

        fwrite($this->error, '[mcp] '.$message."\n");
    }
}
