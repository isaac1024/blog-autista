<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Model\OllamaChatModel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OllamaChatModelTest extends TestCase
{
    public function testItSendsWhetherTheEditorAskedForReasoning(): void
    {
        $body = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options = []) use (&$body): MockResponse {
            $body = $options['body'] ?? '';

            return new MockResponse(
                json_encode(['message' => ['content' => 'Hola.'], 'done' => true], \JSON_THROW_ON_ERROR),
                ['response_headers' => ['content-type' => 'application/json']],
            );
        });
        $model = new OllamaChatModel($client, 'https://ollama.com', 'key', 'deepseek-v4.1-flash', 'gemma4:31b');

        self::assertSame('Hola.', $model->reply('Responde.', [], null, Reasoning::On));

        self::assertIsString($body);
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertTrue($payload['think'] ?? null);
    }

    public function testItRefusesToCallTheModelWithoutTheApiKey(): void
    {
        $model = new OllamaChatModel(
            self::createStub(HttpClientInterface::class),
            'https://ollama.com',
            '',
            'deepseek-v4.1-flash',
            'gemma4:31b',
        );

        self::expectExceptionObject(AssistantUnavailable::notConfigured());

        $model->reply('Responde.', []);
    }

    public function testItWrapsAFailureOfTheModel(): void
    {
        $client = self::createStub(HttpClientInterface::class);
        $client->method('withOptions')->willReturnSelf();
        $client->method('request')->willThrowException(new \RuntimeException('No route to host.'));

        $model = new OllamaChatModel($client, 'https://ollama.com', 'key', 'deepseek-v4.1-flash', 'gemma4:31b');

        self::expectExceptionObject(AssistantUnavailable::because(new \RuntimeException('No route to host.')));

        $model->reply('Responde.', []);
    }
}
