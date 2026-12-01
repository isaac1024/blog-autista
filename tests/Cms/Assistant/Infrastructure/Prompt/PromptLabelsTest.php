<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Infrastructure\Prompt\PromptLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PromptLabelsTest extends TestCase
{
    /**
     * Every field of the kind has its word in the prompt, and no other: a
     * field added to the kind without a label would reach the model unnamed.
     */
    public function testItNamesEveryFieldTheKindHas(): void
    {
        foreach (ResourceKind::cases() as $kind) {
            self::assertSame($kind->fields(), array_keys(PromptLabels::fields($kind)));
            self::assertSame($kind->contentFields(), array_keys(PromptLabels::contents($kind)));
        }
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $contents
     */
    #[DataProvider('kinds')]
    public function testItNamesTheKindAndTheFieldsOfItsFormToTheModel(ResourceKind $kind, string $label, array $fields, array $contents): void
    {
        self::assertSame($label, PromptLabels::kind($kind));
        self::assertSame($fields, PromptLabels::fields($kind));
        self::assertSame($contents, PromptLabels::contents($kind));

        foreach ($contents as $field => $contentLabel) {
            self::assertSame($contentLabel, PromptLabels::content($kind, $field));
        }

        self::assertSame('title', PromptLabels::content($kind, 'title'));
    }

    /**
     * @return iterable<string, array{ResourceKind, string, array<string, string>, array<string, string>}>
     */
    public static function kinds(): iterable
    {
        yield 'a post' => [
            ResourceKind::Post,
            'Post',
            ['title' => 'Título', 'slug' => 'Slug', 'meta_description' => 'Meta description', 'section' => 'Sección', 'author' => 'Autor'],
            ['content' => 'Contenido'],
        ];
        yield 'a page' => [
            ResourceKind::Page,
            'Página',
            ['title' => 'Título', 'slug' => 'Slug', 'meta_description' => 'Meta description'],
            ['content' => 'Contenido'],
        ];
        yield 'an image' => [
            ResourceKind::Image,
            'Imagen',
            ['alt' => 'Texto alternativo'],
            ['caption' => 'Pie de imagen'],
        ];
        yield 'a section' => [
            ResourceKind::Section,
            'Sección',
            ['name' => 'Nombre', 'slug' => 'Slug', 'meta_description' => 'Meta description'],
            [],
        ];
        yield 'a tag' => [
            ResourceKind::Tag,
            'Etiqueta',
            ['name' => 'Nombre', 'slug' => 'Slug', 'meta_description' => 'Meta description'],
            [],
        ];
        yield 'an author' => [
            ResourceKind::Author,
            'Autor',
            ['name' => 'Nombre', 'slug' => 'Slug', 'meta_description' => 'Meta description'],
            ['bio' => 'Biografía'],
        ];
        yield 'an external resource' => [
            ResourceKind::External,
            'Recurso externo',
            ['title' => 'Título', 'summary' => 'Resumen', 'url' => 'Dirección', 'language' => 'Idioma'],
            [],
        ];
    }
}
