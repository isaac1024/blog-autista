<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Image;

use Cms\Assistant\Domain\ResourceSnapshot;

/**
 * The file of the image being edited, when it has one, so the model can look
 * at it. The rest of the resources have no image of their own.
 */
interface ResourceImage
{
    /**
     * The path of the image file, readable by the server; null when the
     * resource is not an image or its file cannot be read.
     */
    public function path(ResourceSnapshot $resource): ?string;
}
