<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Cms\Assistant\Domain\ContentEdit;
use Cms\Assistant\Domain\ContentEditFailed;
use Cms\Assistant\Domain\ContentEditor;
use Cms\Assistant\Domain\ContentRules;
use Cms\Assistant\Domain\FieldRules;
use Cms\Assistant\Domain\InvalidFieldAction;
use Cms\Assistant\Domain\QuotedFragment;
use Cms\Assistant\Domain\ResourceSnapshot;
use Shared\Domain\RichText\RichText;

/**
 * Reads the actions the model prepared, one at a time, into what the editor
 * may apply: the change of a field of the form, or the revision of a rich
 * text. What can't be prepared is told as a warning instead.
 */
final class ActionReader
{
    private const int MAX_EDITS = 100;

    private const int MAX_FIND = 10000;

    private const int MAX_REPLACE = 20000;

    private const int MAX_VALUE = 20000;

    private const int MAX_LABEL = 120;

    private const int MAX_REASON = 600;

    /**
     * @param array<array-key, mixed> $raw
     * @param list<AssistantWarning>  $warnings
     */
    public function field(array $raw, string $field, ResourceSnapshot $resource, array &$warnings): ?FieldAction
    {
        $value = $raw['value'] ?? null;
        $reason = $this->reason($raw);

        if (!\is_string($value) || mb_strlen($value) > self::MAX_VALUE) {
            $warnings[] = AssistantWarning::Field;

            return null;
        }

        if ('' === $reason) {
            $warnings[] = AssistantWarning::Reason;

            return null;
        }

        try {
            return new FieldAction(
                $field,
                $this->label($raw),
                FieldRules::normalize($resource->kind, $field, $value),
                $resource->fields[$field] ?? '',
                $reason,
            );
        } catch (InvalidFieldAction) {
            $warnings[] = AssistantWarning::Field;

            return null;
        }
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<AssistantWarning>  $warnings
     */
    public function content(array $raw, string $field, ResourceSnapshot $resource, array &$warnings): ?ContentAction
    {
        $content = $resource->contents[$field] ?? null;
        $edits = $raw['edits'] ?? null;

        if (null === $content || !\is_array($edits) || [] === $edits) {
            $warnings[] = AssistantWarning::Content;

            return null;
        }

        try {
            return $this->revised($raw, $resource, $field, $content, $edits, $warnings);
        } catch (ContentEditFailed) {
            $warnings[] = AssistantWarning::Content;

            return null;
        }
    }

    /**
     * The edits as corrections of the text, then the revision they make, if
     * the editor may apply every one of them.
     *
     * @param array<array-key, mixed> $raw
     * @param array<array-key, mixed> $edits
     * @param list<AssistantWarning>  $warnings
     *
     * @throws ContentEditFailed
     */
    private function revised(array $raw, ResourceSnapshot $resource, string $field, RichText $content, array $edits, array &$warnings): ?ContentAction
    {
        $corrections = $this->edits($edits);
        $unfit = $this->unfit($corrections, $resource->selection[$field] ?? []);

        if (null !== $unfit) {
            $warnings[] = $unfit;

            return null;
        }

        $revision = new ContentEditor()->revise($content, $corrections);

        if (!ContentRules::fits($resource->kind, $field, $revision->content)) {
            $warnings[] = AssistantWarning::Content;

            return null;
        }

        $reason = $this->reason($raw);

        return new ContentAction(
            $field,
            $this->label($raw),
            '' !== $reason ? $reason : self::reasons($corrections),
            $revision->content,
            $revision->changes,
        );
    }

    /**
     * Why a correction can't be offered as it is: it gives no reason, or it
     * falls outside what the editor selected.
     *
     * @param list<ContentEdit> $corrections
     * @param list<int>         $selection
     */
    private function unfit(array $corrections, array $selection): ?AssistantWarning
    {
        foreach ($corrections as $correction) {
            if ('' === $correction->reason) {
                return AssistantWarning::Reason;
            }

            if ([] !== $selection && !\in_array($correction->text, $selection, true)) {
                return AssistantWarning::Selection;
            }
        }

        return null;
    }

    /**
     * @param list<ContentEdit> $corrections
     */
    private static function reasons(array $corrections): string
    {
        return implode(' ', array_values(array_unique(array_map(
            static fn (ContentEdit $correction): string => $correction->reason,
            $corrections,
        ))));
    }

    /**
     * @param array<array-key, mixed> $raw
     *
     * @throws ContentEditFailed
     *
     * @return list<ContentEdit>
     */
    private function edits(array $raw): array
    {
        $edits = [];
        $index = 0;

        foreach ($raw as $edit) {
            if (++$index > self::MAX_EDITS) {
                throw ContentEditFailed::malformed($index);
            }

            if (!\is_array($edit)) {
                throw ContentEditFailed::malformed($index);
            }

            $edits[] = $this->edit($edit, $index);
        }

        return $edits;
    }

    /**
     * @param array<array-key, mixed> $edit
     *
     * @throws ContentEditFailed
     */
    private function edit(array $edit, int $index): ContentEdit
    {
        $text = $edit['text'] ?? null;
        $replace = $edit['replace'] ?? null;

        if (!\is_int($text) || $text < 0 || !\is_string($replace) || mb_strlen($replace) > self::MAX_REPLACE) {
            throw ContentEditFailed::malformed($index);
        }

        return new ContentEdit($text, $this->find($edit, $index), $replace, $this->reason($edit));
    }

    /**
     * The text to replace, unquoted when the model wrapped it in quotes of
     * its own; nothing when the edit replaces no text.
     *
     * @param array<array-key, mixed> $edit
     *
     * @throws ContentEditFailed
     */
    private function find(array $edit, int $index): ?string
    {
        $find = $edit['find'] ?? null;

        if ('' === $find) {
            $find = null;
        }

        if (\is_string($find)) {
            $find = QuotedFragment::unquote($find);
        }

        if (null !== $find && (!\is_string($find) || '' === $find || mb_strlen($find) > self::MAX_FIND)) {
            throw ContentEditFailed::malformed($index);
        }

        return $find;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function label(array $raw): string
    {
        return \is_string($raw['label'] ?? null) ? mb_substr(trim($raw['label']), 0, self::MAX_LABEL) : '';
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function reason(array $raw): string
    {
        if (!\is_string($raw['reason'] ?? null)) {
            return '';
        }

        return mb_substr(trim($raw['reason']), 0, self::MAX_REASON);
    }
}
