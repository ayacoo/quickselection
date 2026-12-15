<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Navigation;

final readonly class NeighbourRecord
{
    public function __construct(
        public int $uid,
        public string $title,
    ) {}
}
