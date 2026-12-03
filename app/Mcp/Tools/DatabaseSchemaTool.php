<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\SchemaRows;
use App\Mcp\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads the database schema so an agent can align models, mappers, and DTOs.
 */
final class DatabaseSchemaTool extends AbstractTool
{
    public function name(): string
    {
        return 'db_schema';
    }

    public function description(): string
    {
        return 'List database tables and columns (name, type, nullability, default, key) for the configured connection.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'table' => [
                    'type' => 'string',
                    'description' => 'Optional single table name to inspect.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $this->rejectUnknownArguments($arguments, ['table']);

        $table = isset($arguments['table']) ? (string) $arguments['table'] : null;
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        $payload = $driver === 'mysql'
            ? $this->mysqlSchema($connection->getDatabaseName(), $table)
            : $this->schemaFacade($table);

        $payload['driver'] = $driver;

        return ['text' => Text::json($payload), 'isError' => false];
    }

    /**
     * @return array<string, mixed>
     */
    private function mysqlSchema(string $database, ?string $table): array
    {
        $connection = DB::connection();

        // MySQL returns information_schema columns in upper case unless every
        // selected expression is aliased, so alias each one explicitly.
        $tables = $connection->select(
            'select table_name as `name`, engine as `engine`, table_rows as `approx_rows`,
                    table_collation as `collation`
             from information_schema.tables
             where table_schema = ? and table_type = ?
             order by table_name',
            [$database, 'BASE TABLE'],
        );

        $columns = $connection->select(
            'select table_name as `table_name`, column_name as `name`, column_type as `type`,
                    is_nullable as `nullable`, column_default as `default_value`,
                    column_key as `key`, extra as `extra`
             from information_schema.columns
             where table_schema = ?
             order by table_name, ordinal_position',
            [$database],
        );

        $grouped = SchemaRows::groupColumns($columns);

        $result = [];

        foreach ($tables as $row) {
            if ($table !== null && $row->name !== $table) {
                continue;
            }

            $result[] = [
                'name' => $row->name,
                'engine' => $row->engine,
                'approx_rows' => (int) $row->approx_rows,
                'collation' => $row->collation,
                'columns' => $grouped[$row->name] ?? [],
            ];
        }

        return ['database' => $database, 'tables' => $result];
    }

    /**
     * Portable fallback used by SQLite test connections.
     *
     * @return array<string, mixed>
     */
    private function schemaFacade(?string $table): array
    {
        $result = [];

        foreach (Schema::getTables() as $row) {
            $name = (string) ($row['name'] ?? '');

            if ($name === '' || ($table !== null && $name !== $table)) {
                continue;
            }

            $columns = array_map(
                static fn (array $column): array => [
                    'name' => $column['name'] ?? null,
                    'type' => $column['type_name'] ?? ($column['type'] ?? null),
                    'nullable' => (bool) ($column['nullable'] ?? false),
                    'default' => $column['default'] ?? null,
                    'key' => null,
                    'extra' => $column['extra'] ?? null,
                ],
                Schema::getColumns($name),
            );

            $result[] = ['name' => $name, 'columns' => $columns];
        }

        return ['database' => DB::connection()->getDatabaseName(), 'tables' => $result];
    }
}
