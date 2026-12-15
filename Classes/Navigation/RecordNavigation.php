<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Navigation;

/**
 * Position of a record within its sibling group, plus its nearest editable neighbours.
 */
final readonly class RecordNavigation
{
    public function __construct(
        public string $table,
        public int $position,
        public int $total,
        public ?NeighbourRecord $previous,
        public ?NeighbourRecord $next,
    ) {}
}
