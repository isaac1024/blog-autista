<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Image;

use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Image\Application\ImageFinder;
use Cms\Image\Application\ImageNotFound;
use Cms\Image\Domain\ImageRepository;
use Psr\Log\LoggerInterface;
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
        private LoggerInterface $logger,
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
        } catch (ImageNotFound) {
            // The editor may hold an id of an image that was just deleted.
            return null;
        } catch (\Throwable $error) {
            $this->logger->error('The image of the assistant could not be found.', ['exception' => $error, 'image' => $resource->id]);

            return null;
        }

        $path = \sprintf('%s/%s', rtrim($this->directory, '/'), $image->path);

        if (is_file($path) && is_readable($path)) {
            return $path;
        }

        $this->logger->warning('The file of the image of the assistant is not readable.', ['image' => $resource->id, 'path' => $path]);

        return null;
    }
}
