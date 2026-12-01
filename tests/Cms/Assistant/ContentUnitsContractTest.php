<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant;

use Cms\Assistant\Domain\ContentUnits;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\BlockType;
use Shared\Domain\RichText\RichText;
use Shared\Tests\Domain\RichText\RichTextMother;

/**
 * The assistant numbers every text unit the editor holds, block by block. A
 * kind of block added to the shared domain without a decision here would be
 * left out of a review without a word: this walks them all.
 */
final class ContentUnitsContractTest extends TestCase
{
    public function testItKnowsEveryKindOfBlock(): void
    {
        foreach (BlockType::cases() as $type) {
            $richText = RichText::fromArray(RichTextMother::stored(self::block($type)));

            self::assertSame(
                self::hasText($type),
                [] !== ContentUnits::units($richText->toArray()),
                \sprintf('The "%s" block is walked when it has text to revise.', $type->value),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function block(BlockType $type): array
    {
        return match ($type) {
            BlockType::Heading => RichTextMother::heading(2, 'Título'),
            BlockType::Paragraph => RichTextMother::paragraph('Hola'),
            BlockType::Quote => ['type' => 'quote', 'paragraphs' => [RichTextMother::text('Cita')], 'source' => 'Alguien'],
            BlockType::List => ['type' => 'list', 'style' => 'unordered', 'items' => [RichTextMother::text('Uno')]],
            BlockType::Callout => RichTextMother::callout('note', 'Nota'),
            BlockType::Table => RichTextMother::table(['A'], [['x']]),
            BlockType::Image => ['type' => 'image', 'id' => '01a1b801-ce58-723d-8234-b76d9105d001'],
            BlockType::Widget => ['type' => 'widget', 'kind' => 'related_page', 'page_id' => '01a1b801-ce58-723d-8234-b76d9105d001'],
            BlockType::Mosaic => ['type' => 'mosaic', 'limit' => 3],
        };
    }

    private static function hasText(BlockType $type): bool
    {
        return match ($type) {
            BlockType::Heading, BlockType::Paragraph, BlockType::Quote, BlockType::List, BlockType::Callout, BlockType::Table => true,
            BlockType::Image, BlockType::Widget, BlockType::Mosaic => false,
        };
    }
}
