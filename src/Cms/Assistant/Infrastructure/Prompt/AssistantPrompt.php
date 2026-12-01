<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

/**
 * What the model receives of the assistant: the system prompt of the blog
 * and the resource, and the file of the image to look at when there is one.
 */
final readonly class AssistantPrompt
{
    public function __construct(
        public string $system,
        public ?string $imagePath,
    ) {}
}
