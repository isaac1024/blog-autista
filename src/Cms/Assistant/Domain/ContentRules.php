<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\RichText\Paragraph;
use Shared\Domain\RichText\RichText;

/**
 * What a rich text must still be after the corrections, beyond being a
 * document the editor can store: a caption stays one short paragraph.
 */
final class ContentRules
{
    private const int CAPTION_MAX_LENGTH = 200;

    private function __construct() {}

    public static function fits(ResourceKind $kind, string $field, RichText $content): bool
    {
        if (ResourceKind::Image !== $kind || 'caption' !== $field) {
            return true;
        }

        $blocks = $content->blocks();

        if (1 !== \count($blocks) || !$blocks[0] instanceof Paragraph) {
            return false;
        }

        $length = array_sum(array_map(
            static fn ($run): int => mb_strlen($run->text()),
            $blocks[0]->text()->runs(),
        ));

        return $length <= self::CAPTION_MAX_LENGTH;
    }
}
