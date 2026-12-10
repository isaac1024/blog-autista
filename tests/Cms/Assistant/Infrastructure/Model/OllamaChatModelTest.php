<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Model\ActionExtractor;
use Cms\Assistant\Infrastructure\Model\OllamaChatModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

final class OllamaChatModelTest extends TestCase
{
    public function testItSendsTheToolAndWhetherTheEditorAskedForReasoning(): void
    {
        $body = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options = []) use (&$body): MockResponse {
            $body = $options['body'] ?? '';

            return new MockResponse(
                json_encode(['message' => ['content' => 'Hola.'], 'done' => true], \JSON_THROW_ON_ERROR),
                ['response_headers' => ['content-type' => 'application/json']],
            );
        });
        $model = new OllamaChatModel($client, 'http://localhost:11434', 'key');

        self::assertSame('Hola.', $model->reply('Responde.', [], self::choice(), null, Reasoning::On));

        self::assertIsString($body);
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('deepseek-v4.1-flash', $payload['model'] ?? null);
        self::assertSame(['temperature' => 0.4], $payload['options'] ?? null);
        self::assertTrue($payload['think'] ?? null);
        $tools = $payload['tools'] ?? null;
        self::assertIsArray($tools);
        $tool = $tools[0] ?? null;
        self::assertIsArray($tool);
        self::assertSame('function', $tool['type'] ?? null);
        $function = $tool['function'] ?? null;
        self::assertIsArray($function);
        self::assertSame('propose_actions', $function['name'] ?? null);
        $parameters = $function['parameters'] ?? null;
        self::assertIsArray($parameters);
        $properties = $parameters['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertArrayHasKey('reply', $properties);
        self::assertArrayHasKey('actions', $properties);
        $actions = $properties['actions'] ?? null;
        self::assertIsArray($actions);
        self::assertSame(10, $actions['maxItems'] ?? null);
        $actionItems = $actions['items'] ?? null;
        self::assertIsArray($actionItems);
        $actionProperties = $actionItems['properties'] ?? null;
        self::assertIsArray($actionProperties);
        $edits = $actionProperties['edits'] ?? null;
        self::assertIsArray($edits);
        self::assertSame(100, $edits['maxItems'] ?? null);
        $editItems = $edits['items'] ?? null;
        self::assertIsArray($editItems);
        $editItemProperties = $editItems['properties'] ?? null;
        self::assertIsArray($editItemProperties);
        $text = $editItemProperties['text'] ?? null;
        self::assertIsArray($text);
        self::assertSame(0, $text['minimum'] ?? null);
        self::assertArrayNotHasKey('format', $payload);
        self::assertArrayNotHasKey('response_format', $payload);
    }

    public function testItSendsStructuredOutputToAModelWithoutToolsAndDoesNotAskItToThink(): void
    {
        $body = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options = []) use (&$body): MockResponse {
            $body = $options['body'] ?? '';

            return new MockResponse(
                json_encode(['message' => ['content' => '{"reply":"Hola.","actions":[]}'], 'done' => true], \JSON_THROW_ON_ERROR),
                ['response_headers' => ['content-type' => 'application/json']],
            );
        });
        $model = new OllamaChatModel($client, 'https://ollama.com', 'key');

        self::assertSame('{"reply":"Hola.","actions":[]}', $model->reply('Responde.', [], new ModelChoice('gpt-oss:20b', ['completion']), null, Reasoning::On));

        self::assertIsString($body);
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertArrayNotHasKey('tools', $payload);
        self::assertArrayNotHasKey('think', $payload);
        $format = $payload['format'] ?? null;
        self::assertIsArray($format);
        self::assertSame('object', $format['type'] ?? null);
        $properties = $format['properties'] ?? null;
        self::assertIsArray($properties);
        $actions = $properties['actions'] ?? null;
        self::assertIsArray($actions);
        self::assertSame(10, $actions['maxItems'] ?? null);
    }

    public function testItSendsTheConversationInOrderAndTheImageWithTheLastTurn(): void
    {
        $image = (string) tempnam(sys_get_temp_dir(), 'assistant-image-');
        file_put_contents($image, 'image');
        $body = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options = []) use (&$body): MockResponse {
            $body = $options['body'] ?? '';

            return new MockResponse(
                json_encode(['message' => ['content' => 'Hola.'], 'done' => true], \JSON_THROW_ON_ERROR),
                ['response_headers' => ['content-type' => 'application/json']],
            );
        });

        try {
            new OllamaChatModel($client, 'https://ollama.com', 'key')->reply('Responde.', [
                new ChatMessage(ChatRole::User, 'Primera.'),
                new ChatMessage(ChatRole::Assistant, 'Segunda.'),
                new ChatMessage(ChatRole::User, 'Tercera.'),
            ], self::choice(), $image);
        } finally {
            unlink($image);
        }

        self::assertIsString($body);
        /** @var array{messages: list<array{role: string, content: string, images?: list<string>}>} $payload */
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        $messages = $payload['messages'];
        self::assertSame(['system', 'user', 'assistant', 'user'], array_column($messages, 'role'));
        self::assertSame('Responde.', $messages[0]['content'] ?? null);
        self::assertSame('Primera.', $messages[1]['content'] ?? null);
        self::assertSame('Segunda.', $messages[2]['content'] ?? null);
        self::assertSame('Tercera.', $messages[3]['content'] ?? null);
        self::assertArrayNotHasKey('images', $messages[1]);
        self::assertArrayNotHasKey('images', $messages[2]);
        self::assertSame([base64_encode('image')], $messages[3]['images'] ?? null);
    }

    public function testItKeepsTheActionsOfEveryToolCall(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse(
            json_encode([
                'message' => [
                    'content' => '',
                    'tool_calls' => [
                        ['function' => ['name' => 'propose_actions', 'arguments' => ['reply' => 'Hola.', 'actions' => [['field' => 'title']]]]],
                        ['function' => ['name' => 'propose_actions', 'arguments' => ['reply' => '', 'actions' => [['field' => 'slug']]]]],
                    ],
                ],
                'done' => true,
            ], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type' => 'application/json']],
        ));
        $model = new OllamaChatModel($client, 'https://ollama.com', 'key');

        $answer = json_decode($model->reply('Responde.', [], self::choice()), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['reply' => 'Hola.', 'actions' => [['field' => 'title'], ['field' => 'slug']]], $answer);
    }

    public function testItSaysAnAnswerWasInvalidWhenOneOfSeveralToolCallsIsMalformed(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse(
            json_encode([
                'message' => [
                    'content' => '',
                    'tool_calls' => [
                        ['function' => ['name' => 'propose_actions', 'arguments' => ['reply' => 'Hola.', 'actions' => [['field' => 'title']]]]],
                        ['function' => ['name' => 'propose_actions', 'arguments' => ['reply' => '', 'actions' => 'malformado']]],
                    ],
                ],
                'done' => true,
            ], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type' => 'application/json']],
        ));
        $model = new OllamaChatModel($client, 'https://ollama.com', 'key');

        $answer = new ActionExtractor()->extract($model->reply('Responde.', [], self::choice()));

        self::assertSame('Hola.', $answer->text);
        self::assertSame([['field' => 'title']], $answer->actions);
        self::assertTrue($answer->invalidActions);
    }

    public function testItLeavesTimeForARepairBeforeTheProxyGivesUp(): void
    {
        $http = new class(new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode(['message' => ['content' => 'Hola.'], 'done' => true], \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]))) implements HttpClientInterface {
            /** @var array<array-key, mixed> */
            public array $options = [];

            public function __construct(private readonly HttpClientInterface $inner) {}

            /**
             * @param array<array-key, mixed> $options
             */
            #[\Override]
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                return $this->inner->request($method, $url, $options);
            }

            #[\Override]
            public function stream(ResponseInterface|\Traversable|array $responses, ?float $timeout = null): ResponseStreamInterface
            {
                return $this->inner->stream($responses, $timeout);
            }

            /**
             * @param array<array-key, mixed> $options
             */
            #[\Override]
            public function withOptions(array $options): static
            {
                $this->options = $options;

                return $this;
            }
        };

        $answer = new OllamaChatModel($http, 'https://ollama.com', 'key')->reply('Responde.', [], self::choice());

        self::assertSame('Hola.', $answer);
        self::assertSame(['timeout' => 120.0, 'max_duration' => 135.0], $http->options);
    }

    public function testItReadsTheAnswerFromTheToolCall(): void
    {
        $arguments = [
            'reply' => 'Hola.',
            'actions' => [[
                'field' => 'alt',
                'label' => 'Alternativa',
                'reason' => 'Describe mejor la imagen.',
                'value' => 'Un gato negro',
                'edits' => [],
            ]],
        ];
        $client = new MockHttpClient(function (string $method, string $url, array $options = []) use ($arguments): MockResponse {
            return new MockResponse(
                json_encode([
                    'message' => [
                        'content' => '',
                        'tool_calls' => [[
                            'function' => ['name' => 'propose_actions', 'arguments' => $arguments],
                        ]],
                    ],
                    'done' => true,
                ], \JSON_THROW_ON_ERROR),
                ['response_headers' => ['content-type' => 'application/json']],
            );
        });
        $model = new OllamaChatModel($client, 'https://ollama.com', 'key');

        self::assertSame($arguments, json_decode($model->reply('Responde.', [], self::choice()), true, flags: \JSON_THROW_ON_ERROR));
    }

    #[DataProvider('blanks')]
    public function testItRefusesToCallTheModelWithoutTheHostTheKeyOrAModel(string $host, string $apiKey, string $model): void
    {
        $chat = new OllamaChatModel(self::createStub(HttpClientInterface::class), $host, $apiKey);

        self::expectExceptionObject(AssistantUnavailable::notConfigured());

        $chat->reply('Responde.', [], new ModelChoice($model, ['completion']));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function blanks(): iterable
    {
        return [
            'host' => [' ', 'key', 'deepseek-v4.1-flash'],
            'key' => ['https://ollama.com', ' ', 'deepseek-v4.1-flash'],
            'model' => ['https://ollama.com', 'key', '  '],
        ];
    }

    public function testItWrapsAFailureOfTheModel(): void
    {
        $client = self::createStub(HttpClientInterface::class);
        $client->method('withOptions')->willReturnSelf();
        $client->method('request')->willThrowException(new \RuntimeException('No route to host.'));

        $model = new OllamaChatModel($client, 'https://ollama.com', 'key');

        self::expectExceptionObject(AssistantUnavailable::because(new \RuntimeException('No route to host.')));

        $model->reply('Responde.', [], self::choice());
    }

    private static function choice(): ModelChoice
    {
        return new ModelChoice('deepseek-v4.1-flash', ['completion', 'tools', 'thinking']);
    }
}
