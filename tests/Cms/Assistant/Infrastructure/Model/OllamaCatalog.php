<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Ollama as the tests hear it: two models, the first of which sees images.
 *
 * @internal
 */
final class OllamaCatalog
{
    public const string SEES_IMAGES = 'glm-5.4';

    public const string BLIND = 'gpt-oss:20b';

    public static function client(): MockHttpClient
    {
        return new MockHttpClient([
            new MockResponse(json_encode(['models' => [['name' => self::SEES_IMAGES], ['name' => self::BLIND]]], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['capabilities' => ['completion', 'thinking', 'tools', 'vision']], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['capabilities' => ['completion', 'tools', 'thinking']], \JSON_THROW_ON_ERROR)),
        ]);
    }
}
