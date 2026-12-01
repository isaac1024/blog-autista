<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Context;

use Cms\Author\Application\AllAuthorsFinder;
use Cms\Author\Application\AuthorResponse;
use Cms\Author\Domain\AuthorRepository;
use Cms\Post\Application\LatestPostsOnSiteFinder;
use Cms\Post\Application\PostOnSiteCardResponse;
use Cms\Post\Domain\PostRepository;
use Cms\Settings\Application\SettingsFinder;
use Cms\Settings\Application\SettingsNotFound;
use Cms\Settings\Domain\SettingsRepository;
use Cms\Taxonomy\Application\TermResponse;
use Cms\Taxonomy\Application\TermsOfTaxonomyByIdFinder;
use Cms\Taxonomy\Application\TermsOfTaxonomyFinder;
use Cms\Taxonomy\Domain\TermRepository;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Reads what the blog already holds as one compact text, so the assistant
 * can plan against it without touching the aggregates.
 */
#[AsAlias(BlogContext::class)]
final readonly class BlogDigest implements BlogContext
{
    private const int NAMES_LIMIT = 60;

    private const int POSTS_LIMIT = 20;

    public function __construct(
        private SettingsRepository $settings,
        private TermRepository $terms,
        private AuthorRepository $authors,
        private PostRepository $posts,
    ) {}

    #[\Override]
    public function __invoke(): string
    {
        $lines = [];

        try {
            $settings = new SettingsFinder()($this->settings);
            $lines[] = \sprintf('Blog: %s', $settings->name);

            if (null !== $settings->author && '' !== $settings->author) {
                $lines[] = \sprintf('Autor: %s', $settings->author);
            }
        } catch (SettingsNotFound) {
            // A blog without settings still tells what it has published.
        }

        $sections = new TermsOfTaxonomyFinder(TermResponse::SECTION)($this->terms);
        $tags = new TermsOfTaxonomyFinder(TermResponse::TAG)($this->terms);
        $authors = new AllAuthorsFinder()($this->authors);

        $lines[] = 'Secciones: '.self::names(array_map(static fn (TermResponse $term): string => $term->name, $sections));
        $lines[] = 'Etiquetas: '.self::names(array_map(static fn (TermResponse $term): string => $term->name, $tags));
        $lines[] = 'Autores: '.self::names(array_map(static fn (AuthorResponse $author): string => $author->name, $authors));

        $posts = new LatestPostsOnSiteFinder(null, null, [], self::POSTS_LIMIT)($this->posts);

        if ([] === $posts) {
            $lines[] = 'Últimos posts publicados: ninguno.';

            return implode("\n", $lines);
        }

        $sectionNames = [];

        foreach (new TermsOfTaxonomyByIdFinder(TermResponse::SECTION, array_values(array_unique(array_map(static fn (PostOnSiteCardResponse $post): string => $post->sectionId, $posts))))($this->terms) as $section) {
            $sectionNames[$section->id] = $section->name;
        }

        $lines[] = 'Últimos posts publicados:';

        foreach ($posts as $post) {
            $section = $sectionNames[$post->sectionId] ?? '';

            $lines[] = \sprintf(
                '- «%s»%s — %s',
                $post->title,
                '' === $section ? '' : \sprintf(' en %s', $section),
                $post->day,
            );
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $names
     */
    private static function names(array $names): string
    {
        $names = array_values(array_filter($names, static fn (string $name): bool => '' !== trim($name)));

        if ([] === $names) {
            return 'ninguna';
        }

        $shown = \array_slice($names, 0, self::NAMES_LIMIT);

        return implode(', ', $shown).(\count($names) > self::NAMES_LIMIT ? ', …' : '');
    }
}
