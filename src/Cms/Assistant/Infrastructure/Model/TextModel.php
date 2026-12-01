<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatMessage;

/**
 * A model that takes a system prompt and a conversation and answers with
 * words, without knowing what the assistant asks of it.
 */
interface TextModel
{
    /**
     * @param list<ChatMessage> $messages
     * @param null|string       $imagePath the file of the image being edited, when there is one
     */
    public function reply(string $systemPrompt, array $messages, ?string $imagePath = null): string;
}
