<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * Whether the editor has stopped waiting for the answer. It is checked at the
 * boundaries of the work, because a call already sent to the provider cannot
 * be interrupted from PHP.
 */
final readonly class Cancellation
{
    /**
     * @param \Closure(): bool $requested
     */
    private function __construct(private \Closure $requested) {}

    public static function never(): self
    {
        return new self(static fn (): bool => false);
    }

    /**
     * @param \Closure(): bool $requested
     */
    public static function while(\Closure $requested): self
    {
        return new self($requested);
    }

    public function requested(): bool
    {
        return ($this->requested)();
    }

    /**
     * Stops the work before it sends another request to the provider.
     */
    public function throwIfRequested(): void
    {
        if ($this->requested()) {
            throw new AssistantCancelled();
        }
    }
}
