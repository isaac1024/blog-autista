<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * One editable unit as it is before and after the correction, with the
 * reason the model gave and whether applying it drops marks or links.
 */
final readonly class ContentChange
{
    public function __construct(
        public int $text,
        public string $before,
        public string $after,
        public string $reason,
        public bool $losesFormatting,
    ) {}
}
