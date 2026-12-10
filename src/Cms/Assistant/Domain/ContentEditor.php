<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\InvalidRichText;
use Shared\Domain\RichText\RichText;

/**
 * Applies the corrections of the model to a stored rich text, keeping the
 * structure and the marks around each replaced fragment. A correction that
 * does not find its text, or leaves a document the domain refuses, throws:
 * the caller applies all of them or none.
 */
final readonly class ContentEditor
{
    /**
     * Applies the corrections and returns the document with the before and
     * after of every unit it touched, so the editor can see what changes
     * before choosing to apply it.
     *
     * @param list<ContentEdit> $edits
     *
     * @throws ContentEditFailed
     *
     * @SuppressWarnings("PHPMD.NPathComplexity")
     */
    public function revise(RichText $content, array $edits): ContentRevision
    {
        $map = new ContentEditMap($edits);
        $edited = ContentUnits::map($content->toArray(), $map);
        $map->ensureAllSeen();
        $result = self::document($edited);

        return new ContentRevision($result, new ContentPreview()->changes($content, $result, $edits, $map->formatLoss()));
    }

    /**
     * @param array{version: int, blocks: list<array<string, mixed>>} $edited
     *
     * @throws ContentEditFailed
     */
    private static function document(array $edited): RichText
    {
        try {
            return RichText::fromArray($edited);
        } catch (InvalidRichText $error) {
            throw ContentEditFailed::invalid($error);
        }
    }
}
