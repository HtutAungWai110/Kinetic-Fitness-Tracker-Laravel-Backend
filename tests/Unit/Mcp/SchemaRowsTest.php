<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp;

use App\Mcp\Support\SchemaRows;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SchemaRowsTest extends TestCase
{
    /**
     * @return stdClass The shape the aliased information_schema query returns.
     */
    private function column(
        string $table,
        string $name,
        string $type,
        string $nullable = 'NO',
        ?string $default = null,
        string $key = '',
        string $extra = '',
    ): stdClass {
        $row = new stdClass;
        $row->table_name = $table;
        $row->name = $name;
        $row->type = $type;
        $row->nullable = $nullable;
        $row->default_value = $default;
        $row->key = $key;
        $row->extra = $extra;

        return $row;
    }

    public function test_columns_are_grouped_by_table(): void
    {
        $grouped = SchemaRows::groupColumns([
            $this->column('users', 'id', 'bigint unsigned', 'NO', null, 'PRI', 'auto_increment'),
            $this->column('users', 'email', 'varchar(255)', 'NO', null, 'UNI'),
            $this->column('workouts', 'user_id', 'bigint unsigned', 'NO', null, 'MUL'),
        ]);

        $this->assertSame(['users', 'workouts'], array_keys($grouped));
        $this->assertCount(2, $grouped['users']);
        $this->assertSame('email', $grouped['users'][1]['name']);
        $this->assertSame('user_id', $grouped['workouts'][0]['name']);
    }

    public function test_nullability_and_defaults_are_normalised(): void
    {
        $grouped = SchemaRows::groupColumns([
            $this->column('workouts', 'notes', 'text', 'YES'),
            $this->column('workouts', 'distance_m', 'int unsigned', 'NO', '0'),
        ]);

        $this->assertTrue($grouped['workouts'][0]['nullable']);
        $this->assertNull($grouped['workouts'][0]['default']);
        $this->assertFalse($grouped['workouts'][1]['nullable']);
        $this->assertSame('0', $grouped['workouts'][1]['default']);
    }

    public function test_no_columns_yields_no_tables(): void
    {
        $this->assertSame([], SchemaRows::groupColumns([]));
    }
}
