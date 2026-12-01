<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Image;

use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Image\Application\ImageFinder;
use Cms\Image\Domain\ImageRepository;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds the file of the image being edited through the application finder
 * of its module, so the assistant never reaches into its storage.
 */
#[AsAlias(ResourceImage::class)]
final readonly class CmsImageFile implements ResourceImage
{
    public function __construct(
        private ImageRepository $images,
        #[Autowire('%cms.image.storage_directory%')]
        private string $directory,
    ) {}

    #[\Override]
    public function path(ResourceSnapshot $resource): ?string
    {
        if (ResourceKind::Image !== $resource->kind || '' === $resource->id) {
            return null;
        }

        try {
            $image = new ImageFinder($resource->id)($this->images);
        } catch (\Throwable) {
            return null;
        }

        $path = \sprintf('%s/%s', rtrim($this->directory, '/'), $image->path);

        return is_file($path) && is_readable($path) ? $path : null;
    }
}
