<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Controller;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Cancellation\AssistantCancellation;
use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use Cms\Assistant\Infrastructure\Model\AvailableModels;
use Cms\Tests\Assistant\Domain\RecordingChatModel;
use Cms\Tests\Assistant\Infrastructure\Model\OllamaCatalog;
use Cms\Tests\Shared\Infrastructure\CmsWebTestCase;
use Shared\Domain\RichText\RichText;
use Shared\Infrastructure\RichText\TiptapRichText;
use Shared\Tests\Domain\RichText\RichTextMother;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AssistantChatControllerTest extends CmsWebTestCase
{
    private const string HOST = 'http://cms.blogautista.localhost';

    private const string REQUEST_ID = '6f9619ff-8b86-4d01-b42d-00cf4fc964ff';

    public function testItAcceptsACancellationOfARequest(): void
    {
        $client = self::createAuthenticatedClient();
        $token = $this->csrfToken($client, 'cms_assistant_cancel');

        $client->request(
            'POST',
            self::HOST.'/assistant/cancel',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['_token' => $token, 'requestId' => self::REQUEST_ID], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(204);
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertTrue(self::getContainer()->get(AssistantCancellation::class)->watch(self::REQUEST_ID)->requested());
    }

    public function testItDoesNotCallTheModelForARequestStoppedBeforeItStarts(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::model('No debería llegar.');
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());
        self::getContainer()->get(AssistantCancellation::class)->cancel(self::REQUEST_ID);

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'), self::REQUEST_ID);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($model->conversation);
    }

    public function testItRefusesACancellationWithoutAWellFormedRequest(): void
    {
        $client = self::createAuthenticatedClient();
        $token = $this->csrfToken($client, 'cms_assistant_cancel');

        $client->request(
            'POST',
            self::HOST.'/assistant/cancel',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['_token' => $token, 'requestId' => 'not-a-request'], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(422);
    }

    public function testItRedirectsAnonymousVisitorsToTheLoginForm(): void
    {
        $client = self::createClient();

        $this->chat($client, ['messages' => [['role' => 'user', 'content' => 'Hola.']]]);

        self::assertResponseRedirects(self::HOST.'/login');
    }

    public function testItRedirectsAnonymousVisitorsFromTheCatalogue(): void
    {
        $client = self::createClient();

        $client->request('GET', self::HOST.'/assistant/models', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseRedirects(self::HOST.'/login');
    }

    public function testTheAnswerIsNotStored(): void
    {
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model('Hola.'));
        self::getContainer()->set(AvailableModels::class, self::catalog());
        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    public function testTheCatalogueIsNotStored(): void
    {
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $client->request('GET', self::HOST.'/assistant/models', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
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
        self::getContainer()->set(AvailableModels::class, self::catalog());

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
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.', null, true));

        self::assertResponseIsSuccessful();
        self::assertSame(Reasoning::On, $model->reasoning);
    }

    public function testItAppliesTheContentEditsAndReturnsTheCanonicalDocument(): void
    {
        $reply = json_encode([
            'reply' => 'He revisado el texto.',
            'actions' => [[
                'field' => 'content',
                'label' => 'Correcciones',
                'reason' => 'Motivo de la propuesta.',
                'value' => null,
                'edits' => [[
                    'text' => 0,
                    'find' => 'palabara',
                    'replace' => 'palabra',
                    'reason' => 'Motivo de la corrección.',
                ]],
            ]],
        ], \JSON_THROW_ON_ERROR);
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model($reply));
        self::getContainer()->set(AvailableModels::class, self::catalog());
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
        self::assertSame('Motivo de la propuesta.', $action['reason'] ?? null);
        self::assertIsString($action['value'] ?? null);
        self::assertSame(RichTextMother::stored(RichTextMother::paragraph('La palabra rara')), new TiptapRichText()->toStored($action['value']));
        $changes = $action['changes'] ?? null;
        self::assertIsArray($changes);
        self::assertCount(1, $changes);
        self::assertIsArray($changes[0]);
        $change = $changes[0];
        self::assertSame('La palabara rara', $change['before'] ?? null);
        self::assertSame('La palabra rara', $change['after'] ?? null);
        self::assertSame('Motivo de la corrección.', $change['reason'] ?? null);
        self::assertFalse($change['losesFormatting'] ?? true);
    }

    public function testItSendsTheSelectedBlocksToTheModel(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::model('Hola.');
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());
        $payload = $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Revisa solo esto.', $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('Hola')))));
        $payload['selection'] = ['field' => 'content', 'texts' => [0]];

        $this->chat($client, $payload);

        self::assertResponseIsSuccessful();
        $resource = $model->conversation?->resource;
        self::assertNotNull($resource);
        self::assertSame(['content' => [0]], $resource->selection);
    }

    public function testItRefusesASelectionOutsideTheContent(): void
    {
        $client = self::createAuthenticatedClient();
        $payload = $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Revisa solo esto.', $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('Hola')))));
        $payload['selection'] = ['field' => 'content', 'texts' => [4]];

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItPreparesTheAltTextAndTheCaptionOfAnImage(): void
    {
        $reply = json_encode([
            'reply' => 'He revisado la imagen.',
            'actions' => [
                [
                    'field' => 'alt',
                    'label' => 'Alternativa',
                    'reason' => 'Motivo de la propuesta.',
                    'value' => 'Un gato negro',
                    'edits' => [],
                ],
                [
                    'field' => 'caption',
                    'label' => 'Pie',
                    'reason' => 'Motivo de la propuesta.',
                    'value' => null,
                    'edits' => [[
                        'text' => 0,
                        'find' => 'gato',
                        'replace' => 'gato negro',
                        'reason' => 'Motivo de la corrección.',
                    ]],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);
        $client = self::createAuthenticatedClient();
        $model = self::model($reply);
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());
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
        self::assertSame('Un gato', $answer['actions'][0]['previous'] ?? null);
        self::assertSame('Motivo de la propuesta.', $answer['actions'][0]['reason'] ?? null);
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
        $reply = json_encode([
            'reply' => 'Una respuesta.',
            'actions' => [[
                'field' => 'title',
                'label' => '',
                'reason' => 'Demasiado corto.',
                'value' => 'A',
                'edits' => [],
            ]],
        ], \JSON_THROW_ON_ERROR);
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model($reply));
        self::getContainer()->set(AvailableModels::class, self::catalog());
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

    public function testItTellsWhichModelsThePanelMayChooseFrom(): void
    {
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $client->request('GET', self::HOST.'/assistant/models');

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['name' => OllamaCatalog::SEES_IMAGES, 'capabilities' => ['completion', 'thinking', 'tools', 'vision']],
            ['name' => OllamaCatalog::BLIND, 'capabilities' => ['completion', 'tools', 'thinking']],
        ], json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testItSendsTheModelTheEditorChose(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::model('Hola desde el modelo ciego.');
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());
        $payload = $this->imagePayload($this->csrfToken($client, 'cms_assistant_chat'), 'Revisa la imagen.', $this->tiptap(RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('El gato')))));
        $payload['model'] = OllamaCatalog::BLIND;

        $this->chat($client, $payload);

        self::assertResponseIsSuccessful();
        $answer = $this->answer($client);
        self::assertSame(OllamaCatalog::BLIND, $answer['model']);
        self::assertSame('Hola desde el modelo ciego.', $answer['reply']);
        self::assertSame(['no_vision'], $answer['warnings']);
        self::assertSame(OllamaCatalog::BLIND, $model->choice?->name);
    }

    public function testItRefusesAModelTheProviderDoesNotHave(): void
    {
        $client = self::createAuthenticatedClient();
        $model = self::createMock(ChatModel::class);
        $model->expects(self::never())->method('reply');
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());
        $payload = $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.');
        $payload['model'] = 'gpt-oss:120b';

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['error' => 'unknown_model'], json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testItSaysTheAssistantIsUnavailableWhenNoModelAnswersFromOllama(): void
    {
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, self::model('Hola.'));
        self::getContainer()->set(AvailableModels::class, self::unanswered());

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'));

        self::assertResponseStatusCodeSame(503);
        self::assertSame(['error' => 'unavailable'], $this->answer($client));
    }

    public function testItSaysTheAssistantIsUnavailableWhenTheModelCannotBeReached(): void
    {
        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willThrowException(AssistantUnavailable::notConfigured());
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $this->chat($client, $this->payload($this->csrfToken($client, 'cms_assistant_chat'), 'Hola.'));

        self::assertResponseStatusCodeSame(503);
        self::assertSame(['error' => 'unavailable'], $this->answer($client));
    }

    public function testItTellsThePanelWhenNoModelAnswersFromOllama(): void
    {
        $client = self::createAuthenticatedClient();
        self::getContainer()->set(AvailableModels::class, self::unanswered());

        $client->request('GET', self::HOST.'/assistant/models');

        self::assertResponseStatusCodeSame(503);
        self::assertSame(['error' => 'unavailable'], $this->answer($client));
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
        self::getContainer()->set(AvailableModels::class, self::catalog());
        $token = $this->csrfToken($client, 'cms_assistant_chat');
        $payload = ['_token' => $token, 'messages' => [['role' => 'user', 'content' => 'Hola.']], 'model' => OllamaCatalog::SEES_IMAGES];

        for ($message = 1; $message <= 30; ++$message) {
            $this->chat($client, $payload);
            self::assertResponseIsSuccessful();
        }

        $this->chat($client, $payload);

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['error' => 'rate_limited'], $this->answer($client));
    }

    private static function model(string $reply): RecordingChatModel
    {
        return new RecordingChatModel(new ActionExtractor()->extract($reply));
    }

    private static function unanswered(): AvailableModels
    {
        return new AvailableModels(new MockHttpClient(new MockResponse('', ['http_code' => 503])), 'https://ollama.com', 'key', new ArrayAdapter());
    }

    private static function catalog(): AvailableModels
    {
        return new AvailableModels(OllamaCatalog::client(), 'https://ollama.com', 'key', new ArrayAdapter());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function chat(KernelBrowser $client, array $payload, ?string $requestId = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if (null !== $requestId) {
            $server['HTTP_X_REQUEST_ID'] = $requestId;
        }

        $client->request(
            'POST',
            self::HOST.'/assistant/chat',
            server: $server,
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
            'model' => OllamaCatalog::SEES_IMAGES,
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
            'model' => OllamaCatalog::SEES_IMAGES,
        ];
    }

    private function tiptap(RichText $content): string
    {
        return json_encode(new TiptapRichText()->toTiptap($content->toArray()), \JSON_THROW_ON_ERROR);
    }
}
