<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Context;

use Cms\Assistant\Infrastructure\Context\BlogContext;

/**
 * @internal
 */
final class FixedBlogContext implements BlogContext
{
    public function __construct(private readonly string $digest = 'Blog: blog autista') {}

    #[\Override]
    public function __invoke(): string
    {
        return $this->digest;
    }
}
