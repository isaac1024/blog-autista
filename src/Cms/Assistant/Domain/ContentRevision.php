<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\RichText;

/**
 * The document after all the corrections, and what each of them changed as
 * the server computed it, not as the model described it.
 */
final readonly class ContentRevision
{
    /**
     * @param list<ContentChange> $changes
     */
    public function __construct(
        public RichText $content,
        public array $changes,
    ) {}
}
