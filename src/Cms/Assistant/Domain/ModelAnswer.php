<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * What the model answered: the words people read, and the block of actions
 * it prepared, already taken apart from them.
 */
final readonly class ModelAnswer
{
    /**
     * @param list<array<array-key, mixed>> $actions
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function __construct(
        public string $text,
        public array $actions,
        public bool $invalidActions,
        public bool $imageMissing = false,
    ) {}
}
