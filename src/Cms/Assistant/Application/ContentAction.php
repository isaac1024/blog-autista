<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Shared\Domain\RichText\RichText;

/**
 * The content of a field of the resource with the corrections applied,
 * ready for the editor to replace the document they are editing.
 */
final readonly class ContentAction
{
    public function __construct(
        public string $field,
        public string $label,
        public RichText $content,
    ) {}
}
