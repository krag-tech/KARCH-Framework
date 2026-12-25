<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Db;
use Krag\Sroute\SrouteException;

/**
 * Builds a query step by step. Names are checked and values are always sent apart from the SQL.
 *
 * @template T of array<string, mixed>|Model
 */
class Query
{
    private const SIGNS = ['=', '!=', '<', '>', '<=', '>='];

    /** @var list<string> */
    private array $where = [];

    /** @var list<mixed> */
    private array $values = [];

    /** @var list<string> */
    private array $order = [];

    private ?int $limit = null;

    private int $skip = 0;

    private bool $everything = false;

    /** @var list<string> */
    private array $with = [];

    /** @param class-string<Model>|null $model */
    public function __construct(private readonly Db $db, private readonly string $table, private readonly ?string $model = null) {}

    /** where('price', 900) or where('price', '<', 900). null works too. */
    public function where(string $column, mixed $sign, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$sign, $value] = ['=', $sign];
        }
        if (! in_array($sign, self::SIGNS, true)) {
            throw new SrouteException('where() knows '.implode(' ', self::SIGNS).'.');
        }
        if ($value === null) {
            if ($sign !== '=' && $sign !== '!=') {
                throw new SrouteException("Nothing is $sign null. Use = or !=.");
            }
            $this->where[] = $this->name($column).($sign === '=' ? ' IS NULL' : ' IS NOT NULL');

            return $this;
        }
        $this->where[] = $this->name($column)." $sign ?";
        $this->values[] = $value;

        return $this;
    }

    /** @param list<mixed> $list */
    public function whereIn(string $column, array $list): static
    {
        // An empty list matches nothing, not everything.
        $this->where[] = $list ? $this->name($column).' IN ('.implode(', ', array_fill(0, count($list), '?')).')' : '1 = 0';
        array_push($this->values, ...array_values($list));

        return $this;
    }

    /** Finds these words in any of the columns. */
    public function search(string $words, string ...$columns): static
    {
        foreach (preg_split('/\s+/u', trim($words), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $this->where[] = '('.implode(' OR ', array_map(fn ($c) => $this->name($c)." LIKE ? ESCAPE '!'", $columns)).')';
            array_push($this->values, ...array_fill(0, count($columns), $like));
        }

        return $this;
    }

    public function order(string $column, string $way = 'asc'): static
    {
        $this->order[] = $this->name($column).(strtolower($way) === 'desc' ? ' DESC' : ' ASC');

        return $this;
    }

    public function limit(int $count, int $skip = 0): static
    {
        [$this->limit, $this->skip] = [max(0, $count), max(0, $skip)];

        return $this;
    }

    /** Loads related records together, so a list of 50 doesn't ask the database 50 more times. */
    public function with(string ...$names): static
    {
        array_push($this->with, ...array_values($names));

        return $this;
    }

    /** @return list<T> */
    public function get(): array
    {
        $sql = 'SELECT * FROM '.$this->name($this->table).$this->conditions().($this->order ? ' ORDER BY '.implode(', ', $this->order) : '');
        if ($this->limit !== null) {
            $sql .= " LIMIT $this->limit".($this->skip ? " OFFSET $this->skip" : '');
        }
        $rows = $this->db->all($sql, $this->values);
        if ($this->model === null) {
            return $rows;
        }
        $models = array_map(fn ($row) => $this->model::fromRow($row), $rows);
        foreach ($this->with as $name) {
            Relation::loadFor($models, $name);
        }

        return $models;
    }

    /** @return T|null */
    public function first(): array|Model|null
    {
        return $this->limit(1, $this->skip)->get()[0] ?? null;
    }

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM '.$this->name($this->table).$this->conditions(), $this->values);
    }

    /** One page of results. The page number comes from ?page= unless you give it. */
    public function pages(int $each = 20, ?int $page = null): Pages
    {
        $page ??= filter_var(App::current()->request->query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => 1_000_000]]);
        $total = $this->count();
        $last = max(1, (int) ceil($total / max(1, $each)));
        $page = min(max(1, $page), $last);

        return new Pages($this->limit($each, ($page - 1) * $each)->get(), $page, $last, $total);
    }

    /** @param array<string, mixed> $changes */
    public function update(array $changes): int
    {
        $this->needsWhere('update');
        if (! $changes) {
            return 0;
        }
        $set = implode(', ', array_map(fn ($c) => $this->name($c).' = ?', array_keys($changes)));

        return $this->db->run('UPDATE '.$this->name($this->table)." SET $set".$this->conditions(), [...array_values($changes), ...$this->values])->rowCount();
    }

    public function delete(): int
    {
        $this->needsWhere('delete');

        return $this->db->run('DELETE FROM '.$this->name($this->table).$this->conditions(), $this->values)->rowCount();
    }

    /** Says that you really mean every row. */
    public function everything(): static
    {
        $this->everything = true;

        return $this;
    }

    private function needsWhere(string $what): void
    {
        if (! $this->where && ! $this->everything) {
            throw new SrouteException("This would $what every row in \"$this->table\". Add where(), or everything() if you mean it.");
        }
        if ($this->limit !== null) {
            throw new SrouteException("$what() can't be used with limit().");
        }
    }

    private function conditions(): string
    {
        return $this->where ? ' WHERE '.implode(' AND ', $this->where) : '';
    }

    private function name(string $name): string
    {
        return Names::quote($this->db, $name);
    }
}
