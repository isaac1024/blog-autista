<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\RichText;

/**
 * The resource an editor has before them, as the panel holds it: the fields
 * of the form, which may differ from what is stored, its tags when it has
 * any, and the rich texts the assistant may revise, keyed by field name.
 */
final readonly class ResourceSnapshot
{
    /**
     * @param array<string, string>    $fields
     * @param list<string>             $tags
     * @param array<string, RichText>  $contents
     * @param array<string, list<int>> $selection the text units the editor selected, keyed by content field
     */
    public function __construct(
        public string $id,
        public ResourceKind $kind,
        public array $fields,
        public array $tags,
        public array $contents,
        public array $selection = [],
    ) {}
}
