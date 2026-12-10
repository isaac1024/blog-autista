<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Application;

use Cms\Assistant\Application\AssistantResponder;
use Cms\Assistant\Application\AssistantResponse;
use Cms\Assistant\Application\AssistantWarning;
use Cms\Assistant\Domain\Cancellation;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Domain\Reasoning;
use Cms\Tests\Assistant\Domain\ModelAnswerMother;
use Cms\Tests\Assistant\Domain\RecordingChatModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shared\Tests\Domain\RichText\RichTextMother;

/**
 * @phpstan-type Input array{
 *     messages: list<array{role: string, content: string}>,
 *     resource: null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>, selection?: array<string, list<int>>}
 * }
 */
final class AssistantResponderTest extends TestCase
{
    public function testItReturnsTheWordsOfTheModel(): void
    {
        $model = self::model('He revisado el texto.');
        $input = self::post();

        $reply = self::ask($model, $input);

        self::assertSame('He revisado el texto.', $reply->text);
        self::assertSame([], $reply->fieldActions);
        self::assertNull($reply->contentAction);
        self::assertSame([], $reply->warnings);
        self::assertNotNull($model->conversation);
        self::assertSame('Revisa este texto.', $model->conversation->messages[0]->content);
        self::assertSame('post-1', $model->conversation->resource?->id);
        self::assertSame(Reasoning::Off, $model->reasoning);
    }

    public function testItDoesNotOfferAnAnswerWhenTheEditorStoppedMeanwhile(): void
    {
        $reply = (new AssistantResponder(
            [['role' => 'user', 'content' => 'Hola.']],
            null,
        ))(new RecordingChatModel(ModelAnswerMother::text('Tarde.')), new ModelChoice('glm-5.4', ['completion']), Cancellation::while(static fn (): bool => true));

        self::assertTrue($reply->cancelled);
        self::assertSame('', $reply->text);
        self::assertSame([], $reply->fieldActions);
    }

    public function testItTellsTheModelWhetherTheEditorAskedForReasoning(): void
    {
        $model = self::model('Hola.');

        self::ask($model, self::post(), Reasoning::On);

        self::assertSame(Reasoning::On, $model->reasoning);
    }

    public function testItTellsTheModelItWasAskedAndWarnsWhenTheModelCannotSeeTheImage(): void
    {
        $model = self::model('He revisado lo que me describiste.');
        $image = self::image();

        $reply = (new AssistantResponder($image['messages'], $image['resource']))($model, new ModelChoice('gpt-oss:20b', ['completion', 'tools']));

        self::assertSame('gpt-oss:20b', $model->choice?->name);
        self::assertSame([AssistantWarning::NoVision], $reply->warnings);
    }

    public function testItOffersTheFieldActionsTheModelPrepares(): void
    {
        $model = self::model(self::rawActions('{"actions":[{"field":"meta_description","label":"Opción 1","value":"  Una   descripción. "},{"field":"title","label":"Título","value":"Otro título"}]}'));

        $reply = self::ask($model, self::post());

        self::assertCount(2, $reply->fieldActions);
        self::assertSame('meta_description', $reply->fieldActions[0]->field);
        self::assertSame('Una descripción.', $reply->fieldActions[0]->value);
        self::assertSame('Opción 1', $reply->fieldActions[0]->label);
        self::assertSame('', $reply->fieldActions[0]->previous);
        self::assertSame('Motivo de la propuesta.', $reply->fieldActions[0]->reason);
        self::assertSame('Otro título', $reply->fieldActions[1]->value);
        self::assertSame('Un título', $reply->fieldActions[1]->previous);
        self::assertSame([], $reply->warnings);
    }

