<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/** How one model points to another. */
class Relation
{
    /** @param class-string<Model> $class */
    public function __construct(private readonly Model $from, private readonly string $class, private readonly string $key, private readonly bool $many) {}

    /** Add more to the query, such as $user->posts()->query()->where('public', 1). */
    public function query(): Query
    {
        return $this->many ? $this->class::where($this->key, $this->from->id) : $this->class::where('id', $this->from->{$this->key});
    }

    public function load(): mixed
    {
        if (! $this->many && $this->from->{$this->key} === null) {
            return null;
        }

        return $this->many ? $this->query()->get() : $this->query()->first();
    }

    /** @param list<Model> $models */
    public static function loadFor(array $models, string $name): void
    {
        if (! $models) {
            return;
        }
        $relation = method_exists($models[0], $name) ? $models[0]->$name() : null;
        if (! $relation instanceof self) {
            throw new SrouteException($models[0]::class." has no relation called \"$name\".");
        }
        [$here, $there] = $relation->many ? ['id', $relation->key] : [$relation->key, 'id'];
        $ids = array_values(array_unique(array_filter(array_map(fn ($m) => $m->$here, $models), fn ($id) => $id !== null)));
        $found = [];
        foreach ($relation->class::query()->whereIn($there, $ids)->get() as $other) {
            $found[$other->$there][] = $other;
        }
        foreach ($models as $model) {
            $mine = $found[$model->$here] ?? [];
            $model->remember($name, $relation->many ? $mine : ($mine[0] ?? null));
        }
    }
}
