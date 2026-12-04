<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\Reasoning;

/**
 * What the panel sent, once the adapter has checked it and stored the
 * documents in the rich text format: the primitives the use case builds its
 * own conversation from.
 */
final readonly class ChatInput
{
    /**
     * @param list<array{role: string, content: string}>                                                                                                                                      $messages
     * @param null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>, selection?: array<string, list<int>>} $resource
     */
    public function __construct(
        public array $messages,
        public ?array $resource,
        public Reasoning $reasoning = Reasoning::Off,
    ) {}
}
