<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use Illuminate\Routing\Route;
use Throwable;

/**
 * Lists the registered routes so an agent can discover the API surface.
 */
final class RoutesTool extends AbstractTool
{
    public function name(): string
    {
        return 'routes';
    }

    public function description(): string
    {
        return 'List registered Laravel routes with methods, URI, name, action, and optionally middleware.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'filter' => [
                    'type' => 'string',
                    'description' => 'Case-insensitive substring match on URI, name, or action.',
                ],
                'method' => [
                    'type' => 'string',
                    'description' => 'Only routes that accept this HTTP method (GET, POST, ...).',
                ],
                'include_middleware' => [
                    'type' => 'boolean',
                    'default' => false,
                    'description' => 'Include the middleware chain for each route.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 500,
                    'default' => 200,
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, ['filter', 'method', 'include_middleware', 'limit']);

        $filter = isset($arguments['filter']) ? (string) $arguments['filter'] : null;
        $method = isset($arguments['method']) ? strtoupper((string) $arguments['method']) : null;
        $withMiddleware = (bool) ($arguments['include_middleware'] ?? false);
        $limit = max(1, min(500, (int) ($arguments['limit'] ?? 200)));

        $rows = [];

        /** @var Route $route */
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $methods = array_values(array_diff($route->methods(), ['HEAD']));

            if ($method !== null && ! in_array($method, $methods, true)) {
                continue;
            }

            $haystack = implode(' ', [
                $route->uri(),
                (string) $route->getName(),
                $route->getActionName(),
            ]);

            if ($filter !== null && $filter !== '' && stripos($haystack, $filter) === false) {
                continue;
            }

            $row = [
                'methods' => $methods,
                'uri' => $route->uri(),
                'name' => $route->getName(),
                'action' => $route->getActionName(),
            ];

            if ($withMiddleware) {
                $row['middleware'] = $this->middleware($route);
            }

            $rows[] = $row;
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['uri'], $b['uri']));

        $total = count($rows);

        return [
            'text' => Text::json([
                'count' => $total,
                'routes' => array_slice($rows, 0, $limit),
            ]),
            'isError' => false,
        ];
    }

    /**
     * @return list<string>
     */
    private function middleware(Route $route): array
    {
        try {
            $middleware = $route->gatherMiddleware();
        } catch (Throwable) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $entry): string => is_string($entry)
                ? $entry
                : (is_object($entry) ? $entry::class : (string) $entry),
            $middleware,
        ));
    }
}
