<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Cms\Assistant\Domain\ContentChange;
use Shared\Domain\RichText\RichText;

/**
 * The content of a field with the corrections applied, ready for the editor
 * to replace the document they are editing, with what each change touches
 * and why.
 */
final readonly class ContentAction
{
    /**
     * @param list<ContentChange> $changes
     */
    public function __construct(
        public string $field,
        public string $label,
        public string $reason,
        public RichText $content,
        public array $changes,
    ) {}
}
