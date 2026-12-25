<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Db;

/** Makes and changes tables. */
class Schema
{
    private readonly string $driver;

    public function __construct(public readonly Db $db)
    {
        $this->driver = Names::driver($db);
    }

    /** @param callable(Table): void $describe */
    public function create(string $name, callable $describe): void
    {
        $describe($table = new Table($this->driver));
        $parts = array_map($this->column(...), $table->columns);
        foreach ($table->columns as $c) {
            if ($c->points) {
                $parts[] = 'FOREIGN KEY ('.$this->q($c->name).') REFERENCES '.$this->q($c->points[0]).' ('.$this->q('id').') ON DELETE '.$c->points[1];
            }
        }
        foreach ($table->unique as $columns) {
            $parts[] = 'UNIQUE ('.implode(', ', array_map($this->q(...), $columns)).')';
        }
        $this->db->run('CREATE TABLE '.$this->q($name).' ('.implode(', ', $parts).')'.($this->driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        $this->indexes($name, $table);
    }

    /** Adds columns to a table that exists. @param callable(Table): void $describe */
    public function add(string $name, callable $describe): void
    {
        $describe($table = new Table($this->driver));
        foreach ($table->columns as $c) {
            $points = $c->points ? ' REFERENCES '.$this->q($c->points[0]).' ('.$this->q('id').') ON DELETE '.$c->points[1] : '';
            // MySQL ignores REFERENCES written next to a column.
            $this->db->run('ALTER TABLE '.$this->q($name).' ADD COLUMN '.$this->column($c, false).($this->driver === 'mysql' ? '' : $points));
            if ($points !== '' && $this->driver === 'mysql') {
                $this->db->run('ALTER TABLE '.$this->q($name).' ADD FOREIGN KEY ('.$this->q($c->name).')'.$points);
            }
            if ($c->isUnique) {
                $this->db->run('CREATE UNIQUE INDEX '.$this->index($name, [$c->name], 'unique').' ON '.$this->q($name).' ('.$this->q($c->name).')');
            }
        }
        $this->indexes($name, $table);
    }

    public function drop(string $name): void
    {
        $this->db->run('DROP TABLE IF EXISTS '.$this->q($name));
    }

    public function dropColumn(string $table, string $column): void
    {
        $this->db->run('ALTER TABLE '.$this->q($table).' DROP COLUMN '.$this->q($column));
    }

    private function column(Column $c, bool $withUnique = true): string
    {
        if ($c->name === 'id') {
            return $this->q('id').' '.$c->type;
        }
        $default = '';
        if ($c->hasDefault) {
            $default = ' DEFAULT '.match (true) {
                is_bool($c->default) => $this->driver === 'pgsql' ? ($c->default ? 'TRUE' : 'FALSE') : (int) $c->default,
                is_string($c->default) => $this->db->pdo()->quote($c->default),
                default => (string) $c->default,
            };
        }

        return $this->q($c->name).' '.$c->type.($c->empty ? ' NULL' : ' NOT NULL').$default.($withUnique && $c->isUnique ? ' UNIQUE' : '');
    }

    private function indexes(string $name, Table $table): void
    {
        foreach ($table->columns as $c) {
            if ($c->isIndexed || ($c->points && $this->driver !== 'mysql')) {
                $this->db->run('CREATE INDEX '.$this->index($name, [$c->name], 'index').' ON '.$this->q($name).' ('.$this->q($c->name).')');
            }
        }
    }

    /** @param list<string> $columns */
    private function index(string $table, array $columns, string $end): string
    {
        $name = $table.'_'.implode('_', $columns).'_'.$end;

        return $this->q(strlen($name) > 60 ? substr($name, 0, 40).'_'.substr(hash('sha256', $name), 0, 12) : $name);
    }

    private function q(string $name): string
    {
        return Names::quote($this->db, $name);
    }
}
