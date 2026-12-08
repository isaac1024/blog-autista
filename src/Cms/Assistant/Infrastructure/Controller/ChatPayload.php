<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

/**
 * What the panel sends, as it comes: the conversation, the resource it is
 * about, the model the editor chose from the list, whether the editor asked
 * it to reason and the token of the form. The factory refuses what is not a
 * conversation about a resource the editor can store.
 *
 * A flag here is the value of the reasoning checkbox as it arrives, not a
 * sign of a method doing two jobs.
 *
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 */
final readonly class ChatPayload
{
    /**
     * @param array<array-key, mixed>      $messages
     * @param null|array<array-key, mixed> $resource
     * @param null|array<array-key, mixed> $selection the blocks the editor selected in a rich text, if any
     */
    public function __construct(
        public array $messages = [],
        public ?array $resource = null,
        public bool $thinking = false,
        public ?array $selection = null,
        public ?string $model = null,
    ) {}
}
