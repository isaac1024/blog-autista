<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Context;

/**
 * What the blog already holds, as one text the model can plan against:
 * its name, its sections, tags and authors, and its latest posts.
 */
interface BlogContext
{
    public function __invoke(): string;
}
