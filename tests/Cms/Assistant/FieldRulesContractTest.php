<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant;

use Cms\Assistant\Domain\FieldRules;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Author\Domain\AuthorName;
use Cms\External\Domain\ResourceTitle;
use Cms\External\Domain\ResourceVersion;
use Cms\Image\Domain\Alt;
use Cms\Page\Domain\PageTitle;
use Cms\Post\Domain\PostTitle;
use Cms\Shared\Domain\Seo;
use Cms\Shared\Domain\Slug;
use Cms\Taxonomy\Domain\TermName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The assistant offers values the editor may store, so the limits it checks
 * are the ones of each form, which live in the domain of its module. It keeps
 * its own copy as it may not reach another module's domain: this holds both
 * together, so a limit changed in one place fails here instead of letting the
 * assistant offer what the form refuses.
 */
final class FieldRulesContractTest extends TestCase
{
    #[DataProvider('fields')]
    public function testTheLimitOfAFieldIsTheOneOfItsForm(ResourceKind $kind, string $field, int $min, int $max): void
    {
        self::assertSame(['min' => $min, 'max' => $max], FieldRules::limits($kind, $field));
    }

    /**
     * @return iterable<string, array{ResourceKind, string, int, int}>
     */
    public static function fields(): iterable
    {
        yield 'the title of a post' => [ResourceKind::Post, 'title', PostTitle::MIN_LENGTH, PostTitle::MAX_LENGTH];
        yield 'the title of a page' => [ResourceKind::Page, 'title', PageTitle::MIN_LENGTH, PageTitle::MAX_LENGTH];
        yield 'the title of an external resource' => [ResourceKind::External, 'title', ResourceTitle::MIN_LENGTH, ResourceTitle::MAX_LENGTH];
        yield 'the name of a section' => [ResourceKind::Section, 'name', TermName::MIN_LENGTH, TermName::MAX_LENGTH];
        yield 'the name of a tag' => [ResourceKind::Tag, 'name', TermName::MIN_LENGTH, TermName::MAX_LENGTH];
        yield 'the name of an author' => [ResourceKind::Author, 'name', AuthorName::MIN_LENGTH, AuthorName::MAX_LENGTH];
        yield 'the slug of a post' => [ResourceKind::Post, 'slug', Slug::MIN_LENGTH, Slug::MAX_LENGTH];
        yield 'the slug of a page' => [ResourceKind::Page, 'slug', Slug::MIN_LENGTH, Slug::MAX_LENGTH];
        yield 'the meta description of a post' => [ResourceKind::Post, 'meta_description', 0, Seo::DESCRIPTION_MAX_LENGTH];
        yield 'the alternative text of an image' => [ResourceKind::Image, 'alt', 1, Alt::MAX_LENGTH];
        yield 'the summary of an external resource' => [ResourceKind::External, 'summary', 0, ResourceVersion::SUMMARY_MAX_LENGTH];
    }
}
