<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\RichText;

/**
 * The conversation the assistant answers, with the resource it is about and the resource it is about,
 * none for the chat of the whole blog.
 */
final readonly class Conversation
{
    /**
     * @param list<ChatMessage> $messages
     */
    public function __construct(
        public array $messages,
        public ?ResourceSnapshot $resource,
    ) {}

    /**
     * Builds the conversation from what the panel sends, once the adapter has
     * stored the documents in the rich text format.
     *
     * @param list<array{role: string, content: string}>                                                                                                                                      $messages
     * @param null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>, selection?: array<string, list<int>>} $resource
     */
    public static function fromPrimitives(array $messages, ?array $resource): self
    {
        return new self(
            array_map(
                static fn (array $message): ChatMessage => new ChatMessage(ChatRole::from($message['role']), $message['content']),
                $messages,
            ),
            null === $resource ? null : new ResourceSnapshot(
                $resource['id'],
                ResourceKind::from($resource['type']),
                $resource['fields'],
                $resource['tags'],
                array_map(static fn (array $content): RichText => RichText::fromArray($content), $resource['contents']),
                $resource['selection'] ?? [],
            ),
        );
    }
}
