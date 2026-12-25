<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/**
 * One row of a table.
 *
 * @implements \ArrayAccess<string, mixed>
 *
 * @property int|string|null $id
 */
abstract class Model implements \ArrayAccess, \JsonSerializable
{
    /** The table's name. */
    protected static string $table = '';

    /** Columns that create() and update() may set. Anything else is refused.
     * @var list<string> */
    protected static array $fields = [];

    /** Columns that are never sent as JSON.
     * @var list<string> */
    protected static array $hidden = [];

    /** Turns columns into 'int', 'float', 'bool' or 'json'.
     * @var array<string, string> */
    protected static array $types = [];

    /** Whether the table has created_at and updated_at. */
    protected static bool $times = true;

    /** @var array<string, mixed> */
    private array $row = [];

    /** @var array<string, mixed> */
    private array $changed = [];

    /** @var array<string, mixed> */
    private array $related = [];

    final public function __construct() {}

    public static function query(): Query
    {
        if (static::$table === '') {
            throw new SrouteException('Set $table in '.static::class.'.');
        }

        return new Query(App::current()->db(), static::$table, static::class);
    }

    public static function find(int|string $id): ?static
    {
        return static::query()->where('id', $id)->first();
    }

    public static function where(string $column, mixed $sign, mixed $value = null): Query
    {
        return func_num_args() === 2 ? static::query()->where($column, $sign) : static::query()->where($column, $sign, $value);
    }

    /** @return list<static> */
    public static function all(): array
    {
        return static::query()->get();
    }

    /** @param array<string, mixed> $values */
    public static function create(array $values): static
    {
        return (new static)->fill($values)->save();
    }

    /** @param array<string, mixed> $values */
    public function update(array $values): static
    {
        return $this->fill($values)->save();
    }

    /** @param array<string, mixed> $values */
    private function fill(array $values): static
    {
        foreach ($values as $name => $value) {
            if (! in_array($name, static::$fields, true)) {
                throw new SrouteException("\"$name\" isn't in \$fields of ".static::class.'. Add it there, or set it by itself if visitors must not choose it.');
            }
            $this->__set($name, $value);
        }

        return $this;
    }

    public function save(): static
    {
        $now = date('Y-m-d H:i:s');
        if (static::$times && ($this->changed || ! $this->row)) {
            $this->changed += ['updated_at' => $now] + ($this->row ? [] : ['created_at' => $now]);
        }
        $db = App::current()->db();
        if (! $this->row) {
            $id = $db->insert(static::$table, $this->changed);
            // Read it back, so defaults from the database are here too.
            $this->row = $db->find(static::$table, $this->changed['id'] ?? $id) ?? $this->changed;
        } elseif ($this->changed) {
            $db->update(static::$table, $this->row['id'], $this->changed);
            $this->row = $this->changed + $this->row;
        }
        $this->changed = $this->related = [];

        return $this;
    }

    public function delete(): void
    {
        if (isset($this->row['id'])) {
            App::current()->db()->delete(static::$table, $this->row['id']);
            $this->row = [];
        }
    }

    /** @param class-string<Model> $class */
    protected function belongsTo(string $class, string $key): Relation
    {
        return new Relation($this, $class, Names::check($key), false);
    }

    /** @param class-string<Model> $class */
    protected function hasMany(string $class, string $key): Relation
    {
        return new Relation($this, $class, Names::check($key), true);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): static
    {
        $model = new static;
        $model->row = $row;

        return $model;
    }

    /** @internal */
    public function remember(string $name, mixed $value): void
    {
        $this->related[$name] = $value;
    }

    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->changed) || array_key_exists($name, $this->row)) {
            $value = array_key_exists($name, $this->changed) ? $this->changed[$name] : $this->row[$name];

            return $value === null ? null : match (static::$types[$name] ?? '') {
                'int' => (int) $value,
                'float' => (float) $value,
                'bool' => (bool) $value,
                'json' => json_decode((string) $value, true),
                default => $value,
            };
        }
        if (array_key_exists($name, $this->related)) {
            return $this->related[$name];
        }
        if (method_exists($this, $name) && (new \ReflectionMethod($this, $name))->getNumberOfParameters() === 0 && (string) (new \ReflectionMethod($this, $name))->getReturnType() === Relation::class) {
            return $this->related[$name] = $this->$name()->load();
        }

        return null;
    }

    public function __set(string $name, mixed $value): void
    {
        $this->changed[$name] = (static::$types[$name] ?? '') === 'json' && $value !== null ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $value;
    }

    public function __isset(string $name): bool
    {
        return $this->__get($name) !== null;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->__get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->__set((string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->__set((string) $offset, null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $names = array_diff(array_keys($this->changed + $this->row), static::$hidden);

        return array_combine($names, array_map($this->__get(...), $names)) + array_diff_key($this->related, array_flip(static::$hidden));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
