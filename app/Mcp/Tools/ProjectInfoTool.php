<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\Text;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reports the runtime identity of the Laravel project.
 */
final class ProjectInfoTool extends AbstractTool
{
    public function name(): string
    {
        return 'project_info';
    }

    public function description(): string
    {
        return 'Report Laravel and PHP versions, app environment, database connection name, migration count, and git state.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, []);

        $connection = config('database.default');
        $database = null;
        $migrations = null;

        try {
            $database = DB::connection()->getDatabaseName();
            $migrations = DB::table('migrations')->count();
        } catch (Throwable) {
            // A missing database must not stop the server from reporting.
        }

        return [
            'text' => Text::json([
                'app' => config('app.name'),
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'laravel' => app()->version(),
                'php' => PHP_VERSION,
                'base_path' => base_path(),
                'database' => [
                    'connection' => $connection,
                    'database' => $database,
                ],
                'migrations_applied' => $migrations,
                'routes_registered' => count(app('router')->getRoutes()->getRoutes()),
                'git' => $this->gitInfo(),
            ]),
            'isError' => false,
        ];
    }

    /**
     * Read git metadata without spawning a process.
     *
     * @return array{branch: string|null, commit: string|null}
     */
    private function gitInfo(): array
    {
        $gitDir = base_path('.git');
        $headPath = $gitDir.'/HEAD';

        if (! is_file($headPath)) {
            return ['branch' => null, 'commit' => null];
        }

        $head = trim((string) file_get_contents($headPath));
        $branch = null;
        $commit = null;

        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $branch = str_starts_with($ref, 'refs/heads/') ? substr($ref, 11) : $ref;
            $refPath = $gitDir.'/'.$ref;

            if (is_file($refPath)) {
                $commit = substr(trim((string) file_get_contents($refPath)), 0, 12);
            }
        } else {
            $commit = substr($head, 0, 12);
        }

        return ['branch' => $branch, 'commit' => $commit];
    }
}
