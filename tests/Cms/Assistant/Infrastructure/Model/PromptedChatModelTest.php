<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\AssistantCancelled;
use Cms\Assistant\Domain\Cancellation;
use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use Cms\Assistant\Infrastructure\Model\PromptedChatModel;
use Cms\Assistant\Infrastructure\Prompt\ContentOutline;
use Cms\Assistant\Infrastructure\Prompt\PromptBuilder;
use Cms\Tests\Assistant\Domain\ConversationMother;
use Cms\Tests\Assistant\Infrastructure\Context\FixedBlogContext;
use Cms\Tests\Assistant\Infrastructure\Image\FixedResourceImage;
use Cms\Tests\Assistant\Infrastructure\Prompt\RecordingSystemPrompt;
use PHPUnit\Framework\TestCase;

final class PromptedChatModelTest extends TestCase
{
    public function testItPutsThePromptBeforeTheConversationAndReadsTheActionsOfTheAnswer(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage('/tmp/image.webp'), new ContentOutline()),
            new ActionExtractor(),
        );

        $answer = $model->reply(ConversationMother::image(), self::choice());

        self::assertSame('He revisado la imagen.', $answer->text);
        self::assertCount(1, $answer->actions);
        self::assertSame('alt', $answer->actions[0]['field'] ?? null);
        self::assertSame('Un gato negro', $answer->actions[0]['value'] ?? null);
        self::assertSame('Blog: blog autista'."\n".'[0] Párrafo: «El gato»', $text->system);
        self::assertSame('glm-5.4', $text->model);
        self::assertSame('/tmp/image.webp', $text->image);
        self::assertSame(Reasoning::Off, $text->reasoning);
        self::assertCount(1, $text->messages);
        self::assertSame('Revisa la imagen.', $text->messages[0]->content);
    }

    public function testItKeepsTheImageFromAModelThatCannotSeeIt(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage('/tmp/image.webp'), new ContentOutline()),
            new ActionExtractor(),
        );

        $model->reply(ConversationMother::image(), new ModelChoice('gpt-oss:20b', ['completion', 'tools']));

        self::assertSame('gpt-oss:20b', $text->model);
        self::assertNull($text->image);
    }

    public function testItSaysWhenTheImageOfTheResourceCouldNotBeAttached(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $answer = $model->reply(ConversationMother::image(), new ModelChoice('glm-5.4', ['completion', 'tools', 'vision']));

        self::assertTrue($answer->imageMissing);
        self::assertNull($text->image);
    }

    public function testItPassesWhetherTheEditorAskedForReasoning(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $model->reply(ConversationMother::general(), self::choice(), Reasoning::On);

        self::assertSame(Reasoning::On, $text->reasoning);
    }

    public function testItRepairsAnAnswerThatDescribedActionsWithoutPreparingThem(): void
    {
        $text = new RecordingTextModel();
        $text->replies = [
            json_encode(['reply' => 'Te dejo dos opciones: «Una nutria nadando» y «Una nutria en el río».', 'actions' => []], \JSON_THROW_ON_ERROR),
            json_encode([
                'reply' => '',
                'actions' => [[
                    'field' => 'alt',
                    'label' => 'Opción 1',
                    'reason' => 'Describe la escena.',
                    'value' => 'Una nutria nadando',
                    'edits' => [],
                ]],
            ], \JSON_THROW_ON_ERROR),
        ];
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $answer = $model->reply(ConversationMother::image(), self::choice());

        self::assertSame('Te dejo dos opciones: «Una nutria nadando» y «Una nutria en el río».', $answer->text);
        self::assertCount(1, $answer->actions);
        self::assertSame('alt', $answer->actions[0]['field'] ?? null);
        self::assertSame('Una nutria nadando', $answer->actions[0]['value'] ?? null);
    }

    public function testItKeepsAnAnswerThatPromisesNothingWhenItCannotPrepareActions(): void
    {
        $text = new RecordingTextModel();
        $text->replies = [
            json_encode(['reply' => 'No incluyo ninguna acción porque falta el contexto de la imagen.', 'actions' => []], \JSON_THROW_ON_ERROR),
        ];
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $answer = $model->reply(ConversationMother::image(), self::choice());

        self::assertSame('No incluyo ninguna acción porque falta el contexto de la imagen.', $answer->text);
        self::assertSame([], $answer->actions);
    }

    public function testItAsksTheModelWithTheBlogAloneInTheGeneralChat(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $answer = $model->reply(ConversationMother::general(), self::choice());

        self::assertSame('He revisado la imagen.', $answer->text);
        self::assertSame('Blog: blog autista', $text->system);
        self::assertNull($text->image);
    }

    public function testItDoesNotAskTheModelWhenTheEditorAlreadyStopped(): void
    {
        $text = new RecordingTextModel();
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );

        $this->expectException(AssistantCancelled::class);
        $model->reply(ConversationMother::general(), self::choice(), cancellation: Cancellation::while(static fn (): bool => true));
    }

    public function testItDoesNotRepairWhenTheEditorStopsAfterTheFirstAnswer(): void
    {
        $text = new RecordingTextModel();
        $text->replies = [
            json_encode(['reply' => 'Te dejo dos opciones.', 'actions' => []], \JSON_THROW_ON_ERROR),
            json_encode(['reply' => 'No debería llegar.', 'actions' => []], \JSON_THROW_ON_ERROR),
        ];
        $model = new PromptedChatModel(
            $text,
            new PromptBuilder(new RecordingSystemPrompt(), new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline()),
            new ActionExtractor(),
        );
        $checks = 0;

        $this->expectException(AssistantCancelled::class);

        try {
            $model->reply(ConversationMother::general(), self::choice(), cancellation: Cancellation::while(static function () use (&$checks): bool {
                return ++$checks > 1;
            }));
        } finally {
            self::assertSame(1, $text->calls);
        }
    }

    private static function choice(): ModelChoice
    {
        return new ModelChoice('glm-5.4', ['completion', 'tools', 'vision']);
    }
}
