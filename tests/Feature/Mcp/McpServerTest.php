<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Mcp\JsonRpcServer;
use App\Mcp\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class McpServerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<array<string, mixed>|string>  $messages
     * @return list<array<string, mixed>>
     */
    private function runServer(array $messages): array
    {
        $input = fopen('php://temp', 'r+');
        $output = fopen('php://temp', 'r+');
        $error = fopen('php://temp', 'r+');

        $this->assertIsResource($input);
        $this->assertIsResource($output);
        $this->assertIsResource($error);

        foreach ($messages as $message) {
            fwrite($input, (is_string($message) ? $message : json_encode($message))."\n");
        }

        rewind($input);

        (new JsonRpcServer(
            tools: ToolRegistry::withDefaults(),
            input: $input,
            output: $output,
            error: $error,
        ))->serve();

        rewind($output);
        $raw = trim((string) stream_get_contents($output));

        fclose($input);
        fclose($output);
        fclose($error);

        if ($raw === '') {
            return [];
        }

        return array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            explode("\n", $raw),
        );
    }

    public function test_initialize_negotiates_protocol_and_advertises_tools(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => [],
                'clientInfo' => ['name' => 'phpunit', 'version' => '1.0.0'],
            ],
        ]]);

        $this->assertCount(1, $responses);
        $result = $responses[0]['result'];

        $this->assertSame('2025-06-18', $result['protocolVersion']);
        $this->assertSame('laravel-fitness', $result['serverInfo']['name']);
        $this->assertArrayHasKey('tools', $result['capabilities']);
        $this->assertIsString($result['instructions']);
    }

    public function test_initialize_falls_back_to_latest_supported_version(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 'abc',
            'method' => 'initialize',
            'params' => ['protocolVersion' => '1999-01-01'],
        ]]);

        $this->assertSame('2025-11-25', $responses[0]['result']['protocolVersion']);
    }

    public function test_tools_list_returns_every_tool_with_a_schema(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
            'params' => [],
        ]]);

        $tools = $responses[0]['result']['tools'];
        $names = array_column($tools, 'name');

        $this->assertEqualsCanonicalizing([
            'project_info',
            'routes',
            'db_schema',
            'migrations',
            'log_tail',
            'http_request',
            'run_tests',
        ], $names);

        foreach ($tools as $tool) {
            $this->assertArrayHasKey('description', $tool);
            $this->assertSame('object', $tool['inputSchema']['type']);
        }
    }

    public function test_project_info_returns_runtime_metadata(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'project_info', 'arguments' => []],
        ]]);

        $result = $responses[0]['result'];
        $payload = json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($result['isError']);
        $this->assertArrayHasKey('laravel', $payload);
        $this->assertArrayHasKey('php', $payload);
        $this->assertArrayHasKey('database', $payload);
    }

    public function test_routes_can_be_filtered(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'routes',
                'arguments' => ['filter' => 'auth', 'include_middleware' => true],
            ],
        ]]);

        $payload = json_decode($responses[0]['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertGreaterThan(0, $payload['count']);

        foreach ($payload['routes'] as $route) {
            $matched = array_filter(
                [$route['uri'], (string) $route['name'], (string) $route['action']],
                static fn (string $value): bool => stripos($value, 'auth') !== false,
            );

            $this->assertNotEmpty($matched, 'Route does not mention "auth" in its uri, name, or action.');
            $this->assertArrayHasKey('middleware', $route);
        }
    }

    public function test_db_schema_lists_tables_and_columns(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 9,
            'method' => 'tools/call',
            'params' => [
                'name' => 'db_schema',
                'arguments' => ['table' => 'users'],
            ],
        ]]);

        $result = $responses[0]['result'];

        $this->assertFalse($result['isError']);

        $payload = json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('driver', $payload);
        $this->assertCount(1, $payload['tables']);
        $this->assertSame('users', $payload['tables'][0]['name']);

        $columns = array_column($payload['tables'][0]['columns'], 'name');

        $this->assertContains('id', $columns);
        $this->assertContains('email', $columns);
    }

    public function test_unknown_method_returns_method_not_found(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'does/not/exist',
        ]]);

        $this->assertSame(-32601, $responses[0]['error']['code']);
    }

    public function test_unknown_tool_returns_invalid_params(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'tools/call',
            'params' => ['name' => 'drop_database', 'arguments' => []],
        ]]);

        $this->assertSame(-32602, $responses[0]['error']['code']);
    }

    public function test_notifications_do_not_receive_a_response(): void
    {
        $responses = $this->runServer([
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'ping'],
        ]);

        $this->assertCount(1, $responses);
        $this->assertSame(7, $responses[0]['id']);
        $this->assertSame([], $responses[0]['result']);
    }

    public function test_invalid_json_returns_parse_error(): void
    {
        $responses = $this->runServer(['{not json']);

        $this->assertSame(-32700, $responses[0]['error']['code']);
    }

    public function test_unknown_argument_is_reported_as_a_tool_error(): void
    {
        $responses = $this->runServer([[
            'jsonrpc' => '2.0',
            'id' => 8,
            'method' => 'tools/call',
            'params' => [
                'name' => 'project_info',
                'arguments' => ['unexpected' => true],
            ],
        ]]);

        $result = $responses[0]['result'];

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('Unknown argument', $result['content'][0]['text']);
    }
}
