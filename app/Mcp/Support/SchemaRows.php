<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Maps `information_schema.columns` rows into the shape `db_schema` returns.
 */
final class SchemaRows
{
    /**
     * Group column rows by table name.
     *
     * The rows are PDO result objects from an aliased query, so the property
     * names below are the aliases, not MySQL's upper-case column names.
     *
     * @param  list<object>  $columns
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupColumns(array $columns): array
    {
        $grouped = [];

        foreach ($columns as $column) {
            $grouped[(string) $column->table_name][] = [
                'name' => $column->name,
                'type' => $column->type,
                'nullable' => strtoupper((string) $column->nullable) === 'YES',
                'default' => $column->default_value,
                'key' => $column->key,
                'extra' => $column->extra,
            ];
        }

        return $grouped;
    }
}
