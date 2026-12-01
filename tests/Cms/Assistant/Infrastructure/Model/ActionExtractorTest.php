<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use PHPUnit\Framework\TestCase;

final class ActionExtractorTest extends TestCase
{
    public function testItLeavesTheWordsAndReadsTheActionsAtTheEnd(): void
    {
        $raw = <<<'TEXT'
            Una respuesta con una propuesta.

            ```assistant-actions
            {"actions":[{"field":"meta_description","label":"Opción 1","value":"Hola"}]}
            ```
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('Una respuesta con una propuesta.', $output->text);
        self::assertSame([['field' => 'meta_description', 'label' => 'Opción 1', 'value' => 'Hola']], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItReadsABlockThatIsNotTheLastThingAndKeepsWhatFollows(): void
    {
        $raw = <<<'TEXT'
            Antes.

            ```assistant-actions
            {"actions":[{"field":"title","value":"Otro"}]}
            ```

            Después.
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame("Antes.\n\nDespués.", $output->text);
        self::assertSame([['field' => 'title', 'value' => 'Otro']], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItLeavesTheTextWithoutAnInvalidBlockAndSaysItCouldNotReadIt(): void
    {
        $raw = <<<'TEXT'
            Una respuesta.

            ```assistant-actions
            {"actions":[{"field": }
            ```
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItKeepsTheActionsOfAnObjectItCanReadAndMarksTheOthers(): void
    {
        $raw = <<<'TEXT'
            Una respuesta.

            ```assistant-actions
            {"actions":[{"field":"title","value":"Otro"}, "no es una acción"]}
            ```
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame([['field' => 'title', 'value' => 'Otro']], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItLeavesAnAnswerWithoutABlockAsItIs(): void
    {
        $output = new ActionExtractor()->extract('Sólo palabras.');

        self::assertSame('Sólo palabras.', $output->text);
        self::assertSame([], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItDoesNotReadAJsonBlockThatIsNotAboutActions(): void
    {
        $raw = <<<'TEXT'
            Una respuesta.

            ```json
            {"field":"title","value":"Otro"}
            ```
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame($raw, $output->text);
        self::assertSame([], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItTrimsTheWordsAroundTheBlock(): void
    {
        $output = new ActionExtractor()->extract("  Antes.  \n\n```assistant-actions\n{\"actions\":[]}\n```\n  Después.  ");

        self::assertSame("Antes.\n\nDespués.", $output->text);
        self::assertSame([], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItMarksActionsThatAreNotAListAsInvalid(): void
    {
        $output = new ActionExtractor()->extract("Una respuesta.\n\n```assistant-actions\n{\"actions\":\"no\"}\n```");

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItMarksANamedBlockThatDoesNotEvenCarryActionsAsInvalid(): void
    {
        $output = new ActionExtractor()->extract("Una respuesta.\n\n```assistant-actions\n{\"field\":\"title\"}\n```");

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItKeepsTheValidActionThatFollowsAnInvalidOne(): void
    {
        $output = new ActionExtractor()->extract("Una respuesta.\n\n```assistant-actions\n{\"actions\":[\"no\",{\"field\":\"title\"}]}\n```");

        self::assertSame([['field' => 'title']], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItReadsABlockLabelledAsJson(): void
    {
        $output = new ActionExtractor()->extract("Una respuesta.\n\n```json\n{\"actions\":[{\"field\":\"title\"}]}\n```");

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([['field' => 'title']], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItLeavesAnEmptyAnswerEmpty(): void
    {
        $output = new ActionExtractor()->extract('   ');

        self::assertSame('', $output->text);
        self::assertSame([], $output->actions);
        self::assertFalse($output->invalidActions);
    }
}
