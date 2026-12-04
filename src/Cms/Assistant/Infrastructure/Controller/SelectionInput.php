<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\ContentUnits;
use Cms\Assistant\Domain\ResourceKind;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Reads the blocks the editor selected in a rich text, refusing a selection
 * that names a field or a block the resource does not have.
 */
final readonly class SelectionInput
{
    private const int MAX_SELECTED = 200;

    /**
     * @param null|array<array-key, mixed>                                                                                                         $raw
     * @param array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>} $resource
     *
     * @return array<string, list<int>>
     */
    public function create(?array $raw, array $resource): array
    {
        if (null === $raw || [] === $raw) {
            return [];
        }

        $field = $raw['field'] ?? null;
        $texts = $raw['texts'] ?? null;

        if (!\is_string($field) || !\is_array($texts)) {
            throw new UnprocessableEntityHttpException('The selection must name a field and its blocks.');
        }

        if ([] === $texts) {
            return [];
        }

        $content = $this->content($field, $resource);
        $selected = $this->selected($texts, $this->indexes($content));

        return [] === $selected ? [] : [$field => $selected];
    }

    /**
     * @param array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>} $resource
     *
     * @return array{version: int, blocks: list<array<string, mixed>>}
     */
    private function content(string $field, array $resource): array
    {
        $kind = ResourceKind::from($resource['type']);

        if (!\in_array($field, $kind->contentFields(), true) || !isset($resource['contents'][$field])) {
            throw new UnprocessableEntityHttpException('The selection is not over a content field of the resource.');
        }

        $content = $resource['contents'][$field];
        $blocks = $content['blocks'] ?? null;

        if (!\is_int($content['version'] ?? null) || !\is_array($blocks) || !array_is_list($blocks)) {
            throw new UnprocessableEntityHttpException('The content of the resource is not one the editor can store.');
        }

        $document = [];

        foreach ($blocks as $block) {
            if (!\is_array($block)) {
                throw new UnprocessableEntityHttpException('The content of the resource is not one the editor can store.');
            }

            $unit = [];

            foreach ($block as $key => $value) {
                if (\is_string($key)) {
                    $unit[$key] = $value;
                }
            }

            $document[] = $unit;
        }

        return ['version' => $content['version'], 'blocks' => $document];
    }

    /**
     * @param array{version: int, blocks: list<array<string, mixed>>} $content
     *
     * @return list<int>
     */
    private function indexes(array $content): array
    {
        $indexes = [];

        foreach (ContentUnits::units($content) as $unit) {
            if (\is_int($unit['index'] ?? null)) {
                $indexes[] = $unit['index'];
            }
        }

        return $indexes;
    }

    /**
     * @param array<array-key, mixed> $texts
     * @param list<int>               $valid
     *
     * @return list<int>
     */
    private function selected(array $texts, array $valid): array
    {
        $selected = [];

        foreach ($texts as $text) {
            if (!\is_int($text) || !\in_array($text, $valid, true)) {
                throw new UnprocessableEntityHttpException('The selection names a block the content does not have.');
            }

            if (\count($selected) >= self::MAX_SELECTED) {
                throw new UnprocessableEntityHttpException('The selection has too many blocks.');
            }

            $selected[$text] = true;
        }

        $selected = array_keys($selected);
        sort($selected);

        return $selected;
    }
}
