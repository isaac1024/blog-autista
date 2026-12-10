<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Controller\ChatInputFactory;
use Cms\Assistant\Infrastructure\Controller\ChatPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\RichText;
use Shared\Infrastructure\RichText\TiptapRichText;
use Shared\Tests\Domain\RichText\RichTextMother;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ChatInputFactoryTest extends TestCase
{
    public function testItReadsTheConversationAndTheResource(): void
    {
        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa el texto.'], ['role' => 'assistant', 'content' => 'Lo reviso.'], ['role' => 'user', 'content' => 'Cambia el título.']],
            [
                'type' => 'post',
                'id' => 'post-1',
                'fields' => ['title' => ' Un título ', 'robots' => 'noindex'],
                'tags' => ['Autismo', 'Autismo', ' Ruido '],
                'contents' => ['content' => self::document(), 'unknown' => self::document()],
            ],
        ));

        self::assertSame([
            ['role' => 'user', 'content' => 'Revisa el texto.'],
            ['role' => 'assistant', 'content' => 'Lo reviso.'],
            ['role' => 'user', 'content' => 'Cambia el título.'],
        ], $input->messages);
        $resource = $input->resource;
        self::assertNotNull($resource);
        self::assertSame('post-1', $resource['id']);
        self::assertSame('post', $resource['type']);
        self::assertSame(['title' => 'Un título'], $resource['fields']);
        self::assertSame(['Autismo', 'Ruido'], $resource['tags']);
        self::assertSame(['content'], array_keys($resource['contents']));
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('Hola')), $resource['contents']['content']);
        self::assertSame(Reasoning::Off, $input->reasoning);
    }

    public function testItReadsWhetherTheEditorAskedForReasoning(): void
    {
        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            null,
            true,
        ));

        self::assertSame(Reasoning::On, $input->reasoning);
    }

    public function testItKeepsTheLastTwelveMessages(): void
    {
        $messages = [];

        for ($index = 1; $index <= 13; ++$index) {
            $messages[] = ['role' => 'user', 'content' => 'Mensaje '.$index];
        }

        $input = self::factory()->create(new ChatPayload($messages, null));

        self::assertCount(12, $input->messages);
        self::assertSame('Mensaje 2', $input->messages[0]['content']);
        self::assertSame('Mensaje 13', $input->messages[11]['content']);
    }

    public function testItReadsTheGeneralChatWithoutAResource(): void
    {
        $input = self::factory()->create(new ChatPayload([['role' => 'user', 'content' => 'Hola.']], null));

        self::assertNull($input->resource);
    }

    public function testItKeepsTheSelectedBlocksOfAContentField(): void
    {
        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::documentWithTwoParagraphs()]],
            false,
            ['field' => 'content', 'texts' => [1, 0, 1]],
        ));
        $resource = $input->resource;

        self::assertNotNull($resource);
        self::assertSame(['content' => [0, 1]], $resource['selection'] ?? null);
    }

    public function testItRefusesASelectionOfAnUnknownBlock(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::document()]],
            false,
            ['field' => 'content', 'texts' => [9]],
        ));
    }

    public function testItRefusesASelectionWithoutTheContentItNames(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            ['type' => 'post', 'id' => 'post-1'],
            false,
            ['field' => 'content', 'texts' => [0]],
        ));
    }

    public function testItRefusesASelectionOutsideAContentField(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::document()]],
            false,
            ['field' => 'title', 'texts' => [0]],
        ));
    }

    public function testItRefusesASelectionThatDoesNotNameAFieldAndItsBlocks(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::document()]],
            false,
            ['field' => 'content'],
        ));
    }

    public function testItRefusesASelectionWithoutAResource(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa solo la selección.']],
            null,
            false,
            ['field' => 'content', 'texts' => [0]],
        ));
    }

    public function testItRefusesAMessageThatIsNotAnObject(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(['Hola.'], null));
    }

    public function testItRefusesAnUnknownRole(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'system', 'content' => 'Hola.']], null));
    }

    public function testItRefusesAConversationThatDoesNotEndWithTheEditor(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'assistant', 'content' => 'Hola.']], null));
    }

    public function testItRefusesAnEmptyConversation(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([], null));
    }

    public function testItRefusesAResourceOfAnUnknownKind(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'user', 'content' => 'Hola.']], ['type' => 'widget', 'id' => 'widget-1']));
    }

    public function testItRefusesAResourceWithoutItsId(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'user', 'content' => 'Hola.']], ['type' => 'post']));
    }

    public function testItRefusesContentTheEditorCannotStore(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'image', 'id' => 'image-1', 'contents' => ['caption' => '{"type":"doc","content":[{"type":"unknown"}]}']],
        ));
    }

    public function testItRefusesAMessageWithoutTextOrTooLong(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'user', 'content' => '   ']], null));
    }

    public function testItAcceptsAMessageOfExactlyItsLength(): void
    {
        $input = self::factory()->create(new ChatPayload([['role' => 'user', 'content' => str_repeat('a', 8000)]], null));

        self::assertSame(str_repeat('a', 8000), $input->messages[0]['content']);
    }

    public function testItAcceptsTwoHundredSelectedBlocks(): void
    {
        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::documentWithParagraphs(200)]],
            false,
            ['field' => 'content', 'texts' => range(0, 199)],
        ));

        self::assertSame(['content' => range(0, 199)], $input->resource['selection'] ?? null);
    }

    public function testItRefusesMoreThanTwoHundredSelectedBlocks(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Revisa la selección.']],
            ['type' => 'post', 'id' => 'post-1', 'contents' => ['content' => self::documentWithParagraphs(201)]],
            false,
            ['field' => 'content', 'texts' => range(0, 200)],
        ));
    }

    public function testItRefusesAMessageBeyondItsLength(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'user', 'content' => str_repeat('a', 8001)]], null));
    }

    public function testItRefusesFieldsThatAreNotAnObject(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'post', 'id' => 'post-1', 'fields' => 'title'],
        ));
    }

    public function testItLeavesOutFieldsThatAreNotTextAndCutsTheOnesThatAreLong(): void
    {
        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            [
                'type' => 'post',
                'id' => 'post-1',
                'fields' => ['title' => ['x'], 'slug' => 1, 'meta_description' => str_repeat('a', 2001)],
            ],
        ));
        $resource = $input->resource;

        self::assertNotNull($resource);
        self::assertSame(['meta_description' => str_repeat('a', 2000)], $resource['fields']);
    }

    public function testItCutsTheTagsItSends(): void
    {
        $tags = [];

        for ($index = 1; $index <= 51; ++$index) {
            $tags[] = 'Etiqueta '.$index;
        }

        $tags = [...$tags, ['x'], '   ', 'Etiqueta 1'];

        $input = self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'post', 'id' => 'post-1', 'tags' => $tags],
        ));
        $resource = $input->resource;

        self::assertNotNull($resource);
        self::assertCount(50, $resource['tags']);
        self::assertSame('Etiqueta 1', $resource['tags'][0]);
    }

    public function testItRefusesContentsThatAreNotAnObject(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'image', 'id' => 'image-1', 'contents' => 'caption'],
        ));
    }

    #[DataProvider('invalidContents')]
    public function testItRefusesAContentThatIsEmptyOrTooLarge(string $content): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'image', 'id' => 'image-1', 'contents' => ['caption' => $content]],
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidContents(): iterable
    {
        yield 'an empty content' => [''];
        yield 'a content beyond its size' => [str_repeat('a', 2_000_001)];
    }

    public function testItRefusesAnIdThatIsTooLong(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload(
            [['role' => 'user', 'content' => 'Hola.']],
            ['type' => 'post', 'id' => str_repeat('a', 81)],
        ));
    }

    public function testItRefusesAResourceTypeThatIsNotAText(): void
    {
        self::expectException(UnprocessableEntityHttpException::class);

        self::factory()->create(new ChatPayload([['role' => 'user', 'content' => 'Hola.']], ['type' => 1, 'id' => 'post-1']));
    }

    private static function factory(): ChatInputFactory
    {
        return new ChatInputFactory(new TiptapRichText());
    }

    private static function document(): string
    {
        return json_encode(
            new TiptapRichText()->toTiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('Hola')))->toArray()),
            \JSON_THROW_ON_ERROR,
        );
    }

    private static function documentWithTwoParagraphs(): string
    {
        return self::documentWithParagraphs(2);
    }

    private static function documentWithParagraphs(int $count): string
    {
        return json_encode(
            new TiptapRichText()->toTiptap(RichText::fromArray(RichTextMother::stored(
                ...array_map(static fn (int $index): array => RichTextMother::paragraph('Párrafo '.$index), range(0, $count - 1)),
            ))->toArray()),
            \JSON_THROW_ON_ERROR,
        );
    }
}
