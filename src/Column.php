<?php

declare(strict_types=1);

namespace Krag\Karch;

class Column
{
    public bool $empty = false;

    public bool $isUnique = false;

    public bool $isIndexed = false;

    public bool $hasDefault = false;

    public string|int|float|bool|null $default = null;

    /** @var array{string, string}|null */
    public ?array $points = null;

    public function __construct(public readonly string $name, public readonly string $type) {}

    /** The column may be empty. */
    public function null(): static
    {
        $this->empty = true;

        return $this;
    }

    public function default(string|int|float|bool $value): static
    {
        [$this->hasDefault, $this->default] = [true, $value];

        return $this;
    }

    public function unique(): static
    {
        $this->isUnique = true;

        return $this;
    }

    /** Makes searching by this column fast. */
    public function index(): static
    {
        $this->isIndexed = true;

        return $this;
    }
}
