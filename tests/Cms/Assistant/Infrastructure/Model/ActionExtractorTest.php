<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use PHPUnit\Framework\TestCase;

final class ActionExtractorTest extends TestCase
{
    public function testItReadsTheWordsAndTheActionsOfTheStructuredAnswer(): void
    {
        $raw = json_encode([
            'reply' => '  Una respuesta con una propuesta.  ',
            'actions' => [['field' => 'meta_description', 'label' => 'Opción 1', 'reason' => 'Es más concreta.', 'value' => 'Hola', 'edits' => []]],
        ], \JSON_THROW_ON_ERROR);

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('Una respuesta con una propuesta.', $output->text);
        self::assertSame([['field' => 'meta_description', 'label' => 'Opción 1', 'reason' => 'Es más concreta.', 'value' => 'Hola', 'edits' => []]], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItKeepsAValidActionAndMarksTheOthers(): void
    {
        $raw = json_encode([
            'reply' => 'Una respuesta.',
            'actions' => [['field' => 'title'], 'no es una acción'],
        ], \JSON_THROW_ON_ERROR);

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([['field' => 'title']], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItNeverShowsAJsonAnswerItCannotRead(): void
    {
        $raw = '{"reply": "Una respuesta", "actions": [}';

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('', $output->text);
        self::assertSame([], $output->actions);
        self::assertTrue($output->invalidActions);
    }

    public function testItKeepsPlainWordsWhenTheProviderCannotEnforceTheSchema(): void
    {
        $output = new ActionExtractor()->extract('Sólo palabras, sin el objeto que se pidió.');

        self::assertSame('Sólo palabras, sin el objeto que se pidió.', $output->text);
        self::assertSame([], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItReadsAnOldActionBlockWithoutShowingItsJson(): void
    {
        $raw = <<<'TEXT'
            Una respuesta.

            ```assistant-actions
            {"actions":[{"field":"title","value":"Otro"}]}
            ```
            TEXT;

        $output = new ActionExtractor()->extract($raw);

        self::assertSame('Una respuesta.', $output->text);
        self::assertSame([['field' => 'title', 'value' => 'Otro']], $output->actions);
        self::assertFalse($output->invalidActions);
    }

    public function testItRefusesAnObjectWithoutTheWordsOrTheActions(): void
    {
        $withoutReply = new ActionExtractor()->extract('{"actions":[]}');
        $withoutActions = new ActionExtractor()->extract('{"reply":"Hola."}');

        self::assertSame('', $withoutReply->text);
        self::assertTrue($withoutReply->invalidActions);
        self::assertSame('Hola.', $withoutActions->text);
        self::assertTrue($withoutActions->invalidActions);
    }

    public function testItReadsAnObjectWrappedInACodeFence(): void
    {
        $output = new ActionExtractor()->extract("```json\n{\"reply\":\"Hola.\",\"actions\":[]}\n```");

        self::assertSame('Hola.', $output->text);
        self::assertSame([], $output->actions);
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
