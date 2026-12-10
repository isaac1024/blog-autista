<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ModelAnswer;

/**
 * Reads the answer of the model: its words and its actions. A server that
 * supports structured output sends the object directly; a server that does
 * not can still answer with the object, or with the old action block. None
 * of those technical payloads ever reaches the editor as words.
 */
final readonly class ActionExtractor
{
    private const string NAMED_PATTERN = '/\R?```assistant-actions[ \t]*\R(?<json>.*?)\R```/s';

    private const string JSON_PATTERN = '/\R?```json[ \t]*\R(?<json>\{.*?"actions".*?\})\R```/s';

    public function extract(string $raw): ModelAnswer
    {
        $raw = trim($raw);

        if ('' === $raw) {
            return new ModelAnswer('', [], false);
        }

        $decoded = self::decode($raw);

        if (\is_array($decoded)) {
            if (!\is_string($decoded['reply'] ?? null)) {
                if (str_starts_with($raw, '```') && \is_array($decoded['actions'] ?? null)) {
                    return self::answer('', $decoded['actions']);
                }

                return new ModelAnswer('', [], true);
            }

            $text = trim($decoded['reply']);

            if (!\is_array($decoded['actions'] ?? null)) {
                return new ModelAnswer($text, [], true);
            }

            return self::answer($text, $decoded['actions']);
        }

        $legacy = self::legacy($raw);

        if (null !== $legacy) {
            return $legacy;
        }

        if (self::looksTechnical($raw)) {
            return new ModelAnswer('', [], true);
        }

        // Ollama Cloud does not enforce the schema. A plain answer is still
        // useful, but it simply cannot offer anything to apply.
        return new ModelAnswer($raw, [], false);
    }

    /**
     * @param array<array-key, mixed> $rawActions
     */
    private static function answer(string $text, array $rawActions): ModelAnswer
    {
        $actions = [];
        $invalid = false;

        foreach ($rawActions as $action) {
            if (!\is_array($action)) {
                $invalid = true;
                continue;
            }

            $actions[] = $action;
        }

        return new ModelAnswer($text, $actions, $invalid);
    }

    private static function legacy(string $raw): ?ModelAnswer
    {
        $matches = [];

        foreach ([self::NAMED_PATTERN, self::JSON_PATTERN] as $pattern) {
            if (1 === preg_match($pattern, $raw, $candidate, \PREG_OFFSET_CAPTURE)) {
                $matches = $candidate;
                break;
            }
        }

        if ([] === $matches) {
            return null;
        }

        $block = $matches[0][0];
        $offset = $matches[0][1];
        $before = trim(substr($raw, 0, $offset));
        $after = trim(substr($raw, $offset + \strlen($block)));
        $text = implode("\n\n", array_values(array_filter([$before, $after], static fn (string $part): bool => '' !== $part)));
        $decoded = self::decode($matches['json'][0]);

        if (!\is_array($decoded) || !\is_array($decoded['actions'] ?? null)) {
            return new ModelAnswer($text, [], true);
        }

        return self::answer($text, $decoded['actions']);
    }

    /**
     * A model without native structured output sometimes wraps its object in
     * a code fence. It is still read as JSON, never shown as words.
     *
     * @return null|array<array-key, mixed>
     */
    private static function decode(string $raw): ?array
    {
        if (str_starts_with($raw, '```')) {
            $raw = (string) preg_replace('/^```[a-zA-Z-]*[ \t]*\R?|\R?```$/s', '', $raw);
        }

        try {
            $decoded = json_decode(trim($raw), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($decoded) ? $decoded : null;
    }

    private static function looksTechnical(string $raw): bool
    {
        if (str_contains($raw, 'assistant-actions')
            || 1 === preg_match('/"(?:reply|actions|field)"\s*:/', $raw)) {
            return true;
        }

        // A brace starts an object; a quoted answer, a backtick or a bracket
        // are ordinary prose unless they carry the keys of an action payload.
        if (str_starts_with($raw, '{')) {
            return true;
        }

        if (str_starts_with($raw, '```')) {
            return 1 === preg_match('/^```(?:json|assistant-actions)?[ \t]*\R?[\[{]/s', $raw);
        }

        return str_starts_with($raw, '[')
            && 1 === preg_match('/^\s*\[\s*\{/', $raw);
    }
}
