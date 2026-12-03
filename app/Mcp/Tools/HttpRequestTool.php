<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Calls the local Laravel API so an agent can verify a contract end-to-end.
 */
final class HttpRequestTool extends AbstractTool
{
    /**
     * @var list<string>
     */
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public function name(): string
    {
        return 'http_request';
    }

    public function description(): string
    {
        return 'Send a request to the local API base URL (default http://127.0.0.1:8000) and return status, selected headers, and body. Redirects are not followed.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'method' => [
                    'type' => 'string',
                    'enum' => self::METHODS,
                    'default' => 'GET',
                ],
                'path' => [
                    'type' => 'string',
                    'description' => 'Path beginning with /, e.g. /api/auth/user?include=profile.',
                ],
                'json_body' => [
                    'type' => 'object',
                    'description' => 'Optional JSON body for POST/PUT/PATCH.',
                    'additionalProperties' => true,
                ],
                'headers' => [
                    'type' => 'object',
                    'description' => 'Optional request headers, e.g. {"Authorization":"Bearer ..."}.',
                    'additionalProperties' => ['type' => 'string'],
                ],
                'timeout' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 60,
                    'default' => 15,
                ],
            ],
            'required' => ['path'],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'openWorldHint' => true,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, ['method', 'path', 'json_body', 'headers', 'timeout']);

        $path = $arguments['path'] ?? null;

        if (! is_string($path) || $path === '') {
            throw new InvalidArgumentException('`path` is required.');
        }

        if (str_contains($path, '://')) {
            throw new InvalidArgumentException('`path` must be a path, not an absolute URL.');
        }

        $method = strtoupper((string) ($arguments['method'] ?? 'GET'));

        if (! in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('Unsupported method: '.$method);
        }

        $headers = $arguments['headers'] ?? [];

        if (! is_array($headers)) {
            throw new InvalidArgumentException('`headers` must be an object of string values.');
        }

        $body = $arguments['json_body'] ?? null;

        if ($body !== null && ! is_array($body)) {
            throw new InvalidArgumentException('`json_body` must be a JSON object.');
        }

        $timeout = max(1, min(60, (int) ($arguments['timeout'] ?? 15)));
        $baseUrl = rtrim((string) config('mcp.base_url', 'http://127.0.0.1:8000'), '/');
        $url = $baseUrl.'/'.ltrim($path, '/');

        $started = microtime(true);
        $response = Http::timeout($timeout)
            ->withoutRedirecting()
            ->acceptJson()
            ->withHeaders($headers)
            ->send($method, $url, $body !== null ? ['json' => $body] : []);
        $elapsed = (int) round((microtime(true) - $started) * 1000);

        return [
            'text' => Text::output($this->formatResponse($response, $method, $url, $elapsed)),
            'isError' => false,
        ];
    }

    private function formatResponse(Response $response, string $method, string $url, int $elapsed): string
    {
        $headers = [];

        foreach (['Content-Type', 'Location', 'X-RateLimit-Remaining'] as $name) {
            $value = $response->header($name);

            if ($value !== '') {
                $headers[] = "{$name}: {$value}";
            }
        }

        $body = trim($response->body());
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $body = json_encode(
                $decoded,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ) ?: $body;
        }

        return implode("\n", array_filter([
            "{$method} {$url}",
            "HTTP {$response->status()} in {$elapsed} ms",
            ...$headers,
            '',
            $body,
        ]));
    }
}