    public function testItRefusesAnActionWithoutAReason(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"title","reason":"","value":"Otro título"}]}')),
            self::post(),
        );

        self::assertSame([], $reply->fieldActions);
        self::assertSame([AssistantWarning::Reason], $reply->warnings);
    }

    public function testItAppliesTheContentEditsAndReturnsTheCorrectedDocument(): void
    {
        $model = self::model(self::rawActions('{"actions":[{"field":"content","label":"Correcciones","edits":[{"text":0,"find":"palabara","replace":"palabra"}]}]}'));

        $reply = self::ask($model, self::post());

        self::assertNotNull($reply->contentAction);
        self::assertSame('content', $reply->contentAction->field);
        self::assertSame('Correcciones', $reply->contentAction->label);
        self::assertSame('Motivo de la propuesta.', $reply->contentAction->reason);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('La palabra rara')), $reply->contentAction->content->toArray());
        self::assertCount(1, $reply->contentAction->changes);
        self::assertSame(0, $reply->contentAction->changes[0]->text);
        self::assertSame('La palabara rara', $reply->contentAction->changes[0]->before);
        self::assertSame('La palabra rara', $reply->contentAction->changes[0]->after);
        self::assertSame('Motivo de la corrección.', $reply->contentAction->changes[0]->reason);
        self::assertFalse($reply->contentAction->changes[0]->losesFormatting);
        self::assertSame([], $reply->warnings);
    }

    public function testItReadsTheFieldAndTheCaptionOfAnImage(): void
    {
        $model = self::model(self::rawActions('{"actions":[{"field":"alt","label":"Alternativa","value":"Un gato negro"},{"field":"caption","label":"Pie","edits":[{"text":0,"find":"gato","replace":"gato negro"}]}]}'));

        $reply = self::ask($model, self::image());

        self::assertCount(1, $reply->fieldActions);
        self::assertSame('alt', $reply->fieldActions[0]->field);
        self::assertSame('Un gato negro', $reply->fieldActions[0]->value);
        self::assertNotNull($reply->contentAction);
        self::assertSame('caption', $reply->contentAction->field);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('El gato negro')), $reply->contentAction->content->toArray());
        self::assertSame([], $reply->warnings);
    }

    public function testItWarnsThatOneContentProposalCouldNotBePreparedWhenAnotherIsApplied(): void
    {
        $model = self::model(self::rawActions('{"actions":[{"field":"content","edits":[{"text":9,"find":"no","replace":"nada"}]},{"field":"content","edits":[{"text":0,"find":"palabara","replace":"palabra"}]}]}'));

        $reply = self::ask($model, self::post());

        self::assertNotNull($reply->contentAction);
        self::assertSame([AssistantWarning::ContentPartial], $reply->warnings);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('La palabra rara')), $reply->contentAction->content->toArray());
    }

    public function testItWarnsWhenTheBlockOfActionsCannotBeRead(): void
    {
        $model = self::model(ModelAnswerMother::invalid());

        $reply = self::ask($model, self::general());

        self::assertSame([], $reply->fieldActions);
        self::assertSame([AssistantWarning::Invalid], $reply->warnings);
    }

    public function testItKeepsTheWordsEvenWhenItPreparedNothing(): void
    {
        $model = self::model('No hay nada que revisar.');

        $reply = self::ask($model, self::general());

        self::assertSame('No hay nada que revisar.', $reply->text);
        self::assertSame([], $reply->warnings);
    }

    public function testItCapsTheActionsItReads(): void
    {
        $actions = [];

        for ($index = 1; $index <= 11; ++$index) {
            $actions[] = ['field' => 'title', 'label' => 'Título '.$index, 'value' => 'Un título '.$index];
        }

        $reply = self::ask(self::model(self::rawActions(json_encode(['actions' => $actions], \JSON_THROW_ON_ERROR))), self::post());

        self::assertCount(10, $reply->fieldActions);
        self::assertSame([AssistantWarning::TooMany], $reply->warnings);
    }

    public function testItReadsTenActionsWithoutSayingThereAreMore(): void
    {
        $actions = [];

        for ($index = 1; $index <= 10; ++$index) {
            $actions[] = ['field' => 'title', 'label' => 'Título '.$index, 'value' => 'Un título '.$index];
        }

        $reply = self::ask(self::model(self::rawActions(json_encode(['actions' => $actions], \JSON_THROW_ON_ERROR))), self::post());

        self::assertCount(10, $reply->fieldActions);
        self::assertSame([], $reply->warnings);
    }

    public function testItDoesNotReadAnActionBeyondTheTenth(): void
    {
        $actions = [];

        for ($index = 1; $index <= 11; ++$index) {
            $actions[] = ['field' => 'title', 'label' => 'Título '.$index, 'value' => 'Un título '.$index];
        }

        $actions[] = ['field' => 17];

        $reply = self::ask(self::model(self::rawActions(json_encode(['actions' => $actions], \JSON_THROW_ON_ERROR))), self::post());

        self::assertCount(10, $reply->fieldActions);
        self::assertSame([AssistantWarning::TooMany], $reply->warnings);
    }

    public function testItCutsTheLabelOfAnAction(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"title","label":"'.str_repeat('a', 200).'","value":"Otro título"}]}')),
            self::post(),
        );

        self::assertSame(str_repeat('a', 120), $reply->fieldActions[0]->label);
    }

    public function testItNamesNoLabelWhenTheModelGivesNone(): void
    {
        $reply = self::ask(self::model(self::rawActions('{"actions":[{"field":"title","value":"Otro título"}]}')), self::post());

        self::assertSame('', $reply->fieldActions[0]->label);
    }

    public function testItTrimsTheWordsOfTheModel(): void
    {
        $reply = self::ask(self::model("  Hola.  \n"), self::general());

        self::assertSame('Hola.', $reply->text);
    }

    public function testItLeavesTheWordsEmptyWhenTheModelOnlyPreparesActions(): void
    {
        $reply = self::ask(self::model(self::onlyActions('{"actions":[{"field":"title","value":"Un título"}]}')), self::post());

        self::assertSame('', $reply->text);
    }

    public function testItRefusesAContentActionWithoutEdits(): void
    {
        $reply = self::ask(self::model(self::rawActions('{"actions":[{"field":"content"}]}')), self::post());

        self::assertNull($reply->contentAction);
        self::assertSame([AssistantWarning::Content], $reply->warnings);
    }

    /**
     * @param array<string, mixed> $edit
     */
    #[DataProvider('malformedEdits')]
    public function testItRefusesAnEditThatIsNotValid(array $edit): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => 'content', 'edits' => [$edit]]]], \JSON_THROW_ON_ERROR))),
            self::post(),
        );

        self::assertNull($reply->contentAction);
        self::assertSame([AssistantWarning::Content], $reply->warnings);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedEdits(): iterable
    {
        yield 'a text that is not an index' => [['text' => '0', 'replace' => 'x']];
        yield 'a negative index' => [['text' => -1, 'replace' => 'x']];
        yield 'a replacement that is not a text' => [['text' => 0, 'replace' => 1]];
        yield 'a find that is not a text' => [['text' => 0, 'find' => 1, 'replace' => 'x']];
        yield 'a find longer than it may be' => [['text' => 0, 'find' => str_repeat('a', 10001), 'replace' => 'x']];
        yield 'a replacement longer than it may be' => [['text' => 0, 'replace' => str_repeat('a', 20001)]];
    }

    public function testItRefusesMoreThanOneHundredEdits(): void
    {
        $edits = array_fill(0, 101, ['text' => 0, 'replace' => 'x']);
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => 'content', 'edits' => $edits]]], \JSON_THROW_ON_ERROR))),
            self::post(),
        );

        self::assertNull($reply->contentAction);
        self::assertSame([AssistantWarning::Content], $reply->warnings);
    }

    public function testItOnlyPreparesOneContentRevision(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"content","edits":[{"text":0,"find":"palabara","replace":"palabra"}]},{"field":"content","edits":[{"text":0,"find":"rara","replace":"extraña"}]}]}')),
            self::post(),
        );

        self::assertNotNull($reply->contentAction);
        self::assertSame([AssistantWarning::OneContent], $reply->warnings);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('La palabra rara')), $reply->contentAction->content->toArray());
    }

    public function testItKeepsTheWarningsInTheOrderTheyHappened(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"title","value":"A"},{"field":"content","edits":[{"text":0,"find":"no está","replace":"nada"}]}]}')),
            self::post(),
        );

        self::assertSame([AssistantWarning::Field, AssistantWarning::Content], $reply->warnings);
    }

    /**
     * @return iterable<string, array{string, AssistantWarning}>
     */
    public static function generalChatFields(): iterable
    {
        yield 'a title' => ['title', AssistantWarning::NoResource];
        yield 'an alternative text' => ['alt', AssistantWarning::NoResource];
        yield 'a summary' => ['summary', AssistantWarning::NoResource];
        yield 'a content' => ['content', AssistantWarning::NoResource];
        yield 'a caption' => ['caption', AssistantWarning::NoResource];
        yield 'an unknown field' => ['robots', AssistantWarning::Invalid];
    }

    #[DataProvider('generalChatFields')]
    public function testItDoesNotApplyFieldActionsInTheGeneralChat(string $field, AssistantWarning $warning): void
    {
        $model = self::model(self::rawActions(json_encode(['actions' => [['field' => $field, 'value' => 'x']]], \JSON_THROW_ON_ERROR)));

        $reply = self::ask($model, self::general());

        self::assertSame([], $reply->fieldActions);
        self::assertNull($model->conversation?->resource);
        self::assertSame([$warning], $reply->warnings);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function validFieldActions(): iterable
    {
        yield 'a title with spaces' => ['post', 'title', '  Un   título  ', 'Un título'];
        yield 'a slug' => ['post', 'slug', 'un-slug-2', 'un-slug-2'];
        yield 'a meta description with spaces' => ['post', 'meta_description', "  Una   descripción\ncorta. ", 'Una descripción corta.'];
        yield 'the shortest title' => ['post', 'title', str_repeat('a', 3), str_repeat('a', 3)];
        yield 'the longest title' => ['post', 'title', str_repeat('a', 100), str_repeat('a', 100)];
        yield 'a title of accented characters' => ['post', 'title', str_repeat('á', 100), str_repeat('á', 100)];
        yield 'an alternative text' => ['image', 'alt', '  Un   gato ', 'Un gato'];
        yield 'the longest alternative text' => ['image', 'alt', str_repeat('a', 125), str_repeat('a', 125)];
        yield 'the shortest name of a section' => ['section', 'name', str_repeat('a', 3), str_repeat('a', 3)];
        yield 'the longest name of a section' => ['section', 'name', str_repeat('a', 60), str_repeat('a', 60)];
        yield 'the longest name of an author' => ['author', 'name', str_repeat('a', 100), str_repeat('a', 100)];
        yield 'the longest title of an external resource' => ['external', 'title', str_repeat('a', 200), str_repeat('a', 200)];
        yield 'a summary with spaces' => ['external', 'summary', '  Un   resumen ', 'Un resumen'];
        yield 'the longest summary' => ['external', 'summary', str_repeat('a', 300), str_repeat('a', 300)];
    }

    #[DataProvider('validFieldActions')]
    public function testItPreparesAFieldActionThatFollowsTheRuleOfItsForm(string $type, string $field, string $value, string $expected): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => $field, 'value' => $value]]], \JSON_THROW_ON_ERROR))),
            self::inputFor($type),
        );

        self::assertCount(1, $reply->fieldActions);
        self::assertSame($field, $reply->fieldActions[0]->field);
        self::assertSame($expected, $reply->fieldActions[0]->value);
        self::assertSame([], $reply->warnings);
    }

    /**
     * @return iterable<string, array{string, string, mixed, AssistantWarning}>
     */
    public static function invalidFieldActions(): iterable
    {
        yield 'a title too short' => ['post', 'title', 'A', AssistantWarning::Field];
        yield 'a title too long' => ['post', 'title', str_repeat('a', 101), AssistantWarning::Field];
        yield 'a slug the site cannot serve' => ['post', 'slug', 'Un Slug', AssistantWarning::Field];
        yield 'a meta description too long' => ['post', 'meta_description', str_repeat('a', 201), AssistantWarning::Field];
        yield 'an empty alternative text' => ['image', 'alt', '  ', AssistantWarning::Field];
        yield 'an alternative text too long' => ['image', 'alt', str_repeat('a', 126), AssistantWarning::Field];
        yield 'a name too short' => ['section', 'name', 'A', AssistantWarning::Field];
        yield 'a name too long' => ['section', 'name', str_repeat('a', 61), AssistantWarning::Field];
        yield 'an author name too long' => ['author', 'name', str_repeat('a', 101), AssistantWarning::Field];
        yield 'an external title too short' => ['external', 'title', 'A', AssistantWarning::Field];
        yield 'a summary too long' => ['external', 'summary', str_repeat('a', 301), AssistantWarning::Field];
        yield 'a field of another kind' => ['post', 'alt', 'Un gato', AssistantWarning::Invalid];
        yield 'a field the kind has not' => ['external', 'meta_description', 'Una descripción', AssistantWarning::Invalid];
        yield 'an unknown field' => ['post', 'robots', 'index', AssistantWarning::Invalid];
        yield 'a value that is not a text' => ['post', 'title', [], AssistantWarning::Field];
    }

    #[DataProvider('invalidFieldActions')]
    public function testItDropsAFieldActionThatDoesNotFollowTheRuleOfItsForm(string $type, string $field, mixed $value, AssistantWarning $warning): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => $field, 'value' => $value]]], \JSON_THROW_ON_ERROR))),
            self::inputFor($type),
        );

        self::assertSame([], $reply->fieldActions);
        self::assertSame([$warning], $reply->warnings);
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>, list<array<string, mixed>>}>
     */
    public static function contentEdits(): iterable
    {
        $marked = [RichTextMother::paragraph('La ', '**palabara**', ' rara')];

        yield 'a fragment within its run' => [$marked, [['text' => 0, 'find' => 'palabara', 'replace' => 'palabra']], [RichTextMother::paragraph('La ', '**palabra**', ' rara')]];
        yield 'a fragment that spans runs' => [$marked, [['text' => 0, 'find' => 'La palabara', 'replace' => 'Una palabra']], [RichTextMother::paragraph('Una palabra rara')]];
        yield 'a whole text unit' => [$marked, [['text' => 0, 'replace' => 'Una frase nueva']], [RichTextMother::paragraph('Una frase nueva')]];
        yield 'an empty find means the whole text unit' => [$marked, [['text' => 0, 'find' => '', 'replace' => 'Una frase nueva']], [RichTextMother::paragraph('Una frase nueva')]];
        yield 'a find wrapped in typographic quotes' => [$marked, [['text' => 0, 'find' => '«palabara»', 'replace' => 'palabra']], [RichTextMother::paragraph('La ', '**palabra**', ' rara')]];
        yield 'a fragment with accents around it' => [[RichTextMother::paragraph('La canción está mal')], [['text' => 0, 'find' => 'está', 'replace' => 'está bien']], [RichTextMother::paragraph('La canción está bien mal')]];
        yield 'the marks after the fragment' => [[RichTextMother::paragraph('La ', '**palabara rara**')], [['text' => 0, 'find' => 'palabara', 'replace' => 'palabra']], [RichTextMother::paragraph('La ', '**palabra rara**')]];
        yield 'the marks before the fragment' => [[RichTextMother::paragraph('La ', '**palabara rara**')], [['text' => 0, 'find' => 'rara', 'replace' => 'extraña']], [RichTextMother::paragraph('La ', '**palabara extraña**')]];
        yield 'a fragment at the edge of a run' => [[RichTextMother::paragraph('La ', '**palabara**')], [['text' => 0, 'find' => 'palabara', 'replace' => 'palabra']], [RichTextMother::paragraph('La ', '**palabra**')]];
        yield 'two edits of the same text unit' => [[RichTextMother::paragraph('Hola, faltua y palabra repetida palabra.')], [['text' => 0, 'find' => 'faltua', 'replace' => 'falta'], ['text' => 0, 'find' => 'palabra repetida palabra', 'replace' => 'palabra repetida']], [RichTextMother::paragraph('Hola, falta y palabra repetida.')]];
        yield 'a quote leaves its source alone' => [
            [['type' => 'quote', 'paragraphs' => [RichTextMother::text('Una cita')], 'source' => 'Alguien']],
            [['text' => 0, 'find' => 'Una cita', 'replace' => 'Otra cita']],
            [['type' => 'quote', 'paragraphs' => [RichTextMother::text('Otra cita')], 'source' => 'Alguien']],
        ];
        yield 'the items of a list and the cells of a table in order' => [
            [['type' => 'list', 'style' => 'unordered', 'items' => [RichTextMother::text('Uno'), RichTextMother::text('Dos')]], RichTextMother::table(['A', 'B'], [['', 'x']])],
            [['text' => 1, 'find' => 'Dos', 'replace' => 'Dos mejor'], ['text' => 4, 'replace' => 'y']],
            [['type' => 'list', 'style' => 'unordered', 'items' => [RichTextMother::text('Uno'), RichTextMother::text('Dos mejor')]], ['type' => 'table', 'header' => [RichTextMother::text('A'), RichTextMother::text('B')], 'rows' => [[RichTextMother::text('y'), RichTextMother::text('x')]]]],
        ];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<array<string, mixed>> $edits
     * @param list<array<string, mixed>> $expected
     */
    #[DataProvider('contentEdits')]
    public function testItAppliesTheContentEditsInTheOrderItGivesThem(array $blocks, array $edits, array $expected): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => 'content', 'edits' => $edits]]], \JSON_THROW_ON_ERROR))),
            self::postWithContent(...$blocks),
        );

        self::assertNotNull($reply->contentAction);
        self::assertSame(RichTextMother::stored(...$expected), $reply->contentAction->content->toArray());
        self::assertSame([], $reply->warnings);
    }

    public function testItMarksAWholeRewriteOfAFormattedBlockAsLosingItsFormat(): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode([
                'actions' => [['field' => 'content', 'edits' => [['text' => 0, 'replace' => 'Una frase nueva']]]],
            ], \JSON_THROW_ON_ERROR))),
            self::postWithContent(RichTextMother::paragraph('La ', '**palabara**', ' rara')),
        );

        self::assertNotNull($reply->contentAction);
        self::assertTrue($reply->contentAction->changes[0]->losesFormatting);
    }

    public function testItDoesNotOfferAValueTheFieldAlreadyHas(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"title","value":"Un título"}]}')),
            self::post(),
        );

        self::assertSame([], $reply->fieldActions);
        self::assertSame([], $reply->warnings);
    }

    public function testItDoesNotOfferTheSameFieldValueTwice(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"meta_description","value":"Una descripción."},{"field":"meta_description","value":"Una descripción."}]}')),
            self::post(),
        );

        self::assertCount(1, $reply->fieldActions);
    }

    public function testItDoesNotOfferAContentRevisionThatChangesNothing(): void
    {
        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"content","edits":[{"text":0,"find":"palabara","replace":"palabara"}]}]}')),
            self::post(),
        );

        self::assertNull($reply->contentAction);
        self::assertSame([], $reply->warnings);
    }

    public function testItDoesNotOfferOtherFieldsWhileTheEditorSelectedContent(): void
    {
        $input = self::postWithContent(
            RichTextMother::paragraph('Uno'),
            RichTextMother::paragraph('Dos'),
        );
        $resource = $input['resource'];
        self::assertNotNull($resource);
        $resource['selection'] = ['content' => [0]];
        $input['resource'] = $resource;

        $reply = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"title","value":"Otro título"}]}')),
            $input,
        );

        self::assertSame([], $reply->fieldActions);
        self::assertSame([AssistantWarning::Selection], $reply->warnings);
    }

    public function testItWarnsWhenTheImageOfTheResourceCouldNotBeAttached(): void
    {
        $reply = self::ask(
            self::model(new ModelAnswer('He revisado la información de la imagen.', [], false, true)),
            self::image(),
        );

        self::assertSame([AssistantWarning::Image], $reply->warnings);
    }

    public function testItRefusesAnEditWithoutAReason(): void
    {
        $reply = self::ask(
            self::model(new ModelAnswer('Una respuesta.', [[
                'field' => 'content',
                'edits' => [['text' => 0, 'find' => 'palabara', 'replace' => 'palabra']],
            ]], false)),
            self::post(),
        );

        self::assertNull($reply->contentAction);
        self::assertSame([AssistantWarning::Reason], $reply->warnings);
    }

    public function testItOnlyAppliesContentEditsWithinTheSelection(): void
    {
        $input = self::postWithContent(
            RichTextMother::paragraph('Uno'),
            RichTextMother::paragraph('Dos'),
        );
        $resource = $input['resource'];
        self::assertNotNull($resource);
        $resource['selection'] = ['content' => [1]];
        $input['resource'] = $resource;

        $outside = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"content","edits":[{"text":0,"replace":"Otro"}]}]}')),
            $input,
        );
        $inside = self::ask(
            self::model(self::rawActions('{"actions":[{"field":"content","edits":[{"text":1,"replace":"Otro"}]}]}')),
            $input,
        );

        self::assertNull($outside->contentAction);
        self::assertSame([AssistantWarning::Selection], $outside->warnings);
        self::assertNotNull($inside->contentAction);
        self::assertSame([], $inside->warnings);
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>}>
     */
    public static function invalidContentEdits(): iterable
    {
        yield 'a fragment that does not appear' => [[RichTextMother::paragraph('Hola')], [['text' => 0, 'find' => 'Adiós', 'replace' => 'Hola']]];
        yield 'a fragment that appears more than once' => [[RichTextMother::paragraph('eco eco')], [['text' => 0, 'find' => 'eco', 'replace' => 'eco!']]];
        yield 'a text unit that does not exist' => [[RichTextMother::paragraph('Hola')], [['text' => 9, 'find' => 'Hola', 'replace' => 'Adiós']]];
        yield 'an edit that leaves an empty paragraph' => [[RichTextMother::paragraph('Hola')], [['text' => 0, 'replace' => '']]];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<array<string, mixed>> $edits
     */
    #[DataProvider('invalidContentEdits')]
    public function testItDropsAContentEditThatCannotBeApplied(array $blocks, array $edits): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => 'content', 'edits' => $edits]]], \JSON_THROW_ON_ERROR))),
            self::postWithContent(...$blocks),
        );

        self::assertNull($reply->contentAction);
        self::assertSame([AssistantWarning::Content], $reply->warnings);
    }

    /**
     * @return iterable<string, array{string, string, list<array<string, mixed>>, string, ?AssistantWarning}>
     */
    public static function contentRules(): iterable
    {
        yield 'a caption of one short paragraph' => ['image', 'caption', [RichTextMother::paragraph('Un gato en el sofá')], 'Un gato en el sillón', null];
        yield 'a caption beyond its length' => ['image', 'caption', [RichTextMother::paragraph(str_repeat('a', 201))], str_repeat('a', 200).'b', AssistantWarning::Content];
        yield 'a caption of two paragraphs' => ['image', 'caption', [RichTextMother::paragraph('Un gato'), RichTextMother::paragraph('en el sofá')], 'Un gato', AssistantWarning::Content];
        yield 'a long post content' => ['post', 'content', [RichTextMother::paragraph(str_repeat('a', 201))], str_repeat('a', 200).'b', null];
        yield 'a long author bio' => ['author', 'bio', [RichTextMother::paragraph(str_repeat('a', 201))], str_repeat('a', 200).'b', null];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     */
    #[DataProvider('contentRules')]
    public function testItHoldsTheContentOfTheKindToItsRule(string $type, string $field, array $blocks, string $replace, ?AssistantWarning $warning): void
    {
        $reply = self::ask(
            self::model(self::rawActions(json_encode(['actions' => [['field' => $field, 'edits' => [['text' => 0, 'replace' => $replace]]]]], \JSON_THROW_ON_ERROR))),
            self::inputWithContent($type, $field, ...$blocks),
        );

        if (null === $warning) {
            self::assertNotNull($reply->contentAction);
            self::assertSame([], $reply->warnings);

            return;
        }

        self::assertNull($reply->contentAction);
        self::assertSame([$warning], $reply->warnings);
    }

    /**
     * @param Input $input
     */
    private static function ask(ChatModel $model, array $input, Reasoning $reasoning = Reasoning::Off): AssistantResponse
    {
        return (new AssistantResponder($input['messages'], $input['resource'], $reasoning))($model, new ModelChoice('glm-5.4', ['completion', 'tools', 'vision']));
    }

    /**
     * @return Input
     */
    private static function post(): array
    {
        return [
            'messages' => [['role' => 'user', 'content' => 'Revisa este texto.']],
            'resource' => self::postResource(),
        ];
    }

    /**
     * @return Input
     */
    private static function image(): array
    {
        return [
            'messages' => [['role' => 'user', 'content' => 'Revisa la imagen.']],
            'resource' => self::imageResource(),
        ];
    }

    /**
     * @return Input
     */
    private static function general(): array
    {
        return [
            'messages' => [['role' => 'user', 'content' => 'Hola.']],
            'resource' => null,
        ];
    }

    /**
     * @return array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>}
     */
    private static function postResource(): array
    {
        return [
            'id' => 'post-1',
            'type' => 'post',
            'fields' => [
                'title' => 'Un título',
                'slug' => 'un-titulo',
                'meta_description' => '',
                'section' => 'Vida diaria',
                'author' => 'Isaac',
            ],
            'tags' => ['Autismo'],
            'contents' => ['content' => RichTextMother::stored(RichTextMother::paragraph('La palabara rara'))],
        ];
    }

    /**
     * @return array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>}
     */
    private static function imageResource(): array
    {
        return [
            'id' => 'image-1',
            'type' => 'image',
            'fields' => ['alt' => 'Un gato'],
            'tags' => [],
            'contents' => ['caption' => RichTextMother::stored(RichTextMother::paragraph('El gato'))],
        ];
    }

    /**
     * @param array<string, string>                  $fields
     * @param array<string, array<array-key, mixed>> $contents
     *
     * @return Input
     */
    private static function inputFor(string $type, array $fields = [], array $contents = []): array
    {
        return [
            'messages' => [['role' => 'user', 'content' => 'Revisa.']],
            'resource' => [
                'id' => $type.'-1',
                'type' => $type,
                'fields' => $fields,
                'tags' => [],
                'contents' => $contents,
            ],
        ];
    }

    /**
     * @param array<string, mixed> ...$blocks
     *
     * @return Input
     */
    private static function postWithContent(array ...$blocks): array
    {
        return self::inputFor('post', ['title' => 'Un título'], ['content' => RichTextMother::stored(...$blocks)]);
    }

    /**
     * @param array<string, mixed> ...$blocks
     *
     * @return Input
     */
    private static function inputWithContent(string $type, string $field, array ...$blocks): array
    {
        return self::inputFor($type, [], [$field => RichTextMother::stored(...$blocks)]);
    }

    private static function model(string|ModelAnswer $answer): RecordingChatModel
    {
        return new RecordingChatModel(\is_string($answer) ? ModelAnswerMother::text($answer) : $answer);
    }

    /**
     * The words of an answer whose actions are the ones of the JSON given,
     * already taken apart from them as the model adapter does.
     */
    private static function rawActions(string $json): ModelAnswer
    {
        return ModelAnswerMother::withActions(self::actions($json));
    }

    private static function onlyActions(string $json): ModelAnswer
    {
        return ModelAnswerMother::withActions(self::actions($json), '');
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function actions(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        $actions = \is_array($decoded) && \is_array($decoded['actions'] ?? null) ? $decoded['actions'] : [];

        $actions = array_values(array_filter($actions, static fn (mixed $action): bool => \is_array($action)));

        foreach ($actions as &$action) {
            $action['reason'] ??= 'Motivo de la propuesta.';

            if (\is_array($action['edits'] ?? null)) {
                foreach ($action['edits'] as &$edit) {
                    if (\is_array($edit)) {
                        $edit['reason'] ??= 'Motivo de la corrección.';
                    }
                }
                unset($edit);
            }
        }
        unset($action);

        return $actions;
    }
}
