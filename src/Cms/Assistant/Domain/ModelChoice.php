<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * One of the models the assistant can talk to, as the editor chose it: its
 * name at the provider and what it can do, in the words of the provider.
 */
final readonly class ModelChoice
{
    public const string VISION = 'vision';

    /** @param list<string> $capabilities */
    public function __construct(
        public string $name,
        public array $capabilities,
    ) {}

    public function seesImages(): bool
    {
        return \in_array(self::VISION, $this->capabilities, true);
    }
}
