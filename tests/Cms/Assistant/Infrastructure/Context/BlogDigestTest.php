<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Context;

use Cms\Assistant\Infrastructure\Context\BlogDigest;
use Cms\Author\Domain\AuthorRepository;
use Cms\Image\Domain\ImageRepository;
use Cms\Post\Domain\PostRepository;
use Cms\Settings\Domain\SettingsRepository;
use Cms\Taxonomy\Domain\Taxonomy;
use Cms\Taxonomy\Domain\TermRepository;
use Cms\Tests\Author\Domain\AuthorMother;
use Cms\Tests\Image\Domain\ImageMother;
use Cms\Tests\Post\Domain\PostIdMother;
use Cms\Tests\Post\Domain\PostMother;
use Cms\Tests\Settings\Domain\SettingsMother;
use Cms\Tests\Taxonomy\Domain\TermMother;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BlogDigestTest extends KernelTestCase
{
    public function testItTellsTheBlogItsNameItsTaxonomiesItsAuthorsAndItsLatestPosts(): void
    {
        self::bootKernel();
        self::getContainer()->get(SettingsRepository::class)->save(SettingsMother::published(SettingsMother::version(name: 'Blog de prueba')));
        self::getContainer()->get(ImageRepository::class)->save(ImageMother::published(id: PostMother::OPENING_IMAGE));
        self::getContainer()->get(TermRepository::class)->save(TermMother::published(id: PostMother::SECTION, name: 'Vida diaria'));
        self::getContainer()->get(TermRepository::class)->save(TermMother::published(id: PostMother::TAG, taxonomy: Taxonomy::Tag, name: 'Sensorialidad', slug: 'sensorialidad'));
        self::getContainer()->get(AuthorRepository::class)->save(AuthorMother::published(id: PostMother::AUTHOR, name: 'Isaac'));
        self::getContainer()->get(PostRepository::class)->save(PostMother::published(id: PostIdMother::random()->value(), slug: 'un-post'));

        $digest = self::getContainer()->get(BlogDigest::class)();

        self::assertStringContainsString('Blog: Blog de prueba', $digest);
        self::assertStringContainsString('Secciones: Vida diaria', $digest);
        self::assertStringContainsString('Etiquetas: Sensorialidad', $digest);
        self::assertStringContainsString('Autores: Isaac', $digest);
        self::assertStringContainsString('«'.PostMother::TITLE.'» en Vida diaria', $digest);
    }

    public function testItSaysNoneWhenTheBlogHasNothingYet(): void
    {
        self::bootKernel();

        $digest = self::getContainer()->get(BlogDigest::class)();

        self::assertStringNotContainsString('Blog:', $digest);
        self::assertStringContainsString('Secciones: ninguna', $digest);
        self::assertStringContainsString('Etiquetas: ninguna', $digest);
        self::assertStringContainsString('Autores: ninguna', $digest);
        self::assertStringContainsString('Últimos posts publicados: ninguno.', $digest);
    }

    public function testItLeavesOutTheAuthorWhenTheBlogHasNone(): void
    {
        self::bootKernel();
        self::getContainer()->get(SettingsRepository::class)->save(SettingsMother::published(SettingsMother::version(name: 'Blog de prueba')));

        $digest = self::getContainer()->get(BlogDigest::class)();

        self::assertStringContainsString('Blog: Blog de prueba', $digest);
        self::assertStringNotContainsString('Autor:', $digest);
    }

    public function testItNamesAPostWhoseSectionCannotBeReadAlone(): void
    {
        self::bootKernel();
        self::getContainer()->get(SettingsRepository::class)->save(SettingsMother::published(SettingsMother::version(name: 'Blog de prueba')));
        self::getContainer()->get(PostRepository::class)->save(PostMother::published(id: PostIdMother::random()->value(), slug: 'un-post'));

        $digest = self::getContainer()->get(BlogDigest::class)();

        self::assertStringContainsString('«'.PostMother::TITLE.'» —', $digest);
        self::assertStringNotContainsString('» en ', $digest);
    }
}
