<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Infrastructure\Model\AvailableModels;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Exception\CacheException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AvailableModelsTest extends TestCase
{
    private const string KEY = 'key';

    public function testItListsTheModelsOfTheProviderAndWhetherTheySeeImages(): void
    {
        $calls = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options = []) use (&$calls): MockResponse {
            // The client turns the bearer key into its header.
            $headers = $options['headers'] ?? [];
            $shown = null;

            if (\is_string($options['body'] ?? null)) {
                $request = json_decode($options['body'], true);
                $shown = \is_array($request) ? ($request['model'] ?? null) : null;
            }

            $calls[] = [$method, $url, \is_array($headers) && \in_array('Authorization: Bearer '.self::KEY, $headers, true), $shown];

            return new MockResponse(json_encode(match (true) {
                str_ends_with($url, '/api/tags') => ['models' => [['name' => OllamaCatalog::SEES_IMAGES], ['name' => 'an-embedding'], ['name' => OllamaCatalog::BLIND], ['model' => 'without a name']]],
                OllamaCatalog::SEES_IMAGES === $shown => ['capabilities' => ['completion', 'tools', 'vision']],
                'an-embedding' === $shown => ['capabilities' => ['embedding']],
                // Ollama answers something that is not a capability in the middle.
                default => ['capabilities' => ['completion', 7, 'tools']],
            }, \JSON_THROW_ON_ERROR));
        });
        $models = new AvailableModels($http, 'https://ollama.com/', self::KEY, new ArrayAdapter());

        self::assertEquals([
            new ModelChoice(OllamaCatalog::SEES_IMAGES, ['completion', 'tools', 'vision']),
            new ModelChoice(OllamaCatalog::BLIND, ['completion', 'tools']),
        ], $models->all());
        self::assertEquals(new ModelChoice(OllamaCatalog::BLIND, ['completion', 'tools']), $models->find(OllamaCatalog::BLIND));
        self::assertNull($models->find('an-embedding'));
        self::assertEquals(new ModelChoice(OllamaCatalog::SEES_IMAGES, ['completion', 'tools', 'vision']), $models->first());

        self::assertSame([
            ['GET', 'https://ollama.com/api/tags', true, null],
            ['POST', 'https://ollama.com/api/show', true, 'an-embedding'],
            ['POST', 'https://ollama.com/api/show', true, OllamaCatalog::SEES_IMAGES],
            ['POST', 'https://ollama.com/api/show', true, OllamaCatalog::BLIND],
        ], $calls);
    }

    public function testItAsksOllamaOnceAnHourAndNotForEveryMessage(): void
    {
        $calls = 0;
        $http = new MockHttpClient(function (string $method, string $url) use (&$calls): MockResponse {
            ++$calls;
            $body = str_ends_with($url, '/api/tags')
                ? ['models' => [['name' => OllamaCatalog::SEES_IMAGES], ['name' => OllamaCatalog::BLIND]]]
                : ['capabilities' => ['completion', 'tools', 'vision']];

            return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
        });
        $models = new AvailableModels($http, 'https://ollama.com', self::KEY, new ArrayAdapter());

        $models->all();
        $models->find(OllamaCatalog::BLIND);
        $models->first();

        // The list, and each of its models once.
        self::assertSame(3, $calls);
    }

    public function testItKeepsTheListAnHour(): void
    {
        $item = self::createMock(ItemInterface::class);
        $item->expects(self::once())->method('expiresAfter')->with(3600)->willReturnSelf();
        $cache = self::createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(static function (string $key, callable $read) use ($item): array {
            return \is_array($models = $read($item)) ? $models : [];
        });

        self::assertNotSame([], new AvailableModels(OllamaCatalog::client(), 'https://ollama.com', self::KEY, $cache)->all());
    }

    public function testItKeepsNoFailureAndAsksAgain(): void
    {
        $cache = new ArrayAdapter();
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse('', ['http_code' => 503]);
        });
        $models = new AvailableModels($http, 'https://ollama.com', self::KEY, $cache);

        self::assertSame([], $models->all());
        self::assertSame([], $models->all());

        self::assertSame(2, $calls);
    }

    public function testItSaysNothingWhenTheCacheFails(): void
    {
        $cache = self::createStub(CacheInterface::class);
        $cache->method('get')->willThrowException(new CacheException('Cache unavailable.'));

        self::assertSame([], new AvailableModels(self::createStub(HttpClientInterface::class), 'https://ollama.com', self::KEY, $cache)->all());
    }

    public function testItAsksNothingWhenItIsNotConfigured(): void
    {
        $http = self::createMock(HttpClientInterface::class);
        $http->expects(self::never())->method('request');

        self::assertSame([], new AvailableModels($http, '  ', self::KEY, new ArrayAdapter())->all());
        self::assertSame([], new AvailableModels($http, 'https://ollama.com', ' ', new ArrayAdapter())->all());
    }

    public function testItOffersAModelOllamaCannotDescribeWithoutImages(): void
    {
        $http = new MockHttpClient([
            new MockResponse(json_encode(['models' => [['name' => OllamaCatalog::SEES_IMAGES], ['name' => OllamaCatalog::BLIND]]], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['capabilities' => ['completion', 'tools', 'vision']], \JSON_THROW_ON_ERROR)),
            new MockResponse('', ['http_code' => 404]),
        ]);

        self::assertEquals(
            [new ModelChoice(OllamaCatalog::SEES_IMAGES, ['completion', 'tools', 'vision']), new ModelChoice(OllamaCatalog::BLIND, [])],
            new AvailableModels($http, 'https://ollama.com', self::KEY, new ArrayAdapter())->all(),
        );
    }
}
