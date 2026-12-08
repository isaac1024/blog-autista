<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ModelChoice;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The models the account of Ollama Cloud can use, by name, with what each can
 * do: look at images, call tools, reason. Ollama is asked once an hour and the answer is kept
 * in a pool of the cache, so a message of the panel costs the chat alone.
 * When Ollama cannot answer, nothing is kept: the next request asks again.
 */
final readonly class AvailableModels
{
    private const string KEY = 'assistant.models.v2';

    private const int KEEPS = 3600;

    private const float TIMEOUT = 10.0;

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire('%env(OLLAMA_HOST)%')]
        private string $host,
        #[Autowire('%env(OLLAMA_API_KEY)%')]
        private string $apiKey,
        #[Autowire(service: 'cms.assistant_models.cache')]
        private CacheInterface $cache,
    ) {}

    /**
     * @return list<ModelChoice> empty when the assistant is not configured or Ollama did not answer
     */
    public function all(): array
    {
        try {
            $models = $this->cache->get(self::KEY, $this->read(...));
        } catch (AssistantUnavailable) { // @phpstan-ignore catch.neverThrown (the read runs inside get(), which hands its exception on)
            return [];
        }

        return array_map(static fn (array $model): ModelChoice => new ModelChoice($model['name'], $model['capabilities']), $models);
    }

    /**
     * The model of that name, when the provider has it.
     */
    public function find(string $name): ?ModelChoice
    {
        foreach ($this->all() as $choice) {
            if ($name === $choice->name) {
                return $choice;
            }
        }

        return null;
    }

    /**
     * The first of the list, which the panel falls back to: Ollama answers it
     * in the order of its catalog.
     */
    public function first(): ?ModelChoice
    {
        return $this->all()[0] ?? null;
    }

    /**
     * @return list<array{name: string, capabilities: list<string>}>
     */
    private function read(ItemInterface $item): array
    {
        // Thrown, not returned: the cache keeps nothing of a failed read.
        if ('' === trim($this->host) || '' === trim($this->apiKey)) {
            throw AssistantUnavailable::notConfigured();
        }

        $item->expiresAfter(self::KEEPS);

        try {
            return $this->ask();
        } catch (\Throwable $error) {
            throw AssistantUnavailable::because($error);
        }
    }

    /**
     * @return list<array{name: string, capabilities: list<string>}>
     */
    private function ask(): array
    {
        $tags = $this->http->request('GET', self::url('tags'), self::options())->toArray();
        $names = [];

        foreach (\is_array($tags['models'] ?? null) ? $tags['models'] : [] as $model) {
            if (\is_array($model) && \is_string($model['name'] ?? null) && '' !== $model['name']) {
                $names[] = $model['name'];
            }
        }

        // The provider answers in no steady order; the list and its first stay.
        sort($names, \SORT_STRING);

        $shows = [];

        // Every show is asked before one is read, so they travel together.
        foreach ($names as $name) {
            try {
                $shows[] = $this->http->request('POST', self::url('show'), self::options() + ['json' => ['model' => $name]])->toArray();
            } catch (\Throwable) {
                // A model Ollama will not describe is offered, without images.
                $shows[] = [];
            }
        }

        $models = [];

        foreach ($names as $index => $name) {
            $models[] = [
                'name' => $name,
                'capabilities' => \is_array($capabilities = $shows[$index]['capabilities'] ?? null)
                    ? array_values(array_filter($capabilities, static fn (mixed $capability): bool => \is_string($capability)))
                    : [],
            ];
        }

        return $models;
    }

    private function url(string $path): string
    {
        return rtrim($this->host, '/').'/api/'.$path;
    }

    /**
     * @return array{auth_bearer: string, timeout: float}
     */
    private function options(): array
    {
        return ['auth_bearer' => $this->apiKey, 'timeout' => self::TIMEOUT];
    }
}
