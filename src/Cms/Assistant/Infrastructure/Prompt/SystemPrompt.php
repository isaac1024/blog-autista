<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\ResourceSnapshot;

/**
 * The instructions the model receives: the editorial prompt, the blog it
 * writes for and, when there is one, the resource being edited.
 */
interface SystemPrompt
{
    /**
     * @param array<string, string> $outlines the numbered text of each content field, keyed by field
     */
    public function for(?ResourceSnapshot $resource, array $outlines, string $digest): string;
}
