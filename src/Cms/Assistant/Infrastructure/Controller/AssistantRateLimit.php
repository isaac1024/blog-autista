<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * How many messages the editor may send in a while, so a loop or a burst
 * does not spend the subscription.
 */
final readonly class AssistantRateLimit
{
    public function __construct(
        #[Target('cms_assistant')]
        private RateLimiterFactoryInterface $limiter,
    ) {}

    public function accepts(string $key): bool
    {
        return $this->limiter->create($key)->consume()->isAccepted();
    }
}
