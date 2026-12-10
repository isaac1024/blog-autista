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
     * @param array<int, true>  $formatLoss the units whose correction drops marks, as applying them found it
     *
     * @return list<ContentChange>
     */
    public function changes(RichText $before, RichText $after, array $edits, array $formatLoss): array
    {
        $textsBefore = self::texts($before);
        $textsAfter = self::texts($after);
        $changes = [];

        foreach (self::group($edits) as $text => $unitEdits) {
            $changes[] = new ContentChange(
                $text,
                $textsBefore[$text] ?? '',
                $textsAfter[$text] ?? '',
                self::reasons($unitEdits),
                isset($formatLoss[$text]),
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
}
