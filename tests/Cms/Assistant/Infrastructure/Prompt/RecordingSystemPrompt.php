<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Assistant\Infrastructure\Prompt\SystemPrompt;

/**
 * @internal
 */
final class RecordingSystemPrompt implements SystemPrompt
{
    /** @var array<string, string> */
    public array $outlines = [];

    public string $digest = '';

    #[\Override]
    public function for(?ResourceSnapshot $resource, array $outlines, string $digest): string
    {
        $this->outlines = $outlines;
        $this->digest = $digest;

        return '' === implode('', $outlines) ? $digest : $digest."\n".implode("\n", $outlines);
    }
}
