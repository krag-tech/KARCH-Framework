<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Request;
use Krag\Sroute\SafeHtml;

/**
 * @implements \IteratorAggregate<int, mixed>
 */
class Pages implements \Countable, \IteratorAggregate, \JsonSerializable
{
    /** @param list<mixed> $items */
    public function __construct(public readonly array $items, public readonly int $page, public readonly int $last, public readonly int $total) {}

    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function links(Request $request): SafeHtml|string
    {
        if ($this->last === 1) {
            return '';
        }
        $to = fn (int $page) => htmlspecialchars($request->base.$request->path.'?'.http_build_query(['page' => $page] + $request->query), ENT_QUOTES);

        return new SafeHtml('<nav class="pages" aria-label="Pages">'
            .($this->page > 1 ? '<a href="'.$to($this->page - 1).'" rel="prev">Previous</a> ' : '')
            ."<span>Page $this->page of $this->last</span>"
            .($this->page < $this->last ? ' <a href="'.$to($this->page + 1).'" rel="next">Next</a>' : '').'</nav>');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['items' => $this->items, 'page' => $this->page, 'last' => $this->last, 'total' => $this->total];
    }
}
