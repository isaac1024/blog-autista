<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * Applies the corrections of a content action to the units of a rich text
 * while ContentUnits walks it, and remembers which units it touched so a
 * correction that does not exist can fail the whole action.
 */
final class ContentEditMap
{
    /** @var array<int, list<ContentEdit>> */
    private array $byText;

    /** @var array<int, true> */
    private array $seen = [];

    /**
     * @param list<ContentEdit> $edits
     */
    public function __construct(array $edits)
    {
        $this->byText = self::group($edits);
    }

    /**
     * @param array<string, mixed>          $unit
     * @param list<array<array-key, mixed>> $runs
     *
     * @return list<array<array-key, mixed>>
     */
    public function __invoke(int $text, array $unit, array $runs): array
    {
        if (!isset($this->byText[$text])) {
            return $runs;
        }

        $this->seen[$text] = true;

        foreach ($this->byText[$text] as $edit) {
            $runs = self::edited($runs, $edit);
        }

        return $runs;
    }

    /**
     * @throws ContentEditFailed
     */
    public function ensureAllSeen(): void
    {
        foreach (array_keys($this->byText) as $text) {
            if (!isset($this->seen[$text])) {
                throw ContentEditFailed::missing($text);
            }
        }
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
     * @param list<array<array-key, mixed>> $runs
     *
     * @return list<array<array-key, mixed>>
     */
    private static function edited(array $runs, ContentEdit $edit): array
    {
        if (null === $edit->find) {
            return '' === $edit->replace ? [] : [['text' => $edit->replace]];
        }

        return self::replace($runs, $edit);
    }

    /**
     * @param list<array<array-key, mixed>> $runs
     *
     * @return list<array<array-key, mixed>>
     */
    private static function replace(array $runs, ContentEdit $edit): array
    {
        $find = (string) $edit->find;

        if ('' === $find) {
            throw ContentEditFailed::malformed($edit->text);
        }

        $text = implode('', array_map(static fn (array $run): string => \is_string($run['text'] ?? null) ? $run['text'] : '', $runs));
        $position = mb_strpos($text, $find);

        if (false === $position) {
            throw ContentEditFailed::notFound($edit->text, $find);
        }

        if (mb_substr_count($text, $find) > 1) {
            throw ContentEditFailed::ambiguous($edit->text, $find);
        }

        $end = $position + mb_strlen($find);
        $result = [];
        $offset = 0;

        foreach ($runs as $run) {
            $runText = \is_string($run['text'] ?? null) ? $run['text'] : '';
            array_push($result, ...self::inRun($run, $runText, $offset, [$position, $end], $edit->replace));
            $offset += mb_strlen($runText);
        }

        return self::merge($result);
    }

    /**
     * How a run becomes the runs that hold the replacement: the part before
     * it, the replacement with the marks of the run it starts in, and the
     * part after it. A run outside the match is left as it is.
     *
     * @param array<array-key, mixed> $run
     * @param array{int, int}         $match
     *
     * @return list<array<array-key, mixed>>
     */
    private static function inRun(array $run, string $text, int $start, array $match, string $replace): array
    {
        $length = mb_strlen($text);
        $end = $start + $length;
        [$position, $matchEnd] = $match;

        if ($end <= $position || $start >= $matchEnd) {
            return [$run];
        }

        $prefixLength = max(0, $position - $start);
        $suffixStart = max(0, $matchEnd - $start);
        $result = [];

        if ($prefixLength > 0) {
            $result[] = [...$run, 'text' => mb_substr($text, 0, $prefixLength)];
        }

        if ($start <= $position && $position < $end && '' !== $replace) {
            $result[] = [...$run, 'text' => $replace];
        }

        if ($suffixStart < $length) {
            $result[] = [...$run, 'text' => mb_substr($text, $suffixStart)];
        }

        return $result;
    }

    /**
     * Joins the adjacent runs that share their marks and links, so a
     * replacement in the middle of a run leaves one run and not three.
     *
     * @param list<array<array-key, mixed>> $runs
     *
     * @return list<array<array-key, mixed>>
     */
    private static function merge(array $runs): array
    {
        $merged = [];

        foreach ($runs as $run) {
            $last = [] === $merged ? null : $merged[array_key_last($merged)];

            if (null !== $last && self::sameFormat($last, $run)) {
                $merged[array_key_last($merged)]['text'] = (\is_string($last['text'] ?? null) ? $last['text'] : '').(\is_string($run['text'] ?? null) ? $run['text'] : '');
                continue;
            }

            $merged[] = $run;
        }

        return $merged;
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
