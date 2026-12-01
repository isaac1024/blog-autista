<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Image;

use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Assistant\Infrastructure\Image\ResourceImage;

/**
 * @internal
 */
final class FixedResourceImage implements ResourceImage
{
    public function __construct(private readonly ?string $path = null) {}

    #[\Override]
    public function path(ResourceSnapshot $resource): ?string
    {
        return $this->path;
    }
}
