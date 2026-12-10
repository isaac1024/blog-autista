<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Image;

use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Assistant\Infrastructure\Image\CmsImageFile;
use Cms\Image\Domain\ImageRepository;
use Cms\Tests\Image\Domain\ImageIdMother;
use Cms\Tests\Image\Domain\ImageMother;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class CmsImageFileTest extends KernelTestCase
{
    private Filesystem $files;

    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->files = new Filesystem();
        $this->directory = sys_get_temp_dir().'/assistant-images-'.bin2hex(random_bytes(6));
        $this->files->mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->files->remove($this->directory);
    }

    public function testItFindsTheFileOfTheImageBeingEdited(): void
    {
        $id = ImageIdMother::random()->value();
        $image = ImageMother::published(id: $id);
        self::getContainer()->get(ImageRepository::class)->save($image);
        $path = $this->directory.'/'.$image->path()->value();
        $this->files->mkdir(\dirname($path));
        file_put_contents($path, 'image');

        self::assertSame($path, $this->file()->path(self::image($id)));
    }

    public function testItFindsTheFileWhenTheStorageIsNamedWithATrailingSlash(): void
    {
        $id = ImageIdMother::random()->value();
        $image = ImageMother::published(id: $id);
        self::getContainer()->get(ImageRepository::class)->save($image);
        $path = $this->directory.'/'.$image->path()->value();
        $this->files->mkdir(\dirname($path));
        file_put_contents($path, 'image');
        $file = new CmsImageFile(self::getContainer()->get(ImageRepository::class), new NullLogger(), $this->directory.'/');

        self::assertSame($path, $file->path(self::image($id)));
    }

    public function testItAnswersNothingWhenTheFileIsNotThere(): void
    {
        $id = ImageIdMother::random()->value();
        self::getContainer()->get(ImageRepository::class)->save(ImageMother::published(id: $id));

        self::assertNull($this->file()->path(self::image($id)));
    }

    public function testItAnswersNothingForAnImageItDoesNotKnow(): void
    {
        self::assertNull($this->file()->path(self::image(ImageIdMother::random()->value())));
    }

    public function testItAnswersNothingForAResourceThatIsNotAnImage(): void
    {
        $resource = new ResourceSnapshot('post-1', ResourceKind::Post, [], [], []);

        self::assertNull($this->file()->path($resource));
    }

    private function file(): CmsImageFile
    {
        return new CmsImageFile(self::getContainer()->get(ImageRepository::class), new NullLogger(), $this->directory);
    }

    private static function image(string $id): ResourceSnapshot
    {
        return new ResourceSnapshot($id, ResourceKind::Image, ['alt' => 'Un gato'], [], []);
    }
}
