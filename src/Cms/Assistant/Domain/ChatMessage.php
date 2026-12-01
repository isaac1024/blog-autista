<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * One turn of the conversation, as the model reads it.
 */
final readonly class ChatMessage
{
    public function __construct(
        public ChatRole $role,
        public string $content,
    ) {}
}
