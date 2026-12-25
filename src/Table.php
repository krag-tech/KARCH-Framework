<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/** Describes columns, for MySQL, MariaDB, SQLite and PostgreSQL. */
class Table
{
    /** @var list<Column> */
    public array $columns = [];

    /** @var list<list<string>> */
    public array $unique = [];

    public function __construct(private readonly string $driver)
    {
        if (! in_array($driver, ['mysql', 'sqlite', 'pgsql'], true)) {
            throw new SrouteException("Karch doesn't know how to make tables for \"$driver\".");
        }
    }

    public function id(): Column
    {
        return $this->add('id', ['mysql' => 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT', 'pgsql' => 'BIGSERIAL PRIMARY KEY'][$this->driver]);
    }

    public function text(string $name, int $letters = 255): Column
    {
        return $this->add($name, 'VARCHAR('.max(1, $letters).')');
    }

    public function long(string $name): Column
    {
        return $this->add($name, 'TEXT');
    }

    public function int(string $name): Column
    {
        return $this->add($name, $this->driver === 'sqlite' ? 'INTEGER' : 'BIGINT');
    }

    /** For money and other exact numbers. */
    public function number(string $name, int $digits = 12, int $places = 2): Column
    {
        return $this->add($name, "DECIMAL($digits, $places)");
    }

    public function bool(string $name): Column
    {
        return $this->add($name, ['mysql' => 'TINYINT(1)', 'sqlite' => 'INTEGER', 'pgsql' => 'BOOLEAN'][$this->driver]);
    }

    public function date(string $name): Column
    {
        return $this->add($name, 'DATE');
    }

    public function time(string $name): Column
    {
        return $this->add($name, $this->driver === 'pgsql' ? 'TIMESTAMP' : 'DATETIME');
    }

    public function json(string $name): Column
    {
        return $this->add($name, ['mysql' => 'JSON', 'sqlite' => 'TEXT', 'pgsql' => 'JSONB'][$this->driver]);
    }

    /** Points to another table: belongs('users') adds user_id. */
    public function belongs(string $table, ?string $column = null, string $whenGone = 'stop'): Column
    {
        $rule = ['stop' => 'RESTRICT', 'delete' => 'CASCADE', 'clear' => 'SET NULL'][$whenGone] ?? throw new SrouteException("belongs() knows 'stop', 'delete' and 'clear'.");
        $column ??= strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', Names::model($table))).'_id';
        $new = $this->add($column, ['mysql' => 'BIGINT UNSIGNED', 'sqlite' => 'INTEGER', 'pgsql' => 'BIGINT'][$this->driver]);
        $new->points = [Names::check($table), $rule];

        return $whenGone === 'clear' ? $new->null() : $new;
    }

    /** created_at and updated_at */
    public function times(): void
    {
        $this->time('created_at')->null();
        $this->time('updated_at')->null();
    }

    /** No two rows may have the same values in these columns together. */
    public function unique(string ...$columns): void
    {
        $this->unique[] = array_values(array_map(Names::check(...), $columns));
    }

    private function add(string $name, string $type): Column
    {
        return $this->columns[] = new Column(Names::check($name), $type);
    }
}
