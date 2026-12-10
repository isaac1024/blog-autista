<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Cancellation;

use Cms\Assistant\Domain\Cancellation;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps, for a couple of minutes, that the editor stopped waiting for a
 * request, so the server does not send the repair call nor answer a turn the
 * panel has already discarded. A call already sent to the provider cannot be
 * interrupted from PHP: it is checked before and after each model call.
 */
final readonly class AssistantCancellation
{
    private const string PREFIX = 'assistant.cancel.';

    private const int TTL = 120;

    public function __construct(
        #[Autowire(service: 'cms.assistant_cancel.cache')]
        private CacheItemPoolInterface $cache,
    ) {}

    public function watch(?string $requestId): Cancellation
    {
        if (!self::valid($requestId)) {
            return Cancellation::never();
        }

        return Cancellation::while(function () use ($requestId): bool {
            $item = $this->cache->getItem(self::PREFIX.$requestId);

            return $item->isHit() && true === $item->get();
        });
    }

    public function cancel(string $requestId): bool
    {
        if (!self::valid($requestId)) {
            return false;
        }

        $item = $this->cache->getItem(self::PREFIX.$requestId);
        $item->set(true);
        $item->expiresAfter(self::TTL);
        $this->cache->save($item);

        return true;
    }

    private static function valid(?string $requestId): bool
    {
        return null !== $requestId && 1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $requestId);
    }
}
