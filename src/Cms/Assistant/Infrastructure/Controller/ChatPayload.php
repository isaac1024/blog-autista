<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

/**
 * What the panel sends, as it comes: the conversation, the resource it is
 * about and the token of the form. The factory refuses what is not a
 * conversation about a resource the editor can store.
 */
final readonly class ChatPayload
{
    /**
     * @param array<array-key, mixed>      $messages
     * @param null|array<array-key, mixed> $resource
     */
    public function __construct(
        public array $messages = [],
        public ?array $resource = null,
    ) {}
}
