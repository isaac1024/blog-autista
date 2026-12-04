<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Domain\ResourceKind;
use Shared\Domain\RichText\InvalidRichText;
use Shared\Domain\RichText\RichText;
use Shared\Infrastructure\RichText\TiptapRichText;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Reads what the panel sends into the primitives the use case builds its
 * conversation from, refusing what is not a conversation about a resource the
 * editor can store.
 */
final readonly class ChatInputFactory
{
    private const int MAX_MESSAGES = 12;

    private const int MAX_MESSAGE = 8000;

    private const int MAX_CONTENT = 2_000_000;

    private const int MAX_FIELD = 2000;

    private const int MAX_TAGS = 50;

    public function __construct(private TiptapRichText $tiptapRichText) {}

    public function create(ChatPayload $payload): ChatInput
    {
        $resource = $this->resource($payload->resource);

        if (null !== $resource) {
            $resource['selection'] = new SelectionInput()->create($payload->selection, $resource);
        } elseif (null !== $payload->selection && [] !== $payload->selection) {
            throw new UnprocessableEntityHttpException('A selection needs a resource with content.');
        }

        return new ChatInput(
            $this->messages($payload->messages),
            $resource,
            $payload->thinking ? Reasoning::On : Reasoning::Off,
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     *
     * @return list<array{role: string, content: string}>
     */
    private function messages(array $raw): array
    {
        $messages = [];

        foreach ($raw as $message) {
            if (!\is_array($message)) {
                throw new UnprocessableEntityHttpException('A message must be an object.');
            }

            $role = $message['role'] ?? null;
            $content = $message['content'] ?? null;

            if (!\is_string($role) || !\is_string($content) || '' === trim($content) || mb_strlen($content) > self::MAX_MESSAGE) {
                throw new UnprocessableEntityHttpException('A message needs a role and a text within its limits.');
            }

            ChatRole::tryFrom($role) ?? throw new UnprocessableEntityHttpException('The role of a message is unknown.');
            $messages[] = ['role' => $role, 'content' => $content];
        }

        if ([] === $messages) {
            throw new UnprocessableEntityHttpException('A message is needed.');
        }

        if (\count($messages) > self::MAX_MESSAGES) {
            $messages = \array_slice($messages, -self::MAX_MESSAGES);
        }

        if (ChatRole::User->value !== $messages[\count($messages) - 1]['role']) {
            throw new UnprocessableEntityHttpException('The conversation must end with a message of the editor.');
        }

        return $messages;
    }

    /**
     * @param null|array<array-key, mixed> $raw
     *
     * @return null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>}
     */
    private function resource(?array $raw): ?array
    {
        if (null === $raw) {
            return null;
        }

        $kind = \is_string($raw['type'] ?? null) ? ResourceKind::tryFrom($raw['type']) : null;

        if (null === $kind) {
            throw new UnprocessableEntityHttpException('The resource is not one the assistant knows.');
        }

        return [
            'id' => $this->id($raw['id'] ?? null),
            'type' => $kind->value,
            'fields' => $this->fields($raw['fields'] ?? null, $kind),
            'tags' => $this->tags($raw['tags'] ?? null),
            'contents' => $this->contents($raw['contents'] ?? null, $kind),
        ];
    }

    private function id(mixed $raw): string
    {
        if (!\is_string($raw) || '' === trim($raw) || mb_strlen($raw) > 80) {
            throw new UnprocessableEntityHttpException('The resource needs its id.');
        }

        return trim($raw);
    }

    /**
     * @return array<string, string>
     */
    private function fields(mixed $raw, ResourceKind $kind): array
    {
        if (null === $raw) {
            return [];
        }

        if (!\is_array($raw)) {
            throw new UnprocessableEntityHttpException('The fields of the resource must be an object.');
        }

        $names = $kind->fields();
        $fields = [];

        foreach ($raw as $name => $value) {
            if (!\is_string($name) || !\is_string($value) || !\in_array($name, $names, true)) {
                continue;
            }

            $fields[$name] = mb_substr(trim($value), 0, self::MAX_FIELD);
        }

        return $fields;
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    private function contents(mixed $raw, ResourceKind $kind): array
    {
        if (null === $raw) {
            return [];
        }

        if (!\is_array($raw)) {
            throw new UnprocessableEntityHttpException('The contents of the resource must be an object.');
        }

        $contents = [];

        foreach ($raw as $field => $content) {
            if (!\is_string($field) || !$kind->isContentField($field)) {
                continue;
            }

            if (!\is_string($content) || '' === $content || \strlen($content) > self::MAX_CONTENT) {
                throw new UnprocessableEntityHttpException('The content of the resource is missing or too large.');
            }

            try {
                $contents[$field] = RichText::fromArray($this->tiptapRichText->toStored($content))->toArray();
            } catch (InvalidRichText $error) {
                throw new UnprocessableEntityHttpException('The content is not a document the editor can store.', $error);
            }
        }

        return $contents;
    }

    /**
     * @return list<string>
     */
    private function tags(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $tags = [];

        foreach ($raw as $tag) {
            if (!\is_string($tag) || '' === trim($tag)) {
                continue;
            }

            $tags[] = mb_substr(trim($tag), 0, 80);

            if (\count($tags) >= self::MAX_TAGS) {
                break;
            }
        }

        return array_values(array_unique($tags));
    }
}
