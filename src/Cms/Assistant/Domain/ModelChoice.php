<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * One of the models the assistant can talk to, as the editor chose it: its
 * name at the provider and what it can do, in the words of the provider.
 */
final readonly class ModelChoice
{
    public const string COMPLETION = 'completion';
    public const string TOOLS = 'tools';
    public const string THINKING = 'thinking';
    public const string VISION = 'vision';

    /** @param list<string> $capabilities */
    public function __construct(
        public string $name,
        public array $capabilities,
    ) {}

    /**
     * Whether the model answers a conversation. An empty list means Ollama
     * could not describe it, so it is given the benefit of the doubt.
     */
    public function completes(): bool
    {
        return [] === $this->capabilities || \in_array(self::COMPLETION, $this->capabilities, true);
    }

    public function callsTools(): bool
    {
        return \in_array(self::TOOLS, $this->capabilities, true);
    }

    public function thinks(): bool
    {
        return \in_array(self::THINKING, $this->capabilities, true);
    }

    public function seesImages(): bool
    {
        return \in_array(self::VISION, $this->capabilities, true);
    }
}
