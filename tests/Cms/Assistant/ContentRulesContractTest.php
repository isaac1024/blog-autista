<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant;

use Cms\Assistant\Domain\ContentRules;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Image\Domain\Caption;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\RichText;
use Shared\Tests\Domain\RichText\RichTextMother;

/**
 * A caption the assistant prepares stays one paragraph, as the form of its
 * image holds it, and within the length the image module gives it.
 */
final class ContentRulesContractTest extends TestCase
{
    public function testACaptionIsHeldToTheLengthOfItsForm(): void
    {
        self::assertTrue(ContentRules::fits(ResourceKind::Image, 'caption', self::caption(Caption::MAX_LENGTH)));
        self::assertFalse(ContentRules::fits(ResourceKind::Image, 'caption', self::caption(Caption::MAX_LENGTH + 1)));
    }

    public function testACaptionIsHeldToOneParagraph(): void
    {
        $content = RichText::fromArray(RichTextMother::stored(
            RichTextMother::paragraph('Un gato'),
            RichTextMother::paragraph('en el sofá'),
        ));

        self::assertFalse(ContentRules::fits(ResourceKind::Image, 'caption', $content));
    }

    private static function caption(int $length): RichText
    {
        return RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph(str_repeat('a', $length))));
    }
}
