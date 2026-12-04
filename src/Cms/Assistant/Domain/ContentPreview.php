<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\RichText;

/**
 * Builds what each correction changes, as the server computes it: the real
 * before and after of its text unit, its reasons, and whether applying it
 * drops marks or links.
 */
final readonly class ContentPreview
{
    /**
     * @param list<ContentEdit> $edits
     *
     * @return list<ContentChange>
     */
    public function changes(RichText $before, RichText $after, array $edits): array
    {
        $textsBefore = self::texts($before);
        $textsAfter = self::texts($after);
        $runs = self::runs($before);
        $changes = [];

        foreach (self::group($edits) as $text => $unitEdits) {
            $changes[] = new ContentChange(
                $text,
                $textsBefore[$text] ?? '',
                $textsAfter[$text] ?? '',
                self::reasons($unitEdits),
                self::losesFormatting($runs[$text] ?? [], $unitEdits),
            );
        }

        return $changes;
    }

    /**
     * @return array<int, string>
     */
    private static function texts(RichText $content): array
    {
        $texts = [];

        foreach (ContentUnits::units($content->toArray()) as $unit) {
            $texts[self::index($unit)] = self::plainText(self::unitRuns($unit));
        }

        return $texts;
    }

    /**
     * @return array<int, list<array<array-key, mixed>>>
     */
    private static function runs(RichText $content): array
    {
        $runs = [];

        foreach (ContentUnits::units($content->toArray()) as $unit) {
            $runs[self::index($unit)] = self::unitRuns($unit);
        }

        return $runs;
    }

    /**
     * @param array<string, mixed> $unit
     */
    private static function index(array $unit): int
    {
        return \is_int($unit['index'] ?? null) ? $unit['index'] : 0;
    }

    /**
     * @param array<string, mixed> $unit
     *
     * @return list<array<array-key, mixed>>
     */
    private static function unitRuns(array $unit): array
    {
        $runs = $unit['runs'] ?? null;

        if (!\is_array($runs) || !array_is_list($runs)) {
            return [];
        }

        $result = [];

        foreach ($runs as $run) {
            if (\is_array($run)) {
                $result[] = $run;
            }
        }

        return $result;
    }

    /**
     * @param list<array<array-key, mixed>> $runs
     */
    private static function plainText(array $runs): string
    {
        return implode('', array_map(
            static fn (array $run): string => \is_string($run['text'] ?? null) ? $run['text'] : '',
            $runs,
        ));
    }

    /**
     * @param list<ContentEdit> $edits
     *
     * @return array<int, list<ContentEdit>>
     */
    private static function group(array $edits): array
    {
        $byText = [];

        foreach ($edits as $edit) {
            $byText[$edit->text][] = $edit;
        }

        return $byText;
    }

    /**
     * @param list<ContentEdit> $edits
     */
    private static function reasons(array $edits): string
    {
        $reasons = array_map(static fn (ContentEdit $edit): string => trim($edit->reason), $edits);

        return implode(' ', array_values(array_filter($reasons, static fn (string $reason): bool => '' !== $reason)));
    }

    /**
     * A whole-unit rewrite replaces all its runs with one plain run. A
     * fragment that starts and ends in runs with different marks also keeps
     * only the marks of the run where it starts.
     *
     * @param list<array<array-key, mixed>> $runs
     * @param list<ContentEdit>             $edits
     */
    private static function losesFormatting(array $runs, array $edits): bool
    {
        $formatted = [] !== array_filter(
            $runs,
            static fn (array $run): bool => [] !== array_diff_key($run, ['text' => true]),
        );

        foreach ($edits as $edit) {
            if (null === $edit->find) {
                if ($formatted || \count($runs) > 1) {
                    return true;
                }

                continue;
            }

            if (self::crossesMarks($runs, $edit->find)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<array-key, mixed>> $runs
     */
    private static function crossesMarks(array $runs, string $find): bool
    {
        $text = self::plainText($runs);
        $position = mb_strpos($text, $find);

        if (false === $position) {
            return false;
        }

        $end = $position + mb_strlen($find);
        $offset = 0;
        $first = null;
        $last = null;

        foreach ($runs as $run) {
            $length = mb_strlen(\is_string($run['text'] ?? null) ? $run['text'] : '');
            $runEnd = $offset + $length;

            if ($runEnd > $position && null === $first) {
                $first = $run;
            }

            if ($runEnd >= $end && $offset < $end) {
                $last = $run;
                break;
            }

            $offset = $runEnd;
        }

        if (null === $first || null === $last) {
            return false;
        }

        return !self::sameFormat($first, $last);
    }

    /**
     * @param array<array-key, mixed> $first
     * @param array<array-key, mixed> $second
     */
    private static function sameFormat(array $first, array $second): bool
    {
        unset($first['text'], $second['text']);

        return $first === $second;
    }
}
