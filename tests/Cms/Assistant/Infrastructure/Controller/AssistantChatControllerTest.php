<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use Cms\Tests\Assistant\Domain\RecordingChatModel;
use Cms\Tests\Shared\Infrastructure\CmsWebTestCase;
use Shared\Domain\RichText\RichText;
use Shared\Infrastructure\RichText\TiptapRichText;
use Shared\Tests\Domain\RichText\RichTextMother;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class AssistantChatControllerTest extends CmsWebTestCase
{
    private const string HOST = 'http://cms.blogautista.localhost';

    public function testItRedirectsAnonymousVisitorsToTheLoginForm(): void
    {
        $client = self::createClient();

        $this->chat($client, ['messages' => [['role' => 'user', 'content' => 'Hola.']]]);

        self::assertResponseRedirects(self::HOST.'/login');
    }

    public function testItRefusesARequestWithoutTheCsrfToken(): void
    {
        $client = self::createAuthenticatedClient();
        $this->chat($client, ['messages' => [['role' => 'user', 'content' => 'Hola.']]]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItAnswersWithTheWordsOfTheModel(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::model('Hola desde el modelo.');
        self::getContainer()->set(ChatModel::class, $model);

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'));

        self::assertResponseIsSuccessful();
        $answer = $this->answer($client);
        self::assertSame('Hola desde el modelo.', $answer['reply']);
        self::assertSame([], $answer['actions']);
        self::assertSame([], $answer['warnings']);
        self::assertEquals([new ChatMessage(ChatRole::User, 'Hola.')], $model->conversation?->messages);
        self::assertNull($model->conversation?->resource);
        self::assertSame(Reasoning::Off, $model->reasoning);
    }

    public function testItTellsTheModelWhetherTheEditorAskedForReasoning(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::model('Hola desde el modelo.');
        self::getContainer()->set(ChatModel::class, $model);

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.', null, true));

        self::assertResponseIsSuccessful();
        self::assertSame(Reasoning::On, $model->reasoning);
    }

    public function testItAppliesTheContentEditsAndReturnsTheCanonicalDocument(): void
    {
        $reply = <<<'TEXT'
            He revisado el texto.

            ```assistant-actions
            {"actions":[{"field":"content","label":"Correcciones","edits":[{"text":0,"find":"palabara","replace":"palabra"}]}]}
            ```
            TEXT;
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model($reply));
        $content = $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('La palabara rara'))));

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Corrige el texto.', $content));

        self::assertResponseIsSuccessful();
        $answer = $this->answer($client);
        self::assertIsArray($answer['actions']);
        self::assertCount(1, $answer['actions']);
        self::assertIsArray($answer['actions'][0]);
        $action = $answer['actions'][0];
        self::assertSame('content', $action['field'] ?? null);
        self::assertSame('content', $action['kind'] ?? null);
        self::assertSame('Correcciones', $action['label'] ?? null);
        self::assertIsString($action['value'] ?? null);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('La palabra rara')), new TiptapRichText()->toStored($action['value']));
    }

    public function testItPreparesTheAltTextAndTheCaptionOfAnImage(): void
    {
        $reply = <<<'TEXT'
            He revisado la imagen.

            ```assistant-actions
            {"actions":[{"field":"alt","label":"Alternativa","value":"Un gato negro"},{"field":"caption","label":"Pie","edits":[{"text":0,"find":"gato","replace":"gato negro"}]}]}
            ```
            TEXT;
        $client = self::createAuthenticatedClient();
        $model = self::model($reply);
        self::getContainer()->set(ChatModel::class, $model);
        $caption = $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('El gato'))));

        $this->chat($client, $this->imagePayload($this->csrfToken($client, 'cms_assistant_chat'), 'Revisa la imagen.', $caption));

        self::assertResponseIsSuccessful();
        $answer = $this->answer($client);
        self::assertIsArray($answer['actions']);
        self::assertCount(2, $answer['actions']);
        self::assertIsArray($answer['actions'][0]);
        self::assertSame('alt', $answer['actions'][0]['field'] ?? null);
        self::assertSame('field', $answer['actions'][0]['kind'] ?? null);
        self::assertSame('Un gato negro', $answer['actions'][0]['value'] ?? null);
        self::assertIsArray($answer['actions'][1]);
        self::assertSame('caption', $answer['actions'][1]['field'] ?? null);
        self::assertSame('content', $answer['actions'][1]['kind'] ?? null);
        self::assertIsString($answer['actions'][1]['value'] ?? null);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('El gato negro')), new TiptapRichText()->toStored($answer['actions'][1]['value']));
        $request = $model->conversation;
        self::assertNotNull($request);
        $resource = $request->resource;
        self::assertNotNull($resource);
        self::assertSame('image', $resource->kind->value);
        self::assertSame('a2dd35ec-c1fc-45a3-a06d-c9f0c1b4a002', $resource->id);
    }

    public function testItRefusesContentTheEditorCannotStore(): void
    {
        $client = self::createAuthenticatedClient();
        $payload = $this->imagePayload(
            $this->csrfToken($client, 'cms_assistant_chat'),
            'Revisa.',
            '{"type":"doc","content":[{"type":"unknown"}]}',
        );

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItRefusesAResourceWithoutItsId(): void
    {
        $client = self::createAuthenticatedClient();
        $payload = $this->imagePayload(
            $this->csrfToken($client, 'cms_assistant_chat'),
            'Revisa.',
            '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"El gato"}]}]}',
        );
        unset($payload['resource']['id']);

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItNamesWhatItCouldNotPrepare(): void
    {
        $reply = <<<'TEXT'
            Una respuesta.

            ```assistant-actions
            {"actions":[{"field":"title","value":"A"}]}
            ```
            TEXT;
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model($reply));
        $content = $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('Hola'))));

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Cambia el título.', $content));

        self::assertResponseIsSuccessful();
        $answer = $this->answer($client);
        self::assertSame([], $answer['actions']);
        self::assertSame(['field'], $answer['warnings']);
    }

    public function testItSaysTheAssistantIsUnavailableWhenItIsNotConfigured(): void
    {
        $client = self::createAuthenticatedClient();

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'));

        self::assertResponseStatusCodeSame(503);
        self::assertSame(['error' => 'unavailable'], json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testItRefusesAnEmptyConversation(): void
    {
        $client = self::createAuthenticatedClient();

        $this->chat($client, ['_token' => $this->csrfToken($client, 'cms_assistant_chat'), 'messages' => []]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItRateLimitsTheEditorAfterThirtyMessages(): void
    {
        $client = self::createAuthenticatedClient();
        $client->disableReboot();
        self::getContainer()->set(ChatModel::class, self::model('Hola.'));
        $token = $this->csrfToken($client, 'cms_assistant_chat');
        $payload = ['_token' => $token, 'messages' => [['role' => 'user', 'content' => 'Hola.']]];

        for ($message = 1; $message <= 30; ++$message) {
            $this->chat($client, $payload);
            self::assertResponseIsSuccessful();
        }

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(429);
    }

    private static function model(string $reply): RecordingChatModel
    {
        return new RecordingChatModel(new ActionExtractor()->extract($reply));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function chat(KernelBrowser $client, array $payload): void
    {
        $client->request(
            'POST',
            self::HOST.'/assistant/chat',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<mixed>
     */
    private function answer(KernelBrowser $client): array
    {
        $answer = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * @return array{_token: string, messages: list<array{role: string, content: string}>, resource: null|array<string, mixed>, thinking: bool}
     */
    private function payload(string $token, string $message, ?string $content = null, bool $thinking = false): array
    {
        $resource = null === $content ? null : [
            'type' => 'post',
            'id' => 'a2dd35ec-c1fc-45a3-a06d-c9f0c1b4a001',
            'fields' => [
                'title' => 'Un título',
                'slug' => 'un-titulo',
                'meta_description' => '',
                'section' => 'Vida diaria',
                'author' => 'Isaac',
            ],
            'tags' => ['Autismo'],
            'contents' => ['content' => $content],
        ];

        return [
            '_token' => $token,
            'messages' => [['role' => 'user', 'content' => $message]],
            'resource' => $resource,
            'thinking' => $thinking,
        ];
    }

    /**
     * @return array{_token: string, messages: list<array{role: string, content: string}>, resource: array{type: string, id: string, fields: array<string, string>, tags: list<string>, contents: array<string, string>}}
     */
    private function imagePayload(string $token, string $message, string $caption): array
    {
        return [
            '_token' => $token,
            'messages' => [['role' => 'user', 'content' => $message]],
            'resource' => [
                'type' => 'image',
                'id' => 'a2dd35ec-c1fc-45a3-a06d-c9f0c1b4a002',
                'fields' => ['alt' => 'Un gato'],
                'tags' => [],
                'contents' => ['caption' => $caption],
            ],
        ];
    }

    private function tiptap(RichText $content): string
    {
        return json_encode(new TiptapRichText()->toTiptap($content->toArray()), \JSON_THROW_ON_ERROR);
    }
}
