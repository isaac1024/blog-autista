<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * The kinds of resource the assistant knows, with the fields of their form
 * it reads and the rich texts it may revise. The names match the prefix of
 * the resource the panel sends, such as "post:…" or "tag:…".
 *
 * The words it tells the model of each kind are not here: they belong to the
 * prompt, which is infrastructure.
 */
enum ResourceKind: string
{
    case Post = 'post';
    case Page = 'page';
    case Image = 'image';
    case Section = 'section';
    case Tag = 'tag';
    case Author = 'author';
    case External = 'external';

    /**
     * The fields of the form the model reads, by their name.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Post => ['title', 'slug', 'meta_description', 'section', 'author'],
            self::Page => ['title', 'slug', 'meta_description'],
            self::Image => ['alt'],
            self::Section, self::Tag, self::Author => ['name', 'slug', 'meta_description'],
            self::External => ['title', 'summary', 'url', 'language'],
        };
    }

    /**
     * The fields the assistant may offer a complete value for.
     *
     * @return list<string>
     */
    public function actionFields(): array
    {
        return match ($this) {
            self::Post, self::Page => ['title', 'slug', 'meta_description'],
            self::Image => ['alt'],
            self::Section, self::Tag, self::Author => ['name', 'slug', 'meta_description'],
            self::External => ['title', 'summary'],
        };
    }

    /**
     * @return list<string>
     */
    public function contentFields(): array
    {
        return match ($this) {
            self::Post, self::Page => ['content'],
            self::Image => ['caption'],
            self::Author => ['bio'],
            self::Section, self::Tag, self::External => [],
        };
    }

    public function isContentField(string $field): bool
    {
        return \in_array($field, $this->contentFields(), true);
    }

    /**
     * Whether any kind of resource has the field, as a field to fill or as a
     * rich text. A model that offers it in the general chat is told that
     * there is no resource to apply it to.
     */
    public static function knowsField(string $field): bool
    {
        foreach (self::cases() as $kind) {
            if (\in_array($field, $kind->actionFields(), true) || $kind->isContentField($field)) {
                return true;
            }
        }

        return false;
    }
}
