<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * The text units of a stored rich text, in the order the model refers to
 * them: each paragraph, heading, list item, quote paragraph, callout
 * paragraph and table cell, with the block that holds it.
 *
 * Its walk is also what applies corrections, so the number a model quotes
 * and the number an edit targets are the same.
 *
 * It names the kind of each unit, never how it is said to the model: those
 * words belong to the prompt.
 */
final class ContentUnits
{
    private function __construct() {}

    /**
     * @param array{version: int, blocks: list<array<string, mixed>>} $stored
     *
     * @return list<array<string, mixed>>
     */
    public static function units(array $stored): array
    {
        $units = [];

        self::walk($stored, static function (int $index, array $unit, array $runs) use (&$units): array {
            $units[] = ['index' => $index] + $unit + ['runs' => $runs];

            return $runs;
        });

        return $units;
    }

    /**
     * @param array{version: int, blocks: list<array<string, mixed>>}                                           $stored
     * @param callable(int, array<string, mixed>, list<array<array-key, mixed>>): list<array<array-key, mixed>> $map
     *
     * @return array{version: int, blocks: list<array<string, mixed>>}
     */
    public static function map(array $stored, callable $map): array
    {
        return self::walk($stored, static fn (int $index, array $unit, array $runs): array => $map($index, $unit, $runs));
    }

    /**
     * @param array{version: int, blocks: list<array<string, mixed>>}                                           $stored
     * @param callable(int, array<string, mixed>, list<array<array-key, mixed>>): list<array<array-key, mixed>> $visit
     *
     * @return array{version: int, blocks: list<array<string, mixed>>}
     */
    private static function walk(array $stored, callable $visit): array
    {
        $index = 0;
        $blocks = [];

        foreach ($stored['blocks'] as $block) {
            $blocks[] = self::walkBlock($block, $visit, $index);
        }

        return ['version' => $stored['version'], 'blocks' => $blocks];
    }

    /**
     * @param array<string, mixed>                                                                              $block
     * @param callable(int, array<string, mixed>, list<array<array-key, mixed>>): list<array<array-key, mixed>> $visit
     *
     * @return array<string, mixed>
     */
    private static function walkBlock(array $block, callable $visit, int &$index): array
    {
        $type = \is_string($block['type'] ?? null) ? $block['type'] : '';

        switch ($type) {
            case 'paragraph':
                $block['text'] = $visit($index++, ['type' => 'paragraph'], self::runs($block['text'] ?? null));

                return $block;

            case 'heading':
                $level = \is_int($block['level'] ?? null) ? $block['level'] : 2;
                $block['text'] = $visit($index++, ['type' => 'heading', 'level' => $level], self::runs($block['text'] ?? null));

                return $block;

            case 'quote':
                $paragraphs = self::list($block['paragraphs'] ?? null);

                foreach (array_keys($paragraphs) as $paragraph) {
                    $paragraphs[$paragraph] = $visit($index++, ['type' => 'quote'], self::runs($paragraphs[$paragraph]));
                }

                $block['paragraphs'] = $paragraphs;

                return $block;

            case 'callout':
                $variant = \is_string($block['variant'] ?? null) ? $block['variant'] : null;
                $paragraphs = self::list($block['paragraphs'] ?? null);

                foreach (array_keys($paragraphs) as $paragraph) {
                    $paragraphs[$paragraph] = $visit($index++, ['type' => 'callout', 'variant' => $variant], self::runs($paragraphs[$paragraph]));
                }

                $block['paragraphs'] = $paragraphs;

                return $block;

            case 'list':
                $ordered = 'ordered' === ($block['style'] ?? null);
                $items = self::list($block['items'] ?? null);

                foreach (array_keys($items) as $item) {
                    $items[$item] = $visit($index++, ['type' => 'list', 'ordered' => $ordered], self::runs($items[$item]));
                }

                $block['items'] = $items;

                return $block;

            case 'table':
                return self::table($block, $visit, $index);

            default:
                return $block;
        }
    }

    /**
     * @param array<string, mixed>                                                                              $block
     * @param callable(int, array<string, mixed>, list<array<array-key, mixed>>): list<array<array-key, mixed>> $visit
     *
     * @return array<string, mixed>
     */
    private static function table(array $block, callable $visit, int &$index): array
    {
        $header = self::list($block['header'] ?? null);

        foreach (array_keys($header) as $column) {
            $header[$column] = $visit($index++, ['type' => 'table_header', 'column' => $column + 1], self::runs($header[$column]));
        }

        $block['header'] = $header;
        $rows = self::list($block['rows'] ?? null);

        foreach (array_keys($rows) as $row) {
            $cells = self::list($rows[$row]);

            foreach (array_keys($cells) as $column) {
                $cells[$column] = $visit($index++, ['type' => 'table_cell', 'row' => $row + 1, 'column' => $column + 1], self::runs($cells[$column]));
            }

            $rows[$row] = $cells;
        }

        $block['rows'] = $rows;

        return $block;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function runs(mixed $value): array
    {
        $runs = [];

        foreach (self::list($value) as $run) {
            if (\is_array($run)) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) && array_is_list($value) ? $value : [];
    }
}
