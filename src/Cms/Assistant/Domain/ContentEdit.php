<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * A correction the assistant proposes for one of the text units of the
 * resource: a fragment to replace, or the whole unit when there is none.
 */
final readonly class ContentEdit
{
    public function __construct(
        public int $text,
        public ?string $find,
        public string $replace,
    ) {}
}
