<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

/**
 * What the assistant says, with what the editor may apply and what could not
 * be prepared.
 */
final readonly class AssistantResponse
{
    /**
     * @param list<FieldAction>      $fieldActions
     * @param list<AssistantWarning> $warnings
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function __construct(
        public string $text,
        public array $fieldActions,
        public ?ContentAction $contentAction,
        public array $warnings,
        public bool $cancelled = false,
    ) {}

    public static function cancelled(): self
    {
        return new self('', [], null, [], true);
    }
}
