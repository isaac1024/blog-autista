<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Infrastructure\Model\OllamaChatModel;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OllamaChatModelTest extends TestCase
{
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
