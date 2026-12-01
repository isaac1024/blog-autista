<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ModelAnswer;

/**
 * Reads the block of actions the prompt asks the model to put at the end of
 * its answer, and leaves the words people read without it.
 */
final readonly class ActionExtractor
{
    /**
     * A block named as the prompt asks for is read even when it does not carry
     * actions, so it never reaches the editor as words. A plain JSON block is
     * read only when it says actions, as the model may show other JSON.
     */
    private const string NAMED_PATTERN = '/\R?```assistant-actions[ \t]*\R(?<json>.*?)\R```/s';

    private const string JSON_PATTERN = '/\R?```json[ \t]*\R(?<json>\{.*?"actions".*?\})\R```/s';

    public function extract(string $raw): ModelAnswer
    {
        $raw = trim($raw);
        $matches = [];

        foreach ([self::NAMED_PATTERN, self::JSON_PATTERN] as $pattern) {
            if (1 === preg_match($pattern, $raw, $candidate, \PREG_OFFSET_CAPTURE)) {
                $matches = $candidate;
                break;
            }
        }

        if ([] === $matches) {
            return new ModelAnswer($raw, [], false);
        }

        $block = $matches[0][0];
        $offset = $matches[0][1];
        $before = trim(substr($raw, 0, $offset));
        $after = trim(substr($raw, $offset + \strlen($block)));
        $text = implode("\n\n", array_values(array_filter([$before, $after], static fn (string $part): bool => '' !== $part)));

        try {
            $decoded = json_decode($matches['json'][0], true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new ModelAnswer($text, [], true);
        }

        if (!\is_array($decoded) || !\is_array($decoded['actions'] ?? null)) {
            return new ModelAnswer($text, [], true);
        }

        $actions = [];
        $invalid = false;

        foreach ($decoded['actions'] as $action) {
            if (!\is_array($action)) {
                $invalid = true;
                continue;
            }

            $actions[] = $action;
        }

        return new ModelAnswer($text, $actions, $invalid);
    }
}
