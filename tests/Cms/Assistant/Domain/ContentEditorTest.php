<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ContentEdit;
use Cms\Assistant\Domain\ContentEditor;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\RichText;

final class ContentEditorTest extends TestCase
{
    public function testItWarnsWhenAReplacementJoinsRunsOfDifferentFormat(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'a', 'marks' => ['bold']],
            ['text' => 'b'],
            ['text' => 'c', 'marks' => ['bold']],
        ])), [new ContentEdit(0, 'abc', 'X', 'Más breve.')]);

        self::assertTrue($revision->changes[0]->losesFormatting);
        self::assertSame('X', $revision->changes[0]->after);
        self::assertSame([['text' => 'X', 'marks' => ['bold']]], $revision->content->toArray()['blocks'][0]['text']);
    }

    public function testItDoesNotWarnWhenTheReplacementStaysWithinOneFormattedRun(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'El texto está bien', 'marks' => ['bold']],
        ])), [new ContentEdit(0, 'texto', 'artículo', 'Más preciso.')]);

        self::assertFalse($revision->changes[0]->losesFormatting);
    }

    public function testItDoesNotWarnWhenEveryRunItJoinsSharesTheSameFormat(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'ab', 'marks' => ['bold']],
            ['text' => 'cd', 'marks' => ['bold']],
        ])), [new ContentEdit(0, 'bc', 'X', 'Más breve.')]);

        self::assertFalse($revision->changes[0]->losesFormatting);
        self::assertSame([['text' => 'aXd', 'marks' => ['bold']]], $revision->content->toArray()['blocks'][0]['text']);
    }

    public function testItWarnsWhenARewriteOfTheWholeUnitDropsItsFormat(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'Texto', 'marks' => ['bold']],
        ])), [new ContentEdit(0, null, 'Otro texto', 'Lo reescribo.')]);

        self::assertTrue($revision->changes[0]->losesFormatting);
    }

    public function testItDoesNotWarnWhenARewriteOfTheWholeUnitWasAlreadyPlain(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'Texto'],
        ])), [new ContentEdit(0, null, 'Otro texto', 'Lo reescribo.')]);

        self::assertFalse($revision->changes[0]->losesFormatting);
    }

    public function testItDoesNotWarnWhenARewriteReplacesSeveralPlainRuns(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'Texto'],
            ['text' => ' seguido'],
        ])), [new ContentEdit(0, null, 'Otro texto', 'Lo reescribo.')]);

        self::assertFalse($revision->changes[0]->losesFormatting);
    }

    public function testItChecksEveryCorrectionAgainstTheRunsThePreviousOneLeft(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'a', 'marks' => ['bold']],
            ['text' => 'b'],
            ['text' => 'c', 'marks' => ['bold']],
        ])), [
            new ContentEdit(0, 'a', 'ab', 'Primero.'),
            new ContentEdit(0, 'bb', 'X', 'Después.'),
        ]);

        self::assertTrue($revision->changes[0]->losesFormatting);
        self::assertSame('aXc', $revision->changes[0]->after);
    }

    public function testItFindsMultibyteTextAndStillWarnsAcrossFormats(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'á', 'marks' => ['bold']],
            ['text' => 'b'],
        ])), [new ContentEdit(0, 'áb', 'X', 'Más breve.')]);

        self::assertTrue($revision->changes[0]->losesFormatting);
    }

    public function testItTrimsReasonsAndLeavesOutTheEmptyOnes(): void
    {
        $revision = new ContentEditor()->revise(self::document(self::paragraph([
            ['text' => 'Texto'],
        ])), [
            new ContentEdit(0, 'Texto', 'Otro', '  Más corto.  '),
            new ContentEdit(0, 'Otro', 'Otro más', '   '),
        ]);

        self::assertSame('Más corto.', $revision->changes[0]->reason);
    }

    /**
     * @param list<array<array-key, mixed>> $runs
     *
     * @return array<string, mixed>
     */
    private static function paragraph(array $runs): array
    {
        return ['type' => 'paragraph', 'text' => $runs];
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function document(array $block): RichText
    {
        return RichText::fromArray(['version' => RichText::VERSION, 'blocks' => [$block]]);
    }
}
