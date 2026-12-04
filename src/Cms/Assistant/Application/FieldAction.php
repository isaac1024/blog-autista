<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

/**
 * A value the assistant offers for a field of the form, which the editor
 * applies when they choose it, with what the field holds now and why the
 * change is worth making.
 */
final readonly class FieldAction
{
    public function __construct(
        public string $field,
        public string $label,
        public string $value,
        public string $previous,
        public string $reason,
    ) {}
}
