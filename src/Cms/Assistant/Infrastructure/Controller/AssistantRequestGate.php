<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Domain\Cancellation;
use Cms\Assistant\Infrastructure\Cancellation\AssistantCancellation;

/**
 * The two things a message must pass before it reaches the provider: the
 * editor is still waiting for it, and the editor has not spent the quota of
 * the hour. Keeping them together leaves the controller with one collaborator
 * instead of two.
 */
final readonly class AssistantRequestGate
{
    public function __construct(
        private AssistantRateLimit $rateLimit,
        private AssistantCancellation $cancellations,
    ) {}

    public function watch(?string $requestId): Cancellation
    {
        return $this->cancellations->watch($requestId);
    }

    public function accepts(string $key): bool
    {
        return $this->rateLimit->accepts($key);
    }
}
