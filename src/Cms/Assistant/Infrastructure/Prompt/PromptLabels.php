<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\ResourceKind;

/**
 * How each kind of resource and its fields are named to the model, in the
 * language of the prompt. It is not domain: it is the words of the prompt.
 */
final class PromptLabels
{
    private function __construct() {}

    public static function kind(ResourceKind $kind): string
    {
        return match ($kind) {
            ResourceKind::Post => 'Post',
            ResourceKind::Page => 'Página',
            ResourceKind::Image => 'Imagen',
            ResourceKind::Section => 'Sección',
            ResourceKind::Tag => 'Etiqueta',
            ResourceKind::Author => 'Autor',
            ResourceKind::External => 'Recurso externo',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function fields(ResourceKind $kind): array
    {
        return match ($kind) {
            ResourceKind::Post => [
                'title' => 'Título',
                'slug' => 'Slug',
                'meta_description' => 'Meta description',
                'section' => 'Sección',
                'author' => 'Autor',
            ],
            ResourceKind::Page => [
                'title' => 'Título',
                'slug' => 'Slug',
                'meta_description' => 'Meta description',
            ],
            ResourceKind::Image => ['alt' => 'Texto alternativo'],
            ResourceKind::Section, ResourceKind::Tag, ResourceKind::Author => [
                'name' => 'Nombre',
                'slug' => 'Slug',
                'meta_description' => 'Meta description',
            ],
            ResourceKind::External => [
                'title' => 'Título',
                'summary' => 'Resumen',
                'url' => 'Dirección',
                'language' => 'Idioma',
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public static function contents(ResourceKind $kind): array
    {
        return match ($kind) {
            ResourceKind::Post, ResourceKind::Page => ['content' => 'Contenido'],
            ResourceKind::Image => ['caption' => 'Pie de imagen'],
            ResourceKind::Author => ['bio' => 'Biografía'],
            ResourceKind::Section, ResourceKind::Tag, ResourceKind::External => [],
        };
    }

    public static function content(ResourceKind $kind, string $field): string
    {
        return self::contents($kind)[$field] ?? $field;
    }
}
